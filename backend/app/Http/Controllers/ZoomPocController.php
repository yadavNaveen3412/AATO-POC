<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\PocZoomMeeting;
use App\Models\User;
use App\Services\Zoom\HostBusyException;
use App\Services\Zoom\MeetingService;
use App\Services\Zoom\NoHostAvailableException;
use App\Services\Zoom\ZoomSignature;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The Zoom host pool POC, end to end.
 *
 * Every route here is authenticated EXCEPT the webhook, which Zoom calls with
 * no session and cannot be. Note that the redirect route IS authenticated: the
 * single-use ticket is an extra factor, not a replacement for the session.
 */
class ZoomPocController extends Controller
{
    /** Where a burnt or expired ticket is kept, briefly, so a replay can be told apart from a typo. */
    private const TICKET_PREFIX = 'zoom-poc:start-ticket:';

    public function __construct(protected MeetingService $meetings)
    {
    }

    /**
     * Every class, with the pool account it runs on and the caller's role in it.
     *
     * The host account is deliberately exposed to the instructor: seeing that
     * they are teaching on "AATO Zoom Host 1" without owning it is the demo's
     * punchline, not an implementation detail.
     */
    public function index(Request $request)
    {
        $scope = $request->query('scope', 'upcoming');

        abort_unless(
            in_array($scope, ['upcoming', 'live', 'past'], true),
            422,
            'Unknown scope.',
        );

        $query = PocZoomMeeting::with(['hostAccount', 'instructor', 'course']);

        /*
        | ⚠️ THE SERVER DECIDES WHICH TAB, NOT THE BROWSER. See the scopes on the
        | model: a frontend comparing start_at with its own clock disagrees with
        | the learner's join gate the moment the two clocks differ.
        */
        match ($scope) {
            'live' => $query->liveNow(),
            'past' => $query->past(),
            default => $query->upcoming(),
        };

        // Past reads newest-first; the other two read next-up-first.
        $meetings = $query
            ->orderBy('start_at', $scope === 'past' ? 'desc' : 'asc')
            ->get()
            ->map(fn (PocZoomMeeting $m) => $this->present($m, $request));

        return response()->json([
            'items' => $meetings,

            /*
            | Sized here rather than by a second request, because it is the
            | number that makes somebody switch tabs at all — a class running
            | that nobody has noticed is the failure the badge prevents.
            */
            'live_count' => PocZoomMeeting::liveNow()->count(),

            /*
            | Sent rather than duplicated as a frontend constant. The gate
            | decides three things — when a class moves to Live, when the
            | instructor's Start becomes usable, and when the learner's Join
            | opens — and two copies of it drift into a screen that offers a
            | button the server will refuse.
            */
            'gate_minutes' => (int) config('zoom.learner_gate_minutes'),
        ]);
    }

    /**
     * Who a class can be assigned to.
     *
     * ⚠️ HOLDING THE INSTRUCTOR ROLE IS THE WHOLE QUALIFICATION — owning a Zoom
     * licence is not on the list, and that is the entire point of the pool. The
     * people here have no Zoom account of their own; they teach on the
     * organisation's.
     */
    public function instructors()
    {
        $instructors = User::whereHas('roles', fn ($q) => $q->where('key', 'instructor'))
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
            ]);

        return response()->json($instructors);
    }

    /** Book a class. Refused outright when the whole pool is taken for that window. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'start_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'course_id' => ['nullable', 'uuid', 'exists:courses,id'],

            /*
            | ⚠️ REQUIRED, AND NOT DEFAULTED TO THE CALLER. Whoever schedules a
            | class is usually not the person teaching it — an administrator
            | books, an instructor teaches — and silently assigning it to the
            | scheduler would hand THEM the only Start button on it. Making the
            | caller name the instructor is what separates "who arranged this"
            | from "who may host it".
            */
            'instructor_user_id' => ['required', 'uuid', 'exists:users,id'],
        ]);

        $course = isset($data['course_id']) ? Course::find($data['course_id']) : null;

        $instructor = User::findOrFail($data['instructor_user_id']);

        /*
        | Checked here rather than trusted from the dropdown: the picker is a
        | convenience, and the rule about who may be given a class to teach has
        | to hold against a hand-made request too.
        */
        abort_unless(
            $instructor->roles()->where('key', 'instructor')->exists(),
            422,
            'That person is not an instructor, so they cannot be assigned a class to teach.',
        );

        try {
            $meeting = $this->meetings->schedule(
                $course,
                $instructor,
                $data['title'],
                Carbon::parse($data['start_at']),
                (int) $data['duration_minutes'],
            );
        } catch (NoHostAvailableException $e) {
            /*
            | The over-booking guard, and the whole reason early binding is safe:
            | refusing here is what guarantees a free licence at start time.
            */
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (\RuntimeException $e) {
            /*
            | Zoom refused the booking — almost always a missing scope or an
            | inactive app.
            |
            | Surfaced verbatim rather than left to become a 500, because
            | catching this HERE, hours before the class, instead of at the
            | moment it should start, is the entire argument for creating the
            | meeting at schedule time. A stack trace would throw that away.
            */
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()->json($this->present($meeting, $request), 201);
    }

    /**
     * Step one of the hand-off: a single-use ticket, not a Zoom URL.
     *
     * ⚠️ OWNERSHIP, NOT CAPABILITY. A meetings.host permission would make "can
     * start any class" a grantable right, which is not what a training
     * organisation means — the person who may start this class is the person
     * teaching it.
     */
    public function startTicket(Request $request, PocZoomMeeting $meeting)
    {
        abort_unless(
            $meeting->instructor_user_id === $request->user()->id,
            403,
            'Only the instructor teaching this class can start it.',
        );

        $ticket = Str::random(64);

        Cache::put(
            self::TICKET_PREFIX . $ticket,
            ['meeting_id' => $meeting->id, 'user_id' => $request->user()->id],
            (int) config('zoom.ticket_ttl'),
        );

        /*
        | A relative URL. The ZAK is minted on the far side of this redirect and
        | never enters the React app — not its memory, not its network log, not
        | the browser history of our own origin.
        */
        return response()->json([
            'url' => url("/api/zoom-poc/start/{$ticket}"),
            'expires_in' => (int) config('zoom.ticket_ttl'),
        ]);
    }

    /**
     * Step two: burn the ticket, mint the ZAK, and 302 into Zoom.
     *
     * The instructor arrives as host of an account they have never signed into.
     * This redirect is the claim the POC exists to prove.
     *
     * ⚠️ UNAUTHENTICATED BY NECESSITY — THE TICKET IS THE CREDENTIAL. This app
     * carries its Sanctum token in localStorage and attaches it from an axios
     * interceptor, so a new browser tab arrives with nothing. See the route
     * definition for why fetching this over XHR instead would defeat the point.
     *
     * The ticket therefore has to stand on its own, and it does: unguessable,
     * single use, two minutes, and bound to the instructor who minted it.
     */
    public function start(string $ticket)
    {
        // Single use. Pull, not get — a replay finds nothing and gets 410.
        $payload = Cache::pull(self::TICKET_PREFIX . $ticket);

        if (! $payload) {
            return $this->tabMessage(
                410,
                'This start link has already been used.',
                'Start links are single use and last two minutes. Go back to AATO and press Start again.',
            );
        }

        $meeting = PocZoomMeeting::with('hostAccount')->findOrFail($payload['meeting_id']);

        /*
        | Re-checked here rather than trusted from the ticket alone: the class
        | may have been reassigned to a different instructor in the two minutes
        | since the ticket was minted.
        */
        if ($meeting->instructor_user_id !== $payload['user_id']) {
            return $this->tabMessage(
                403,
                'You are not teaching this class.',
                'Only the instructor assigned to a class can start it.',
            );
        }

        try {
            // Is the reserved licence actually free right now? May re-allocate.
            $meeting = $this->meetings->resolveHostFor($meeting);

            return redirect()->away($this->meetings->startUrlFor($meeting));
        } catch (HostBusyException $e) {
            return $this->tabMessage(409, 'The host account is still busy', $e->getMessage());
        } catch (\RuntimeException $e) {
            // Zoom refused the credential. Its own words are the useful part.
            return $this->tabMessage(502, 'Zoom would not hand over the host credential', $e->getMessage());
        }
    }

    /**
     * Zoom's events. Tier 1 of the release path — promptness, not correctness:
     * lose this entirely and the poll still releases the licence.
     *
     * Always answers 200 once the signature checks out, including for events
     * about meetings this POC did not create. A non-2xx makes Zoom retry, and
     * enough retries make Zoom disable the subscription.
     */
    public function webhook(Request $request)
    {
        $secret = (string) config('zoom.webhook_secret_token');
        $body = $request->getContent();
        $payload = $request->json()->all();

        $event = $payload['event'] ?? null;

        // The one event that is answered before verification, because it IS the verification.
        if ($event === 'endpoint.url_validation') {
            $plainToken = $payload['payload']['plainToken'] ?? '';

            if ($secret === '' || $plainToken === '') {
                abort(400, 'The webhook secret token is not configured.');
            }

            return response()->json(ZoomSignature::urlValidationResponse($plainToken, $secret));
        }

        $verified = ZoomSignature::verify(
            $body,
            (string) $request->header('x-zm-signature', ''),
            (string) $request->header('x-zm-request-timestamp', ''),
            $secret,
            (int) config('zoom.webhook_tolerance'),
        );

        if (! $verified) {
            // 401, not 200: this is not Zoom, so there is nothing to stop retrying.
            abort(401, 'Signature verification failed.');
        }

        $meeting = $this->meetings->resolveWebhookMeeting($payload);

        if (! $meeting) {
            // A meeting this POC did not create. Nothing to do, and nothing wrong.
            return response()->json(['ok' => true]);
        }

        $object = $payload['payload']['object'] ?? [];

        match ($event) {
            'meeting.started' => $this->meetings->markStarted(
                $meeting,
                isset($object['start_time']) ? Carbon::parse($object['start_time']) : now(),
                $object['uuid'] ?? null,
            ),
            'meeting.ended' => $this->meetings->markEnded(
                $meeting,
                isset($object['end_time']) ? Carbon::parse($object['end_time']) : now(),
            ),
            default => Log::debug('Zoom POC: unhandled webhook event.', ['event' => $event]),
        };

        return response()->json(['ok' => true]);
    }

    /**
     * A page for the hand-off tab.
     *
     * ⚠️ HTML, NOT JSON, AND THAT IS THE WHOLE POINT. Everything else here
     * answers axios; this route answers a browser tab that a person is looking
     * at. A JSON body renders as raw braces, and the instructor — mid-class,
     * with learners waiting — reads a failure they can actually act on as a
     * machine error they cannot.
     *
     * Deliberately says "go back and press Start again", because that button is
     * the recovery path for every failure that reaches here: a burnt ticket, an
     * expired credential, and a pool account that had not finished its last
     * class.
     */
    protected function tabMessage(int $status, string $heading, string $detail)
    {
        $heading = e($heading);
        $detail = e($detail);

        return response(
            <<<HTML
            <!doctype html>
            <html lang="en"><head><meta charset="utf-8">
            <title>{$heading}</title>
            <style>
              body{font:15px/1.6 system-ui,sans-serif;margin:0;display:grid;
                   place-items:center;height:100vh;background:#f6f7f9;color:#1f2430}
              .card{max-width:30rem;padding:2rem;background:#fff;border-radius:12px;
                    box-shadow:0 1px 3px rgba(0,0,0,.12);text-align:center}
              h1{font-size:1.15rem;margin:0 0 .5rem}
              p{margin:0;color:#5b6472}
              .hint{margin-top:1.25rem;font-size:.85rem;color:#8a93a2}
            </style></head>
            <body><div class="card">
              <h1>{$heading}</h1>
              <p>{$detail}</p>
              <p class="hint">You can close this tab — AATO is still open behind it.</p>
            </div></body></html>
            HTML,
            $status,
            ['Content-Type' => 'text/html; charset=utf-8'],
        );
    }

    /** One class as the frontend wants it, with both panels' worth of state. */
    protected function present(PocZoomMeeting $meeting, Request $request): array
    {
        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'course' => $meeting->course?->title,
            'start_at' => $meeting->start_at?->toIso8601String(),
            'duration_minutes' => $meeting->duration_minutes,
            'status' => $meeting->status,

            // The punchline: whose licence, and who is teaching. Never the same person.
            'host_account_label' => $meeting->hostAccount?->label,
            'host_account_zoom_user' => $meeting->hostAccount?->zoom_user_id,
            'instructor_name' => $meeting->instructor?->name,

            'provider_meeting_uid' => $meeting->provider_meeting_uid,
            'actual_start_at' => $meeting->actual_start_at?->toIso8601String(),
            'actual_end_at' => $meeting->actual_end_at?->toIso8601String(),

            'instructor_id' => $meeting->instructor_user_id,

            /*
            | ⚠️ THE ONLY THING THAT DECIDES WHETHER A START BUTTON IS DRAWN, and
            | it is ownership rather than seniority. An administrator — including
            | the account that owns the Zoom licence the class runs on — gets
            | `false` here and no button, because running the organisation is not
            | the same as teaching this class.
            |
            | The button is only the visible half. startTicket() re-checks the
            | same rule server-side, because a hidden control is not an
            | authorisation rule.
            */
            'can_start' => $meeting->instructor_user_id === $request->user()?->id,

        ];
    }
}

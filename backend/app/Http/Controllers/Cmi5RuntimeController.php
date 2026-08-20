<?php

namespace App\Http\Controllers;

use App\Models\ContentPackageAgentProfile;
use App\Models\ContentPackageLaunchToken;
use App\Models\ContentPackageSession;
use App\Models\ContentPackageState;
use App\Services\Cmi5\ProgressRecorder;
use App\Services\Cmi5\StatementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The LRS side of the runtime: what the published package talks to.
 *
 * The POC implements the cmi5 subset itself rather than standing up a separate
 * LRS. That keeps the whole loop inside one runnable application and, more
 * importantly, keeps the evidence in one database — an auditor tracing a
 * completion never has to cross a service boundary to find the statements
 * behind it.
 *
 * A dedicated LRS covers this same surface, so swapping one in later replaces
 * this controller without touching the ingest, launch or projection code.
 */
class Cmi5RuntimeController extends Controller
{
    public function __construct(
        private StatementService $statements,
        private ProgressRecorder $progress,
    ) {}

    /**
     * The fetch URL. Spends the single-use launch token for an auth token.
     *
     * cmi5 defines its own error shape here — the AU reads error-code, not the
     * HTTP status — so failures return 200 with an error body rather than a 4xx
     * the content would misreport as a network fault.
     */
    public function fetch(Request $request): JsonResponse
    {
        $token = (string) $request->query('token', '');

        if ($token === '') {
            return response()->json(['error-code' => '1', 'error-text' => 'No token supplied.']);
        }

        $record = ContentPackageLaunchToken::where('token_hash', ContentPackageLaunchToken::hash($token))->first();

        if (! $record) {
            return response()->json(['error-code' => '2', 'error-text' => 'Unrecognised token.']);
        }

        if (! $record->fetchTokenIsSpendable()) {
            return response()->json([
                'error-code' => '3',
                'error-text' => $record->consumed_at
                    ? 'This launch token has already been used.'
                    : 'This launch token has expired.',
            ]);
        }

        // Named for the trace, which runs outside the token check and would
        // otherwise have no way to attribute the one call that happens before
        // a credential exists.
        $request->attributes->set('cmi5_session', $record->session);

        return response()->json(['auth-token' => $record->exchange()]);
    }

    /**
     * POST /statements  — the AU reporting what the learner did.
     *
     * Accepts a single statement or an array of them, per xAPI. The session is
     * taken from the credential, never from the request body.
     */
    public function storeStatements(Request $request): JsonResponse
    {
        $session = $this->session($request);
        $payload = $request->json()->all();

        $batch = array_is_list($payload) ? $payload : [$payload];
        $ids = [];

        foreach ($batch as $statement) {
            if (! is_array($statement)) {
                continue;
            }

            $ids[] = $this->statements->record($statement, $session)->id;
        }

        return response()->json($ids, 200);
    }

    /** PUT /statements?statementId=… — the id-supplied form. */
    public function putStatement(Request $request): Response
    {
        $session = $this->session($request);
        $statement = $request->json()->all();

        if (! is_array($statement) || $statement === []) {
            return response('Statement body required.', 400);
        }

        $statement['id'] = (string) $request->query('statementId', $statement['id'] ?? '');

        $this->statements->record($statement, $session);

        return response('', 204);
    }

    /**
     * GET /statements — present so conformance checks and AUs that probe the
     * endpoint get a well-formed answer. The POC does not serve query results
     * back to content.
     */
    public function indexStatements(Request $request): JsonResponse
    {
        $this->session($request);

        return response()->json(['statements' => [], 'more' => '']);
    }

    /**
     * GET /activities/state — LMS.LaunchData at startup, and the AU's own
     * resume document thereafter.
     */
    public function showState(Request $request): Response
    {
        $session = $this->session($request);
        $state = $this->stateQuery($request, $session)->first();

        if (! $state) {
            return response('', 404);
        }

        return response($state->document ?? '', 200)
            ->header('Content-Type', $state->content_type);
    }

    /**
     * PUT/POST /activities/state — the AU saving resume state.
     *
     * This is where a Storyline course's suspend data lands. It is a document
     * of arbitrary length, which is why cmi5 has no equivalent of SCORM 1.2's
     * 4,096-character ceiling silently truncating a long course.
     */
    public function putState(Request $request): Response
    {
        $session = $this->session($request);
        $stateId = (string) $request->query('stateId', '');

        if ($stateId === '') {
            return response('stateId is required.', 400);
        }

        if ($stateId === 'LMS.LaunchData') {
            // Written by the LMS before launch and read-only to the AU. cmi5
            // says so, and letting content rewrite its own completion rule
            // would make the rule worthless as evidence.
            return response('LMS.LaunchData is read-only.', 403);
        }

        $document = $request->getContent();
        $contentType = $request->header('Content-Type', 'application/octet-stream');

        $key = [
            'content_package_id' => $session->content_package_id,
            'user_id' => $session->user_id,
            'registration' => $session->registration,
            'state_id' => $stateId,
        ];

        /*
        | Read before writing, because the write destroys it.
        |
        | Articulate reports progress by overwriting one document, so the
        | version about to be replaced is the only thing that says what the
        | learner had already done — and the difference between it and what is
        | arriving is the only record that will ever exist of when they did the
        | rest. Once updateOrCreate runs, that comparison is gone for good.
        */
        $existing = ContentPackageState::where($key)->first();

        ContentPackageState::updateOrCreate($key, [
            'document' => $document,
            'content_type' => $contentType,
        ]);

        /*
        | Two different streams, two different questions. The resume document
        | says what the learner has done; the bookmark says where they are. The
        | second is what makes revisits and time-in-place countable, and it was
        | being overwritten unread.
        */
        if ($stateId === 'bookmark') {
            $this->progress->navigated($session, $existing?->document, $document);
        } else {
            $this->progress->record($session, $existing?->document, $document);
        }

        return response('', 204);
    }

    /**
     * DELETE /activities/state
     *
     * xAPI allows a stateId-less delete meaning "clear everything in scope", so
     * LMS.LaunchData is excluded here rather than only when it is named — a
     * bare delete would otherwise wipe the AU's own launch instructions.
     */
    public function deleteState(Request $request): Response
    {
        $session = $this->session($request);

        if ((string) $request->query('stateId', '') === 'LMS.LaunchData') {
            return response('LMS.LaunchData is read-only.', 403);
        }

        $this->stateQuery($request, $session)
            ->where('state_id', '!=', 'LMS.LaunchData')
            ->delete();

        return response('', 204);
    }

    /**
     * GET /activities?activityId=… — what this LRS knows an activity to be.
     *
     * Articulate's runtime calls this once, immediately after exchanging the
     * fetch token, and replaces its own in-memory activity with whatever comes
     * back. Every statement it sends afterwards carries that object. Answering
     * with a 404 is survivable — its client falls back to an activity holding
     * nothing but the id — but the cost is that every statement in the journal
     * then identifies the course by IRI alone, and an IRI is not a name.
     *
     * So it answers properly: title, description and type, in the language the
     * manifest declared. The journal ends up self-describing, which is worth
     * more here than it would be in most LRSs — a statement is the evidence
     * behind a training record, and evidence that has to be joined against
     * another table to say what it refers to is weaker evidence.
     *
     * Only activities from this session's own package are known. Anything else
     * is a 404, which is the honest answer rather than an invented one.
     */
    public function showActivity(Request $request): JsonResponse|Response
    {
        $session = $this->session($request);
        $activityId = (string) $request->query('activityId', '');

        if ($activityId === '') {
            return response('activityId is required.', 400);
        }

        $session->loadMissing('package');
        $package = $session->package;

        $type = match ($activityId) {
            $package?->au_id => config('cmi5.activity_type.au'),
            $package?->activity_id => config('cmi5.activity_type.course'),
            default => null,
        };

        if ($type === null) {
            return response('', 404);
        }

        $language = $package->language ?: 'en';

        $definition = ['type' => $type, 'name' => [$language => $package->title]];

        if ($package->description) {
            $definition['description'] = [$language => $package->description];
        }

        return response()->json([
            'id' => $activityId,
            'objectType' => 'Activity',
            'definition' => $definition,
        ]);
    }

    /**
     * GET /agents/profile — the learner's playback preferences.
     *
     * cmi5 keeps these against the person, not the course: audio on or off,
     * volume, playback speed, captions, language. Articulate reads them at
     * startup and writes them back the moment the learner changes one, so a
     * learner who turns captions on in one chapter has them on in the next.
     *
     * A 404 is the correct answer for a learner who has never set anything —
     * the client treats it as "no preferences yet", not as an error.
     */
    public function showAgentProfile(Request $request): Response
    {
        $session = $this->session($request);
        $profile = $this->profileQuery($request, $session)->first();

        if (! $profile) {
            return response('', 404);
        }

        return response($profile->document ?? '', 200)
            ->header('Content-Type', $profile->content_type);
    }

    /** PUT/POST /agents/profile */
    public function putAgentProfile(Request $request): Response
    {
        $session = $this->session($request);
        $profileId = (string) $request->query('profileId', '');

        if ($profileId === '') {
            return response('profileId is required.', 400);
        }

        /*
        | Keyed on the session's user, never on the `agent` the request carries.
        | The agent is content-supplied; honouring it would let a package write
        | preferences — and anything else it chose to put in a profile document
        | — against a learner who is not the one sitting the course.
        */
        $document = $request->getContent();
        $contentType = $request->header('Content-Type', 'application/octet-stream');

        ContentPackageAgentProfile::updateOrCreate(
            ['user_id' => $session->user_id, 'profile_id' => $profileId],
            [
                'document' => $document,
                'content_type' => $contentType,
            ]
        );

        return response('', 204);
    }

    /** DELETE /agents/profile */
    public function deleteAgentProfile(Request $request): Response
    {
        $session = $this->session($request);

        $this->profileQuery($request, $session)->delete();

        return response('', 204);
    }

    /**
     * Anything the content asked for that this LMS does not implement.
     *
     * Answers 404, which is what the framework would have done anyway. The
     * difference is that this one is recorded: an unimplemented endpoint is a
     * fact about the integration, and a fact that leaves no trace is one nobody
     * finds until a learner's progress goes missing.
     */
    public function unhandled(Request $request): JsonResponse
    {
        $request->attributes->set('cmi5_unhandled', true);

        return response()->json([
            'message' => 'This LMS does not implement '.$request->getPathInfo().'.',
        ], 404)->header('X-Experience-API-Version', '1.0.3');
    }

    /** GET /about — the version handshake some AUs make before anything else. */
    public function about(): JsonResponse
    {
        return response()->json(['version' => ['1.0.3']]);
    }

    private function profileQuery(Request $request, ContentPackageSession $session)
    {
        return ContentPackageAgentProfile::query()
            ->where('user_id', $session->user_id)
            ->when(
                $request->query('profileId'),
                fn ($query, $profileId) => $query->where('profile_id', $profileId)
            );
    }

    private function stateQuery(Request $request, ContentPackageSession $session)
    {
        return ContentPackageState::query()
            ->where('content_package_id', $session->content_package_id)
            ->where('user_id', $session->user_id)
            ->where('registration', $session->registration)
            ->when(
                $request->query('stateId'),
                fn ($query, $stateId) => $query->where('state_id', $stateId)
            );
    }

    /**
     * The session the credential belongs to.
     *
     * Deliberately not derived from the activityId, agent or registration query
     * parameters the AU sends: those are content-supplied, and trusting them
     * would let one package write into another learner's record.
     */
    private function session(Request $request): ContentPackageSession
    {
        return $request->attributes->get('cmi5_session');
    }
}

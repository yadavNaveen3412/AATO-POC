<?php

namespace App\Services\Zoom;

use App\Models\Course;
use App\Models\PocZoomMeeting;
use App\Models\User;
use App\Models\ZoomHostAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Everything the POC does with a scheduled class, in one place.
 *
 * ── THE CLAIM THIS SERVICE EXISTS TO PROVE
 *
 * An instructor who holds no Zoom licence starts and hosts a class on an
 * account they do not own and never sign into. schedule() books it onto a pool
 * account; startUrlFor() hands the instructor that account's host credential.
 * The instructor's own Zoom identity appears nowhere in either path.
 */
class MeetingService
{
    public function __construct(
        protected ZoomClient $zoom,
        protected HostPoolAllocator $allocator,
    ) {
    }

    /**
     * Book a class: pick a licence, create the meeting at Zoom, persist it.
     *
     * ── WHY THE ZOOM MEETING IS CREATED NOW AND NOT AT START TIME
     *
     * Just-in-time creation has exactly one advantage — a cancelled class never
     * consumes a licence — and cancelling already frees the slot here, because
     * the booking query skips `cancelled`. Everything else favours binding
     * early: the join_url exists before the class, calendar invitations become
     * possible, and a bad scope or a Zoom outage surfaces as "you cannot
     * schedule this class" hours before it would have surfaced as a failure in
     * front of waiting learners.
     */
    public function schedule(
        ?Course $course,
        User $instructor,
        string $title,
        Carbon $start,
        int $durationMinutes,
    ): PocZoomMeeting {
        /*
        | ⚠️ ALLOCATE AND INSERT IN ONE TRANSACTION, and keep the Zoom call out
        | of it. The insert is what reserves the window — occupancy is derived
        | from these rows, so until the row exists another planner counts zero
        | on the same account and takes it too. An HTTP round-trip to Zoom
        | inside the lock would hold every other planner for its duration.
        */
        $meeting = DB::transaction(function () use ($course, $instructor, $title, $start, $durationMinutes) {
            $account = $this->allocator->allocate($start, $durationMinutes);

            return PocZoomMeeting::create([
                'course_id' => $course?->id,
                'host_account_id' => $account->id,
                'instructor_user_id' => $instructor->id,
                'title' => $title,
                'start_at' => $start,
                'duration_minutes' => $durationMinutes,
                'status' => 'scheduled',
            ]);
        });

        try {
            $zoomMeeting = $this->createZoomMeetingFor($meeting, $meeting->hostAccount);
        } catch (\Throwable $e) {
            /*
            | A reservation with no meeting behind it is worse than no
            | reservation: it holds a licence for a class that cannot run. Give
            | the slot back and let the caller see Zoom's own words.
            */
            $meeting->delete();

            throw $e;
        }

        $meeting->forceFill([
            'provider_meeting_uid' => (string) $zoomMeeting['id'],
            'join_url' => $zoomMeeting['join_url'] ?? null,
        ])->save();

        return $meeting->fresh(['hostAccount', 'instructor', 'course']);
    }

    /**
     * Which licence this class will actually run on, decided at the moment the
     * instructor presses Start.
     *
     * ⚠️ THE SCHEDULE-TIME ALLOCATION IS A RESERVATION, NOT A PIN. A class
     * booked 10:00-11:00 may still be running at 11:10, and the 11:00 class on
     * that same account would otherwise try to open a second meeting on a Zoom
     * user already hosting one — which Zoom refuses, or worse, disrupts the
     * meeting in progress.
     *
     * So: reserved account free? Use it. Another account free? Move to it —
     * that freedom is the pool's whole advantage over a per-instructor room.
     * Nothing free? Refuse with something the instructor can act on.
     *
     * @throws HostBusyException
     */
    public function resolveHostFor(PocZoomMeeting $meeting): PocZoomMeeting
    {
        $reserved = $meeting->hostAccount;

        if ($reserved->is_active && $this->allocator->isObservablyFree($reserved, $meeting->id)) {
            return $meeting;
        }

        $alternative = $this->allocator
            ->observablyFreeAccounts($meeting->id)
            ->first(fn (ZoomHostAccount $a) => $a->id !== $reserved->id);

        if (! $alternative) {
            throw new HostBusyException($this->busyMessageFor($meeting, $reserved));
        }

        return $this->reallocate($meeting, $alternative);
    }

    /**
     * Move a class onto a different licence.
     *
     * ⚠️ THIS IS FOUR STEPS, NOT ONE, AND THE OBVIOUS SHORTCUT DOES NOT WORK.
     * The Zoom meeting was created on the old account, so provider_meeting_uid
     * belongs to it. Minting a ZAK for the new account and pointing it at the
     * old meeting number fails: the ZAK authenticates as somebody who does not
     * own that meeting.
     *
     * ⚠️ AND THE LEARNER'S JOIN LINK CHANGES UNDERNEATH THEM. The gate opens
     * minutes before start_at, so a learner can hold the old link already. That
     * is why the orphan is deleted rather than left, and why the frontend polls
     * the join endpoint instead of caching its answer.
     */
    protected function reallocate(PocZoomMeeting $meeting, ZoomHostAccount $account): PocZoomMeeting
    {
        $orphanUid = $meeting->provider_meeting_uid;

        // 1. A new meeting, on the new account.
        $zoomMeeting = $this->createZoomMeetingFor($meeting, $account);

        // 2. The class now belongs to that account, with that account's link.
        $meeting->forceFill([
            'host_account_id' => $account->id,
            'provider_meeting_uid' => (string) $zoomMeeting['id'],
            'provider_instance_uid' => null,
            'join_url' => $zoomMeeting['join_url'] ?? null,
        ])->save();

        // 3. Clean up the meeting we left behind on the old account.
        if ($orphanUid) {
            try {
                $this->zoom->deleteMeeting($orphanUid);
            } catch (\Throwable $e) {
                /*
                | Not fatal to the class that is about to start, but it does
                | leave a learner able to reach a waiting room nobody will ever
                | open — the silent failure the deletion exists to prevent.
                */
                Log::warning('Zoom POC: could not delete the orphaned meeting left by re-allocation.', [
                    'meeting_id' => $meeting->id,
                    'orphan_provider_meeting_uid' => $orphanUid,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // 4. The ZAK is minted afterwards, by startUrlFor, against the new account.
        return $meeting->fresh(['hostAccount', 'instructor', 'course']);
    }

    /**
     * The URL that carries the instructor into Zoom as host.
     *
     * ⚠️ CALL resolveHostFor() FIRST. This mints a credential for whichever
     * account the row currently names, and asks no questions about whether that
     * account is free.
     *
     * The returned URL is never handed to the React app — the controller 302s
     * to it — so the ZAK touches neither the frontend's memory, nor its network
     * log, nor the browser history of our own origin.
     */
    public function startUrlFor(PocZoomMeeting $meeting): string
    {
        if (! $meeting->provider_meeting_uid) {
            throw new \RuntimeException('This class has no Zoom meeting behind it yet.');
        }

        $zak = $this->zoom->mintZak(
            $meeting->hostAccount->zoom_user_id,
            (int) config('zoom.zak_ttl'),
        );

        /*
        | LIVE the moment the credential is handed over, not when Zoom tells us.
        | meeting.started will correct the timestamp if it arrives, and if it
        | never does, the observed-occupancy query still knows this account is
        | teaching. A webhook must never be the only thing that knows a class
        | began.
        */
        $meeting->forceFill([
            'status' => 'live',
            'actual_start_at' => $meeting->actual_start_at ?? now(),
        ])->save();

        return 'https://zoom.us/s/' . $meeting->provider_meeting_uid . '?zak=' . $zak;
    }

    /**
     * Whether a learner may join yet: not_yet | joinable | finished.
     *
     * The door opens a fixed number of minutes before start_at, so the button
     * is live only when the class is actually joinable — and reads as
     * "starts in 8 minutes" rather than as a dead control before that.
     */
    public function learnerJoinState(PocZoomMeeting $meeting): string
    {
        if (in_array($meeting->status, ['completed', 'cancelled'], true) || $meeting->actual_end_at) {
            return 'finished';
        }

        // A class still live past its booked end is still joinable — overrun is normal.
        if ($meeting->status === 'live') {
            return 'joinable';
        }

        if (now()->greaterThan($meeting->scheduledEndAt())) {
            return 'finished';
        }

        $opensAt = $meeting->start_at->copy()->subMinutes((int) config('zoom.learner_gate_minutes'));

        return now()->greaterThanOrEqualTo($opensAt) ? 'joinable' : 'not_yet';
    }

    /**
     * The class a Zoom webhook is about, or null if it is about a meeting this
     * POC did not create.
     *
     * ⚠️ NARROW BY INSTANCE WHERE THERE IS ONE. Both pool accounts are Basic, and
     * a Basic 40-minute cut reopens the same class the same day under a new
     * instance uuid — so one scheduled class can produce meeting.ended for
     * instance A while instance B is live. Matching on the meeting number alone
     * would end the wrong sitting.
     */
    public function resolveWebhookMeeting(array $payload): ?PocZoomMeeting
    {
        $object = $payload['payload']['object'] ?? [];

        $meetingUid = isset($object['id']) ? (string) $object['id'] : null;

        if (! $meetingUid) {
            return null;
        }

        $query = PocZoomMeeting::where('provider_meeting_uid', $meetingUid);

        $instanceUid = $object['uuid'] ?? null;

        if ($instanceUid) {
            /*
            | Rows that have not yet learned their instance uuid stay eligible —
            | meeting.started is what supplies it, so requiring a match would
            | make the first event about a class unresolvable.
            */
            $query->where(function ($q) use ($instanceUid) {
                $q->whereNull('provider_instance_uid')
                    ->orWhere('provider_instance_uid', $instanceUid);
            });
        }

        return $query->orderByDesc('start_at')->first();
    }

    /**
     * The single guarded write that ends a class. Both release tiers call it.
     *
     * ⚠️ END A MEETING, NEVER "FREE AN ACCOUNT". There is no account-level
     * release operation in this design and none should be added. Occupancy is
     * derived, so the only write either tier performs is stamping one meeting
     * row — which is what makes it impossible for a late webhook to free an
     * account that is currently teaching. THIS IS THE INVARIANT TO PROTECT.
     *
     * ⚠️ FIRST WRITER WINS, ENFORCED IN THE UPDATE. A poll at 11:05 can conclude
     * a class is over, and the delayed meeting.ended for that same class can
     * arrive at 11:10 — by which time the account may already be teaching a
     * class that started at 11:06. Zero rows affected means somebody got there
     * first; that is the normal case, not an error.
     *
     * @return bool  true if this caller was the one that ended it
     */
    public function markEnded(PocZoomMeeting $meeting, Carbon $endedAt): bool
    {
        $updated = PocZoomMeeting::where('id', $meeting->id)
            ->whereNull('actual_end_at')        // ← the guard
            ->update([
                'actual_end_at' => $endedAt,
                'status' => 'completed',
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            Log::debug('Zoom POC: class was already ended by the other release tier.', [
                'meeting_id' => $meeting->id,
            ]);

            return false;
        }

        $meeting->refresh();

        return true;
    }

    /** meeting.started — correct the optimistic timestamp, and learn the instance uuid. */
    public function markStarted(PocZoomMeeting $meeting, Carbon $startedAt, ?string $instanceUid): void
    {
        $meeting->forceFill([
            'status' => $meeting->actual_end_at ? $meeting->status : 'live',
            'actual_start_at' => $startedAt,
            'provider_instance_uid' => $instanceUid ?: $meeting->provider_instance_uid,
        ])->save();
    }

    /** Book the Zoom meeting for this class on a given account. */
    protected function createZoomMeetingFor(PocZoomMeeting $meeting, ZoomHostAccount $account): array
    {
        return $this->zoom->createMeeting($account->zoom_user_id, [
            'topic' => $meeting->title,
            'type' => 2,
            'start_time' => $meeting->start_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'duration' => $meeting->duration_minutes,
            'timezone' => (string) config('zoom.timezone'),
        ]);
    }

    /**
     * Name the class that is in the way, so the instructor knows whether to wait
     * or to call someone.
     */
    protected function busyMessageFor(PocZoomMeeting $meeting, ZoomHostAccount $reserved): string
    {
        $blocker = PocZoomMeeting::where('host_account_id', $reserved->id)
            ->where('id', '<>', $meeting->id)
            ->whereNotNull('actual_start_at')
            ->whereNull('actual_end_at')
            ->orderByDesc('actual_start_at')
            ->first();

        if (! $reserved->is_active) {
            return "{$reserved->label} has been taken out of service and no other host account is free. "
                . 'Press Start again in a few minutes.';
        }

        return $blocker
            ? "{$reserved->label} is still running \"{$blocker->title}\", which overran. "
                . 'No other host account is free — press Start again in a few minutes.'
            : "{$reserved->label} is still in a meeting and no other host account is free. "
                . 'Press Start again in a few minutes.';
    }
}

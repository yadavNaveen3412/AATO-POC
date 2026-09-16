<?php

namespace App\Services\Zoom;

use App\Models\PocZoomMeeting;
use App\Models\ZoomHostAccount;
use Illuminate\Support\Carbon;

/**
 * Which pool account should this class run on?
 *
 * ── OCCUPANCY IS A QUERY, NEVER A FLAG
 *
 * Nothing here marks an account busy and later relies on having done so. Both
 * questions below are answered by counting rows in poc_zoom_meetings, so there
 * is no state to leak when a webhook is dropped, a tab is closed, or a request
 * dies halfway.
 *
 * ── TWO QUESTIONS, AND THEY ARE NOT THE SAME QUESTION
 *
 *   "Can I book a class at 11:00?"   asked at booking, answered from the
 *                                    PLANNED schedule — allocate() below.
 *
 *   "Is Host 1 free right NOW?"      asked at start, answered from OBSERVED
 *                                    timestamps — observablyFreeAccounts(),
 *                                    used by MeetingService::resolveHostFor.
 *
 * A class booked 10:00-11:00 may still be running at 11:10. Answering the
 * second question with the first is what makes a class fail in front of
 * learners: the schedule calls the account free, and Zoom refuses the second
 * meeting on a host that is already hosting one.
 */
class HostPoolAllocator
{
    public function __construct(protected ZoomClient $zoom)
    {
    }

    /**
     * The account this class should be booked onto.
     *
     * ⚠️ CALL THIS INSIDE THE SAME TRANSACTION AS THE INSERT THAT FOLLOWS IT.
     * Counting overlaps and then inserting is a time-of-check/time-of-use race:
     * two planners booking simultaneously both count zero on Host 1 and both
     * take it. The FOR UPDATE below only helps if the caller holds the
     * transaction open until the row exists — see MeetingService::schedule.
     *
     * @throws NoHostAvailableException when the whole pool is booked for this window
     */
    public function allocate(Carbon $start, int $durationMinutes, ?string $ignoreMeetingId = null): ZoomHostAccount
    {
        $end = $start->copy()->addMinutes($durationMinutes);

        /*
        | Locked for the life of the caller's transaction. Without this, the
        | count below is a snapshot that another planner can invalidate between
        | here and the insert.
        */
        $accounts = ZoomHostAccount::where('is_active', true)
            ->lockForUpdate()
            ->get();

        $free = $accounts->filter(
            fn (ZoomHostAccount $a) => $this->plannedOverlapCount($a, $start, $end, $ignoreMeetingId) < $a->max_concurrent
        );

        if ($free->isEmpty()) {
            throw new NoHostAvailableException(
                'No host account is free in this window. Every Zoom licence is already '
                . 'booked for ' . $start->format('D j M, H:i') . '-' . $end->format('H:i') . '.'
            );
        }

        return $this->spread($free);
    }

    /**
     * How many classes already overlap [start, end) on this account.
     *
     * Free when the answer is below max_concurrent — normally 1.
     *
     * `cancelled` is excluded on purpose, and it is what buys back the one real
     * advantage just-in-time allocation had: cancelling a class frees its slot.
     * The row survives for the record, the window becomes bookable again, and
     * no-show reclamation arrives without any of the JIT machinery.
     */
    protected function plannedOverlapCount(
        ZoomHostAccount $account,
        Carbon $start,
        Carbon $end,
        ?string $ignoreMeetingId = null,
    ): int {
        return PocZoomMeeting::where('host_account_id', $account->id)
            ->where('status', '<>', 'cancelled')
            ->when($ignoreMeetingId, fn ($q) => $q->where('id', '<>', $ignoreMeetingId))
            ->where('start_at', '<', $end)
            ->whereRaw('DATE_ADD(start_at, INTERVAL duration_minutes MINUTE) > ?', [$start])
            ->count();
    }

    /**
     * The active accounts that are not running a class at this moment.
     *
     * ⚠️ NOT the same filter as allocate(). This one ignores the schedule
     * entirely and reads only what was observed to happen, because a class that
     * is physically running holds the account whatever its paperwork says.
     * Status is deliberately not filtered here: cancelling a live class should
     * END the meeting, not merely relabel it.
     *
     * Ordered by the spread rule, so the caller can walk it and take the first.
     *
     * @param  string|null  $ignoreMeetingId  the class being started — its own
     *         optimistic actual_start_at must not make its own account look busy,
     *         or the try-again button refuses every retry.
     * @return \Illuminate\Support\Collection<int, ZoomHostAccount>
     */
    public function observablyFreeAccounts(?string $ignoreMeetingId = null)
    {
        $accounts = ZoomHostAccount::where('is_active', true)->get();

        $free = $accounts->filter(
            fn (ZoomHostAccount $a) => $this->isObservablyFree($a, $ignoreMeetingId)
        );

        return $this->spreadOrder($free);
    }

    /**
     * Is this account free right now?
     *
     * Local state first, and Zoom only when local state says busy AND the
     * blocking class is already past its scheduled end. That is the whole of
     * tier 2: no background jobs, no scheduled sweeps, at most one API call per
     * candidate account per start attempt. If nobody wants Host 1 at 11:00,
     * whether it is free is a question no one asked.
     */
    public function isObservablyFree(ZoomHostAccount $account, ?string $ignoreMeetingId = null): bool
    {
        $blocking = $this->blockingMeetings($account, $ignoreMeetingId);

        if ($blocking->count() < $account->max_concurrent) {
            return true;
        }

        /*
        | Local state says busy. Believe it only while the blocking class is
        | still within its booked time — before its scheduled end there is
        | nothing surprising about it running, and polling would be noise.
        */
        $overrunning = $blocking->filter(fn (PocZoomMeeting $m) => $m->scheduledEndAt()->isPast());

        if ($overrunning->isEmpty()) {
            return false;
        }

        // Tier 2. An empty live list means the account is free, whatever the rows say.
        try {
            $live = $this->zoom->liveMeetings($account->zoom_user_id);
        } catch (\Throwable $e) {
            /*
            | Zoom unreachable or rate-limited. Fall back to what local state
            | said, which is "busy" — tiers degrade in latency, never into
            | handing out an account that is teaching.
            */
            report($e);

            return false;
        }

        if ($live !== []) {
            return false;
        }

        /*
        | ⚠️ now(), not the real end time. An empty live list says the meeting is
        | over; it does not say when it ended. That upper bound is minutes late
        | at worst and entirely sufficient for deciding occupancy, which is all
        | this is for. GET /past_meetings/{instanceUuid} is the call that gives
        | an accurate end time, and it is the right one only once attendance
        | needs it — by then meeting.started has supplied the uuid.
        */
        /*
        | Resolved here rather than injected, because MeetingService depends on
        | this class and constructor-injecting it back would be a cycle. The
        | indirection is deliberate all the same: markEnded() is the ONLY place
        | actual_end_at is written, by either release tier, and that single
        | guarded write is what stops a late webhook from ending a class that a
        | poll already ended — or worse, one that is still running.
        */
        $service = app(MeetingService::class);

        foreach ($overrunning as $meeting) {
            $service->markEnded($meeting, now());
        }

        return $this->blockingMeetings($account, $ignoreMeetingId)->count() < $account->max_concurrent;
    }

    /**
     * Classes that have started on this account, have not reported an end, and
     * started recently enough to still plausibly be running.
     *
     * ⚠️ THE STALENESS BOUND IS THE ONLY REASON THIS IS NOT THE FLAG IT REPLACES.
     * A meeting that started five hours ago and never reported an end is
     * presumed over, so a dropped meeting.ended costs a bounded window rather
     * than a permanently stranded licence — and no reaper job is needed.
     *
     * ⚠️ IT IS ALSO THE ONE TIER THAT CAN BE WRONG, and it misfires on its own
     * rather than only when the tiers above fail. A class that simply runs long
     * has no meeting.ended to deliver and nothing to trigger a poll; once the
     * bound passes, the row drops out of this query, local state says free, so
     * no poll is made and the account is handed out mid-class. Tiers 1 and 2
     * have not failed — they have had no reason to fire. Setting
     * ZOOM_MAX_SESSION_HOURS far above any real class length is the only
     * defence this tier has.
     */
    protected function blockingMeetings(ZoomHostAccount $account, ?string $ignoreMeetingId = null)
    {
        return PocZoomMeeting::where('host_account_id', $account->id)
            ->when($ignoreMeetingId, fn ($q) => $q->where('id', '<>', $ignoreMeetingId))
            ->whereNotNull('actual_start_at')
            ->whereNull('actual_end_at')
            ->where('actual_start_at', '>', now()->subHours((int) config('zoom.max_session_hours')))
            ->get();
    }

    /** The first account under the spread rule. */
    protected function spread($accounts): ZoomHostAccount
    {
        return $this->spreadOrder($accounts)->first();
    }

    /**
     * Prefer the account whose previous class ended longest ago.
     *
     * Back-to-back bookings on one account are the only way overrun hurts, and
     * taking the first free account every time is what creates them. One
     * ordering rule removes most of the problem before it happens.
     *
     * ⚠️ AN ACCOUNT WITH NO PREVIOUS CLASS SORTS FIRST, NOT LAST — never used is
     * the most available state there is. That means nulls first, which is not
     * MariaDB's default for ORDER BY ... DESC and is not PHP's default either;
     * done explicitly here, or a freshly seeded pool row would be the last one
     * ever picked.
     */
    protected function spreadOrder($accounts)
    {
        $lastEnded = $this->lastClassEndPerAccount($accounts->pluck('id')->all());

        return $accounts
            ->sortBy(fn (ZoomHostAccount $a) => $lastEnded[$a->id] ?? '', SORT_STRING)
            ->values();
    }

    /**
     * When each account's most recent class finished — observed end where we
     * have one, scheduled end otherwise.
     *
     * @param  array<int, string>  $accountIds
     * @return array<string, string>  account id => datetime string
     */
    protected function lastClassEndPerAccount(array $accountIds): array
    {
        if ($accountIds === []) {
            return [];
        }

        return PocZoomMeeting::whereIn('host_account_id', $accountIds)
            ->where('status', '<>', 'cancelled')
            ->groupBy('host_account_id')
            ->select('host_account_id')
            ->selectRaw(
                'MAX(COALESCE(actual_end_at, DATE_ADD(start_at, INTERVAL duration_minutes MINUTE))) as last_end'
            )
            ->pluck('last_end', 'host_account_id')
            ->all();
    }
}

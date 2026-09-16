<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One scheduled online class, and the pool account it runs on.
 *
 * `poc_` prefixed because this is a throwaway demonstration table; staff/ has
 * its own `zoom_meetings` and the two must not be confused.
 */
class PocZoomMeeting extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'course_id',
        'host_account_id',
        'instructor_user_id',
        'title',
        'start_at',
        'duration_minutes',
        'provider_meeting_uid',
        'provider_instance_uid',
        'join_url',
        'status',
        'actual_start_at',
        'actual_end_at',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'duration_minutes' => 'integer',
            'actual_start_at' => 'datetime',
            'actual_end_at' => 'datetime',
        ];
    }

    /** The licence this class runs on. Can change at start time — see MeetingService::resolveHostFor. */
    public function hostAccount()
    {
        return $this->belongsTo(ZoomHostAccount::class, 'host_account_id');
    }

    /** The one person who may press Start. */
    public function instructor()
    {
        return $this->belongsTo(User::class, 'instructor_user_id');
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /*
    |---------------------------------------------------------------------
    | The three tabs — Upcoming, Live now, Past
    |---------------------------------------------------------------------
    |
    | ⚠️ WHICH TAB A CLASS IS ON IS DECIDED HERE, ON THE SERVER, AND NEVER IN
    | THE BROWSER. A frontend that compares start_at with its own clock
    | disagrees with this the moment the two differ — and the server's clock is
    | the one the learner's join gate already uses, so a class the learner can
    | enter must not be sitting on the instructor's Upcoming tab.
    |
    | The three are exhaustive and mutually exclusive: every row is on exactly
    | one tab, which is what lets the tabs be one list under a filter rather
    | than three lists that can disagree.
    */

    /**
     * Running now, or open for people to arrive.
     *
     * Two ways in, and the second is what makes the tab useful before anyone
     * has pressed anything:
     *
     *   · status `live` — the credential was handed over, or Zoom sent
     *     meeting.started. A fact, not a comparison with the clock.
     *   · the door has opened — within the learner gate of its start and not
     *     past its end. This is the state the assigned instructor needs, because
     *     pressing Start is what MAKES a class live; requiring it to be live
     *     already would be a door that only opens from the inside.
     *
     * ⚠️ THE STALENESS BOUND APPEARS HERE TOO, and deliberately the same one the
     * occupancy query uses. A class marked live whose meeting.ended never
     * arrived would otherwise sit on this tab for ever. Reusing
     * ZOOM_MAX_SESSION_HOURS means the tab and the allocator can never disagree
     * about whether something is still running.
     */
    public function scopeLiveNow($query)
    {
        $gate = (int) config('zoom.learner_gate_minutes');
        $staleAfter = now()->subHours((int) config('zoom.max_session_hours'));

        return $query->where(function ($q) use ($gate, $staleAfter) {
            $q->where(function ($started) use ($staleAfter) {
                $started->where('status', 'live')
                    ->where(function ($fresh) use ($staleAfter) {
                        $fresh->whereNull('actual_start_at')
                            ->orWhere('actual_start_at', '>', $staleAfter);
                    });
            })->orWhere(function ($open) use ($gate) {
                $open->where('status', 'scheduled')
                    ->where('start_at', '<=', now()->addMinutes($gate))
                    ->whereRaw('DATE_ADD(start_at, INTERVAL duration_minutes MINUTE) > ?', [now()]);
            });
        });
    }

    /** Scheduled, with its door not yet open. */
    public function scopeUpcoming($query)
    {
        $gate = (int) config('zoom.learner_gate_minutes');

        return $query->where('status', 'scheduled')
            ->where('start_at', '>', now()->addMinutes($gate));
    }

    /**
     * Over, one way or another.
     *
     * Four ways to be past, and the last two are the ones a naive
     * `status = completed` would miss: a class nobody ever started, and a class
     * marked live whose end was never reported.
     */
    public function scopePast($query)
    {
        $staleAfter = now()->subHours((int) config('zoom.max_session_hours'));

        return $query->where(function ($q) use ($staleAfter) {
            $q->whereIn('status', ['completed', 'cancelled'])
                ->orWhere(function ($never) {
                    // Scheduled, never started, and its window has closed.
                    $never->where('status', 'scheduled')
                        ->whereRaw('DATE_ADD(start_at, INTERVAL duration_minutes MINUTE) <= ?', [now()]);
                })
                ->orWhere(function ($stale) use ($staleAfter) {
                    // Live, but long enough ago that it is presumed over.
                    $stale->where('status', 'live')
                        ->whereNotNull('actual_start_at')
                        ->where('actual_start_at', '<=', $staleAfter);
                });
        });
    }

    /** When this class is scheduled to finish. The planned end, not the observed one. */
    public function scheduledEndAt(): \Illuminate\Support\Carbon
    {
        return $this->start_at->copy()->addMinutes($this->duration_minutes);
    }
}

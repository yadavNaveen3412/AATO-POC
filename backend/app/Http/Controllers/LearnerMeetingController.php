<?php

namespace App\Http\Controllers;

use App\Models\PocZoomMeeting;
use App\Services\Zoom\MeetingService;
use Illuminate\Http\Request;

/**
 * The learner's own timetable, and the door into a class.
 *
 * ⚠️ A SEPARATE CONTROLLER, NOT A BRANCH INSIDE ZoomPocController — and the
 * reason is the shape of what it returns rather than tidiness.
 *
 * The staff view answers "which licence is this class on, which instructor is
 * teaching it, what is its Zoom meeting number, when did it actually start".
 * None of that is a learner's business, and a shared presenter with fields
 * stripped out by a role check is exactly how one of them survives a refactor
 * and leaks. Two presenters that never knew about each other cannot leak into
 * each other.
 *
 * The same split exists on the staff/ side, where the learner's join route
 * deliberately does not live in the Meetings module.
 */
class LearnerMeetingController extends Controller
{
    public function __construct(protected MeetingService $meetings)
    {
    }

    /**
     * Every class this learner may attend.
     *
     * ⚠️ POC SIMPLIFICATION, AND THE ONE PLACE THIS DIVERGES FROM PRODUCTION:
     * there is no enrolment in this app, so every learner sees every class.
     * `staff/` scopes the equivalent list by `tro_enrollments`, and porting
     * this means replacing the query below with that join — not adding a
     * permission check, which is the wrong tool. Flagged here rather than
     * discovered later, because "all learners see all classes" is a sentence
     * nobody should read for the first time in production.
     */
    public function index(Request $request)
    {
        $meetings = PocZoomMeeting::with(['instructor', 'course'])
            ->where('status', '<>', 'cancelled')
            ->orderBy('start_at')
            ->get()
            ->map(fn (PocZoomMeeting $m) => $this->present($m));

        return response()->json($meetings);
    }

    /**
     * The join link, handed over only while the door is open.
     *
     * ⚠️ FETCHED AT JOIN TIME, NEVER HELD. Re-allocation on overrun creates a
     * new Zoom meeting on a different pool account and deletes the old one, so
     * a link the learner picked up five minutes ago can point at a meeting that
     * no longer exists. The portal polls this while the gate is open for
     * exactly that reason — and it is why a join link must never be emailed or
     * embedded in a calendar invitation.
     */
    public function join(PocZoomMeeting $meeting)
    {
        $state = $this->meetings->learnerJoinState($meeting);

        if ($state !== 'joinable') {
            return response()->json([
                'state' => $state,
                'message' => $state === 'finished'
                    ? 'This class has finished.'
                    : 'This class is not open yet. The door opens '
                        . config('zoom.learner_gate_minutes') . ' minutes before it starts.',
            ], 409);
        }

        return response()->json([
            'state' => $state,
            'join_url' => $meeting->join_url,
        ]);
    }

    /**
     * One class, as a learner should see it.
     *
     * ⚠️ NOTE WHAT IS ABSENT. No host account, no Zoom meeting number, no
     * instructor email, no actual_start_at. Which organisational licence a class
     * runs on is an implementation detail of the pool — and the whole point of
     * the pool is that the person attending never needs to know. A learner who
     * can see it would also be the first to notice when it changes underneath
     * them on re-allocation, which is a question with no useful answer.
     */
    protected function present(PocZoomMeeting $meeting): array
    {
        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'course' => $meeting->course?->title,
            'start_at' => $meeting->start_at?->toIso8601String(),
            'duration_minutes' => $meeting->duration_minutes,
            'instructor_name' => $meeting->instructor?->name,
            'join_state' => $this->meetings->learnerJoinState($meeting),
        ];
    }
}

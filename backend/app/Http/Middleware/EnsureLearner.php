<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Is the person signed in a learner?"
 *
 * ⚠️ NO CAPABILITY, AND THAT IS A DESIGN DECISION RATHER THAN A SHORTCUT.
 *
 * Your own timetable is not a privilege an administrator grants — it is what
 * being on a course means. Inventing a `meetings.view-own` capability would mean
 * seeding it, granting it to every learner, checking it in the frontend, and
 * unpicking all of that later, to express a fact that two things already settle:
 * you hold the learner role, and every row these routes return is a class you
 * may attend.
 *
 * It is the same split the staff side already draws: scheduling classes is staff
 * work gated on a capability, and attending the one you are enrolled on is not a
 * privilege at all.
 *
 * ⚠️ A STAFF MEMBER WHO IS ALSO A LEARNER PASSES THIS. Holding another role does
 * not stop someone being enrolled, and their own classes are theirs to see. What
 * no role gets them here is somebody else's — that is the service's job, not
 * this middleware's.
 *
 * Note the asymmetry with the frontend's isStaff(): a user who is both lands in
 * the STAFF shell, because the learner portal has no route back into it. This
 * middleware is the narrower question — may this person call a learner
 * endpoint — and the answer there is yes.
 */
class EnsureLearner
{
    /**
     * Role keys that mean "learner".
     *
     * Only `learner` is seeded. `student` is a defensive alias — role keys are
     * free text, and an AATO renaming the role should not silently lock its
     * learners out. The frontend holds the same pair in utils/role.utils.js;
     * that duplication crosses a language boundary and cannot be avoided.
     */
    public const LEARNER_ROLES = ['learner', 'student'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401, 'Unauthenticated.');
        }

        if (! self::isLearner($user)) {
            /*
            | Deliberately not "you need permission X" — there is no permission
            | to ask for. The honest message is that this screen is not for
            | staff, who read the same classes through the staff view.
            */
            abort(403, 'This is a learner\'s own timetable. Staff see classes through the Zoom Host Pool screen.');
        }

        return $next($request);
    }

    /** Does this user hold any learner role? */
    public static function isLearner(User $user): bool
    {
        return $user->roles->contains(
            fn ($role) => in_array(strtolower((string) $role->key), self::LEARNER_ROLES, true)
        );
    }
}

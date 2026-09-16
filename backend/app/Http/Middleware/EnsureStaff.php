<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Does this person belong in the staff application?"
 *
 * The other half of EnsureLearner, and it exists because the staff routes were
 * gated on `auth:sanctum` alone — which let a signed-in learner POST a new class
 * to the scheduling endpoint. The learner portal has no button for it, but a
 * missing button is not an authorisation rule.
 *
 * ⚠️ NOT THE INVERSE OF EnsureLearner, AND THE ASYMMETRY IS THE POINT. Someone
 * can hold both kinds of role — an instructor enrolled on a course is genuinely
 * a learner too — and such a person passes BOTH middlewares. They may read their
 * own classes through the learner portal and schedule through the staff one.
 *
 * ⚠️ NOT A STAFF WHITELIST EITHER. A list of staff role keys only ever grows,
 * and every newly seeded role would silently be refused until somebody
 * remembered to add it here. Anything that is not purely a learner is staff.
 *
 * Mirrors the frontend's isStaff() in utils/role.utils.js, which decides which
 * shell to land somebody in.
 */
class EnsureStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401, 'Unauthenticated.');
        }

        $roles = $user->roles->pluck('key')
            ->map(fn ($key) => strtolower((string) $key));

        // No roles at all counts as staff, matching isStaff().
        $isPurelyLearner = $roles->isNotEmpty()
            && $roles->every(fn ($key) => in_array($key, EnsureLearner::LEARNER_ROLES, true));

        if ($isPurelyLearner) {
            abort(403, 'This is the staff view. Your classes are on your own timetable.');
        }

        return $next($request);
    }
}

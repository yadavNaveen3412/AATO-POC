<?php

namespace App\Http\Middleware;

use App\Models\ContentPackageLaunchToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates the SCORM player's calls.
 *
 * The same single-purpose credential model as cmi5 — one token, one attempt,
 * no access to the learner's own session — reached through a Bearer header
 * because these calls come from our own player page rather than from a
 * conformant cmi5 client with its Basic-slot convention.
 *
 * Worth being clear that this is weaker than the cmi5 arrangement, and not
 * because of the header. SCORM content has to reach window.parent to find the
 * API, so it must run on an origin that can see our page — which means the
 * isolation cmi5 allows is not available here at all.
 */
class ScormTokenAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if ($token === null || $token === '') {
            return response()->json(['message' => 'Missing SCORM authorisation.'], 401);
        }

        $record = ContentPackageLaunchToken::with('session')
            ->where('auth_token_hash', ContentPackageLaunchToken::hash($token))
            ->first();

        if (! $record || ! $record->authTokenIsValid() || ! $record->session) {
            return response()->json(['message' => 'The SCORM authorisation is not valid for any open session.'], 401);
        }

        // Read from the credential, never from the request body — a player
        // cannot write into another learner's record by naming one.
        $request->attributes->set('scorm_session', $record->session);

        return $next($request);
    }
}

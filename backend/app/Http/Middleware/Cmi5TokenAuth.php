<?php

namespace App\Http\Middleware;

use App\Models\ContentPackageLaunchToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates the AU's calls to the LRS endpoints.
 *
 * These routes are deliberately outside the Sanctum group. The caller is a
 * published Articulate package running in the learner's browser, on a
 * different origin, holding one narrow credential that authorises exactly one
 * session's worth of statements and state — not the learner's app session.
 *
 * That separation is the point of using cmi5 rather than SCORM here: the
 * content never needs, and never gets, the learner's own authentication.
 */
class Cmi5TokenAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->bearerFromBasic($request->header('Authorization'));

        if ($token === null) {
            return $this->deny('Missing cmi5 authorisation.');
        }

        $record = ContentPackageLaunchToken::with('session')
            ->where('auth_token_hash', ContentPackageLaunchToken::hash($token))
            ->first();

        if (! $record || ! $record->authTokenIsValid() || ! $record->session) {
            return $this->deny('The cmi5 authorisation is not valid for any open session.');
        }

        // Everything downstream reads the session from here rather than from
        // anything the AU sends, so a package cannot write into another
        // learner's record by claiming a different actor.
        $request->attributes->set('cmi5_session', $record->session);

        /*
        | Any authenticated call is the learner still being there.
        |
        | Here rather than in the statement handler because statements are the
        | minority of what a running course sends. Rise reports progress by
        | writing its resume document, not by sending statements, so a learner
        | reading their way through a chapter produces a steady stream of State
        | API writes and nothing else. Measuring liveness from statements alone
        | froze last_activity_at at `initialized`, which made every abandoned
        | attempt look like it lasted no time at all.
        |
        | Throttled inside markActive(), so a chatty package cannot turn every
        | page turn into an audit row.
        */
        $record->session->markActive();

        $response = $next($request);

        return $response->header('X-Experience-API-Version', '1.0.3');
    }

    /** cmi5 puts the auth token straight into the Basic credential slot. */
    private function bearerFromBasic(?string $header): ?string
    {
        if ($header === null || ! str_starts_with($header, 'Basic ')) {
            return null;
        }

        $value = trim(substr($header, 6));

        return $value === '' ? null : $value;
    }

    private function deny(string $message): Response
    {
        return response()->json(['message' => $message], 401)
            ->header('X-Experience-API-Version', '1.0.3');
    }
}

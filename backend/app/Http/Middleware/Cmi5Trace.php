<?php

namespace App\Http\Middleware;

use App\Models\ContentPackageLaunchToken;
use App\Models\ContentPackageSession;
use App\Models\ContentPackageTraffic;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Records every call the published package makes to the cmi5 endpoints.
 *
 * Middleware rather than controller code, and sitting OUTSIDE the token check,
 * so it captures the calls no controller ever sees: unauthenticated ones,
 * malformed ones, and requests to endpoints we have not implemented. Those are
 * the interesting ones — a controller can only record what it was reached by,
 * and the question this answers is what Articulate tries to do, not what we
 * happened to accept.
 *
 * Never allowed to break a launch: a learner's session matters and a diagnostic
 * does not, so a failure to record is caught rather than raised.
 *
 * It is not, however, allowed to fail quietly. A trace that swallows its own
 * errors reports "the package sent nothing" — which is both the most alarming
 * thing this screen can say and the easiest thing for it to say by accident.
 * So a failure is logged, and under test it is fatal, because a broken trace
 * should fail the build rather than silently weaken every attempt after it.
 */
class Cmi5Trace
{
    /** Headers that authenticate rather than describe. Never stored. */
    private const REDACTED = [
        'authorization', 'proxy-authorization', 'cookie', 'set-cookie',
        'x-csrf-token', 'x-xsrf-token',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('cmi5.trace')) {
            return $next($request);
        }

        $receivedAt = now();
        $started = microtime(true);

        // Read before the controller does. Symfony caches the result, so this
        // does not consume php://input out from under the request.
        $body = $this->safeContent($request);

        $response = $next($request);

        try {
            $this->record($request, $response, $body, $receivedAt, $started);
        } catch (Throwable $e) {
            Log::warning('cmi5 trace could not record a call', [
                'method' => $request->getMethod(),
                'path' => $request->getPathInfo(),
                'status' => $response->getStatusCode(),
                'exception' => $e,
            ]);

            if (app()->runningUnitTests()) {
                throw $e;
            }
        }

        return $response;
    }

    private function record(
        Request $request,
        Response $response,
        string $body,
        \DateTimeInterface $receivedAt,
        float $started,
    ): void {
        $limit = (int) config('cmi5.trace_body_limit');
        $session = $this->session($request);
        $responseBody = $this->responseBody($response);

        ContentPackageTraffic::create([
            'content_package_session_id' => $session?->id,
            'method' => $request->getMethod(),
            'path' => Str::limit($request->getPathInfo(), 500, ''),
            'query' => $this->utf8($request->query()) ?: null,
            'request_headers' => $this->headers($request),
            'request_body' => Str::limit($this->text($body), $limit, ' …[truncated]'),
            'request_bytes' => strlen($body),
            'response_status' => $response->getStatusCode(),
            'response_body' => Str::limit($this->text($responseBody), $limit, ' …[truncated]'),
            'response_bytes' => strlen($responseBody),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),

            // Set by the catch-all endpoint. Anything it answered is something
            // the content asked for that this LMS does not provide.
            'handled' => ! $request->attributes->get('cmi5_unhandled', false),
            'received_at' => $receivedAt,
        ]);
    }

    /**
     * Which attempt this call belongs to.
     *
     * The token middleware names the session for anything it let through. A
     * call it never ran on — one to an endpoint we do not implement, or one it
     * rejected — has no attribute set, and those are precisely the calls worth
     * attributing. So the credential is resolved here as well. It authorises
     * nothing: the request has already been answered by the time this runs.
     */
    private function session(Request $request): ?ContentPackageSession
    {
        $session = $request->attributes->get('cmi5_session');

        if ($session instanceof ContentPackageSession) {
            return $session;
        }

        $header = $request->header('Authorization');

        if (! is_string($header) || ! str_starts_with($header, 'Basic ')) {
            return null;
        }

        $token = trim(substr($header, 6));

        if ($token === '') {
            return null;
        }

        return ContentPackageLaunchToken::where('auth_token_hash', ContentPackageLaunchToken::hash($token))
            ->first()?->session;
    }

    /** @return array<string, string> */
    private function headers(Request $request): array
    {
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $key = strtolower($name);

            /*
            | php-auth-user and php-auth-pw are not headers the client sent.
            | Symfony synthesises them by base64-decoding `Authorization: Basic`
            | and splitting on the first colon, so redacting `authorization`
            | alone leaves the credential in the trace in a second form.
            |
            | A cmi5 auth token is not a base64 user:pass pair, so decoding it
            | yields arbitrary bytes — which is also why this was not merely
            | leaking the credential but making the row impossible to store:
            | those bytes are not valid UTF-8 and a json column cannot hold them.
            */
            $redact = in_array($key, self::REDACTED, true) || str_starts_with($key, 'php-auth');

            $headers[$key] = $redact
                ? '[redacted]'
                : $this->text(implode(', ', array_map(strval(...), $values)));
        }

        return $headers;
    }

    /**
     * Make a value safe to store as JSON without discarding it.
     *
     * A trace records whatever the content chose to send, and content is under
     * no obligation to send UTF-8. Anything that is not gets kept as base64 and
     * labelled, because a diagnostic that drops the one call it could not parse
     * is worse than useless — that call is likely the one being looked for.
     */
    private function text(string $value): string
    {
        if ($value === '' || mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        return '[not utf-8, base64] '.base64_encode($value);
    }

    /** @return array<mixed> */
    private function utf8(array $values): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = match (true) {
                is_string($value) => $this->text($value),
                is_array($value) => $this->utf8($value),
                default => $value,
            };
        }

        return $values;
    }

    private function safeContent(Request $request): string
    {
        try {
            $content = $request->getContent();
        } catch (Throwable) {
            return '';
        }

        return is_string($content) ? $content : '';
    }

    /** A streamed body cannot be read without consuming it. */
    private function responseBody(Response $response): string
    {
        if ($response instanceof StreamedResponse) {
            return '[streamed]';
        }

        $content = $response->getContent();

        return is_string($content) ? $content : '';
    }
}

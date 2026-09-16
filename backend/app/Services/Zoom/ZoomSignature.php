<?php

namespace App\Services\Zoom;

/**
 * Zoom webhook signature verification.
 *
 * ⚠️ THIS IS THE ONLY THING STANDING BETWEEN A PUBLIC URL AND THE CLASS RECORD.
 *
 * The webhook route is outside auth:sanctum — it has to be, Zoom holds no token
 * and cannot be issued one — so this function IS the authentication. Anyone on
 * the internet can POST to it. If it returns true for a body Zoom did not sign,
 * a stranger can end any class in progress and free the licence underneath it.
 *
 * Every branch therefore FAILS CLOSED: an empty secret returns false rather
 * than skipping the check.
 *
 * ── THE FORMAT, WHICH IS NOT STRIPE'S
 *
 * Zoom sends two headers rather than one packed field:
 *
 *     x-zm-request-timestamp: 1614556800
 *     x-zm-signature:         v0=<hex>
 *
 * and the signed message is the literal string "v0:{timestamp}:{raw body}",
 * HMAC-SHA256 under the app's Secret Token.
 *
 * ⚠️ THE RAW BODY, NEVER A RE-ENCODED ARRAY. The HMAC covers the bytes Zoom
 * sent; json_encode(json_decode($body)) is not those bytes — key order, unicode
 * escaping and float formatting all differ — so a caller that re-encodes
 * rejects every genuine webhook. Pass $request->getContent().
 *
 * ⚠️ THE SECRET TOKEN IS NOT THE OAUTH CLIENT SECRET. Zoom's app has both, on
 * different tabs, and they look alike. Signing with the wrong one fails in the
 * safe direction — it refuses everything — but it presents as "webhooks never
 * arrive" rather than as an error.
 */
class ZoomSignature
{
    private const VERSION = 'v0';

    public const DEFAULT_TOLERANCE = 300;

    public static function verify(
        string $payload,
        string $signature,
        string $timestamp,
        string $secret,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): bool {
        // NOT CONFIGURED IS NOT VERIFIED.
        if ($secret === '' || $signature === '' || ! ctype_digit($timestamp)) {
            return false;
        }

        $now ??= time();

        /*
        | A non-positive tolerance means "use the default", never "no limit" —
        | (int) env(...) yields 0 for an empty value and for any typo, and with
        | 0 a body captured a year ago verifies.
        */
        $tolerance = $tolerance > 0 ? $tolerance : self::DEFAULT_TOLERANCE;

        // Both directions: a timestamp far in the future is as wrong as an old one.
        if (abs($now - (int) $timestamp) > $tolerance) {
            return false;
        }

        $expected = self::VERSION . '=' . hash_hmac(
            'sha256',
            self::VERSION . ':' . $timestamp . ':' . $payload,
            $secret,
        );

        /*
        | hash_equals, not ===. String comparison short-circuits on the first
        | differing byte and leaks how much of a guess was right through timing.
        */
        return hash_equals($expected, $signature);
    }

    /**
     * The answer to Zoom's endpoint.url_validation challenge.
     *
     * ⚠️ NOT DECORATION — WITHOUT IT THE ENDPOINT CANNOT BE SAVED AT ALL. Zoom
     * POSTs a plainToken when somebody clicks Validate in the app's Feature tab
     * and refuses to enable the subscription unless the reply carries that
     * token back alongside its HMAC. Re-sent whenever the URL is edited.
     *
     * @return array{plainToken: string, encryptedToken: string}
     */
    public static function urlValidationResponse(string $plainToken, string $secret): array
    {
        return [
            'plainToken' => $plainToken,
            'encryptedToken' => hash_hmac('sha256', $plainToken, $secret),
        ];
    }
}

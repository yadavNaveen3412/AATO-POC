<?php

namespace App\Services\Zoom;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A thin HTTP wrapper over the six Zoom calls this POC makes. Nothing more —
 * all policy lives in MeetingService and HostPoolAllocator.
 *
 * ── SERVER-TO-SERVER OAUTH, ONE ACCOUNT
 *
 * Every call here acts as the AATO Zoom account, not as an instructor. That is
 * the point: an instructor holds no licence, never signs into Zoom, and is
 * handed a credential minted for a pool account they do not own.
 */
class ZoomClient
{
    /**
     * Zoom's account-credentials token lasts an hour. Caching it for the full
     * hour hands the last request in the window a token that expires in
     * flight; sixty seconds of headroom costs one extra mint an hour.
     */
    private const TOKEN_SKEW_SECONDS = 60;

    /**
     * ⚠️ A PREFIX, NOT THE KEY — the credentials are hashed in by tokenCacheKey().
     *
     * A token belongs to ONE Zoom account. Cached under a fixed string, the
     * hour after somebody edits .env still serves the PREVIOUS account's token:
     * every call 401s, the new credentials look wrong, and nothing in the error
     * points at the cache.
     */
    private const CACHE_PREFIX = 'aato.poc.zoom_access_token';

    protected string $apiUrl;

    public function __construct()
    {
        $this->apiUrl = rtrim((string) config('zoom.api_url'), '/');
    }

    /**
     * A Server-to-Server OAuth access token, cached just under its lifetime.
     */
    public function accessToken(): string
    {
        $key = $this->tokenCacheKey();

        if ($cached = Cache::get($key)) {
            return $cached;
        }

        $response = Http::asForm()
            ->withBasicAuth(
                (string) config('zoom.client_id'),
                (string) config('zoom.client_secret'),
            )
            ->acceptJson()
            ->post((string) config('zoom.oauth_url'), [
                'grant_type' => 'account_credentials',
                'account_id' => (string) config('zoom.account_id'),
            ]);

        if ($response->failed()) {
            throw new RuntimeException(
                'Zoom refused the credentials: ' . $this->errorFrom($response)
            );
        }

        $token = $response->json('access_token');

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Zoom returned no access token.');
        }

        $lifetime = (int) ($response->json('expires_in') ?? 3600);

        Cache::put($key, $token, max(60, $lifetime - self::TOKEN_SKEW_SECONDS));

        return $token;
    }

    /**
     * Book a class on a pool account.
     *
     * ⚠️ TYPE 2 (SCHEDULED), NOT 3. A type-3 persistent door stays open for the
     * life of a course, which would hold a pool account hostage — the pool
     * requires per-occurrence meetings so the account is free between classes.
     * (Type 8 is separately wrong: it needs a repeating PATTERN, and a training
     * calendar is an arbitrary list of dates.)
     *
     * @param  string  $zoomUserId  the pool account's email
     * @return array  Zoom's meeting object
     */
    public function createMeeting(string $zoomUserId, array $payload): array
    {
        $response = $this->request()->post(
            "{$this->apiUrl}/users/" . rawurlencode($zoomUserId) . '/meetings',
            array_merge([
                'type' => 2,
                'settings' => [
                    /*
                    | Zoom rejects join_before_host: true alongside a waiting
                    | room, and the waiting room is what makes the instructor's
                    | arrival meaningful — without it learners are in the
                    | meeting whether or not anyone ever starts it.
                    */
                    'waiting_room' => true,
                    'join_before_host' => false,
                ],
            ], $payload),
        );

        if ($response->failed()) {
            throw new RuntimeException(
                "Zoom refused to create the meeting on {$zoomUserId}: " . $this->errorFrom($response)
            );
        }

        return $response->json();
    }

    /**
     * Read a meeting back — for join_url and for diagnostics.
     *
     * ⚠️ This is where a write-but-not-read app fails. Granted
     * meeting:write:admin alone, the POC books every class perfectly and then
     * cannot start a single one, which presents as "the meeting does not
     * exist".
     */
    public function getMeeting(string $meetingUid): array
    {
        $response = $this->request()->get("{$this->apiUrl}/meetings/{$meetingUid}");

        if ($response->failed()) {
            throw new RuntimeException(
                "Zoom could not return meeting {$meetingUid}: " . $this->errorFrom($response)
            );
        }

        return $response->json();
    }

    /**
     * Mint a ZAK — a short-lived credential that makes its bearer the host of
     * that account's meetings. This single call is what the whole POC rests on.
     *
     * ⚠️ GET WITH QUERY PARAMETERS, NOT POST WITH A BODY. Zoom's own docs are
     * read as POST /users/{id}/token by everyone who has written this once;
     * that endpoint answers `{"code":2300,"message":"This API endpoint is not
     * recognized."}`, which reads like a Zoom outage rather than a wrong verb.
     *
     * ⚠️ AND THE ZAK IS NOT SINGLE-USE. Zoom does not burn it on redemption, so
     * the short TTL is the entire mitigation for a leaked one — which is why
     * the value of $ttl matters and why the AATO-side ticket that carries it
     * (ZoomPocController::startTicket) is single-use instead.
     *
     * @param  string  $zoomUserId  the pool account's email
     * @param  int     $ttl         seconds
     */
    public function mintZak(string $zoomUserId, int $ttl): string
    {
        $response = $this->request()->get(
            "{$this->apiUrl}/users/" . rawurlencode($zoomUserId) . '/token',
            ['type' => 'zak', 'ttl' => $ttl],
        );

        if ($response->failed()) {
            throw new RuntimeException(
                "Zoom would not mint a host credential for {$zoomUserId}: " . $this->errorFrom($response)
            );
        }

        $zak = $response->json('token');

        if (! is_string($zak) || $zak === '') {
            throw new RuntimeException("Zoom returned an empty host credential for {$zoomUserId}.");
        }

        return $zak;
    }

    /**
     * What this account is hosting right now. Tier 2 of the release path.
     *
     * An empty list means the account is free, whatever the local rows say.
     *
     * ⚠️ ASK ABOUT THE ACCOUNT, NOT THE MEETING. The alternative —
     * GET /past_meetings/{instanceUuid} for an end_time — needs the instance
     * uuid, which does not exist until the meeting has been opened and arrives
     * via meeting.started. That identifier is missing exactly when a webhook
     * has gone astray, which is precisely when this question gets asked.
     *
     * @return array<int, array>  Zoom's meeting objects, possibly empty
     */
    public function liveMeetings(string $zoomUserId): array
    {
        $response = $this->request()->get(
            "{$this->apiUrl}/users/" . rawurlencode($zoomUserId) . '/meetings',
            ['type' => 'live'],
        );

        if ($response->failed()) {
            throw new RuntimeException(
                "Zoom could not report live meetings for {$zoomUserId}: " . $this->errorFrom($response)
            );
        }

        return $response->json('meetings') ?? [];
    }

    /**
     * Remove the meeting left stranded on the old account by re-allocation.
     *
     * ⚠️ BE PRECISE ABOUT WHAT THE ORPHAN IS. It is OUR meeting, created at
     * schedule time for THIS class and never started. It is not the class that
     * overran — that is a different meeting belonging to a different booking,
     * which is exactly why the old account was busy. Two meetings on one
     * account; only one of them is ours to delete.
     *
     * Deleted rather than left, because a learner who fetched the old link
     * moments before re-allocation would otherwise sit in the waiting room of a
     * meeting nobody will ever start, with no signal at all. A hard "this
     * meeting does not exist" is a far better version of that failure.
     */
    public function deleteMeeting(string $meetingUid): void
    {
        $response = $this->request()->delete("{$this->apiUrl}/meetings/{$meetingUid}");

        // Already gone is the outcome we wanted.
        if ($response->status() === 404) {
            return;
        }

        if ($response->failed()) {
            throw new RuntimeException(
                "Zoom could not delete meeting {$meetingUid}: " . $this->errorFrom($response)
            );
        }
    }

    protected function request()
    {
        return Http::withToken($this->accessToken())->acceptJson();
    }

    /** The cache key for this account's token — credentials mixed in, never fixed. */
    protected function tokenCacheKey(): string
    {
        return self::CACHE_PREFIX . '.' . sha1(implode('|', [
            (string) config('zoom.account_id'),
            (string) config('zoom.client_id'),
            (string) config('zoom.client_secret'),
        ]));
    }

    /**
     * Zoom's own words where it gave any, the status code where it did not.
     *
     * Worth surfacing verbatim: a missing scope answers with the exact scope
     * string it wanted, which turns a day of guessing into a checkbox.
     */
    protected function errorFrom(Response $response): string
    {
        $message = $response->json('message')
            ?? $response->json('error_description')
            ?? $response->json('error')
            ?? $response->body();

        return trim("HTTP {$response->status()} " . (is_string($message) ? $message : json_encode($message)));
    }
}

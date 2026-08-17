<?php

namespace App\Services\Slack;
use Illuminate\Support\Facades\Http;
use App\Models\User;
use App\Models\UserSlackAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class SlackOAuthService
{
    /**
     * Generate Slack OAuth authorization URL.
     */
    public function getAuthorizationUrl(User $user): string
    {
        $state = Crypt::encryptString(json_encode([
            'user_id' => $user->id,
            'nonce' => Str::random(64),
            'iat' => now()->timestamp,
        ]));

        $params = [
            'client_id' => config('slack.client_id'),
            'scope' => implode(',', config('slack.bot_scopes')),
            'user_scope' => implode(',', config('slack.user_scopes')),
            'redirect_uri' => config('slack.redirect_uri'),
            'state' => $state,
        ];

        return config('slack.oauth_url')
            . '/authorize?' . http_build_query($params);
    }

    public function exchangeCodeForToken(string $code): array
    {
        $response = Http::asForm()->post(
            config('slack.api_url') . '/oauth.v2.access',
            [
                'client_id' => config('slack.client_id'),
                'client_secret' => config('slack.client_secret'),
                'code' => $code,
                'redirect_uri' => config('slack.redirect_uri'),
            ]
        );

        if (!$response->successful()) {
            throw new \Exception('Failed to communicate with Slack.');
        }

        $data = $response->json();

        if (!($data['ok'] ?? false)) {
            throw new \Exception($data['error'] ?? 'Slack OAuth failed.');
        }

        return $data;
    }

    public function saveUserSlackAccount(User $user, array $oauthResponse): UserSlackAccount
    {
        return UserSlackAccount::updateOrCreate(
            [
                'user_id' => $user->id,
            ],
            [
                'team_id' => $oauthResponse['team']['id'],
                'team_name' => $oauthResponse['team']['name'],

                'slack_user_id' => $oauthResponse['authed_user']['id'],

                'access_token' => $oauthResponse['authed_user']['access_token'],

                'refresh_token' => $oauthResponse['authed_user']['refresh_token'] ?? null,

                'expires_at' => isset($oauthResponse['authed_user']['expires_in'])
                    ? Carbon::now()->addSeconds($oauthResponse['authed_user']['expires_in'])
                    : null,

                'connected' => true,

                'connected_at' => now(),

                'last_used_at' => now(),
            ]
        );
    }

    public function decodeState(string $state): array
    {
        $payload = json_decode(
            Crypt::decryptString($state),
            true
        );

        if (!$payload) {
            throw new \Exception('Invalid OAuth state.');
        }

        if (
            now()->timestamp - $payload['iat'] > 300
        ) {
            throw new \Exception('OAuth state has expired.');
        }

        return $payload;
    }
}
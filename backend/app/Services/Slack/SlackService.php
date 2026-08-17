<?php

namespace App\Services\Slack;

use App\Models\User;
use App\Models\UserSlackAccount;
use Illuminate\Support\Facades\Http;

class SlackService
{
    protected string $baseUrl;

    protected ?string $token = null;

    public function __construct()
    {
        $this->baseUrl = config('slack.api_url');
    }

    /**
     * Use an arbitrary Slack token.
     */
    public function usingToken(string $token): self
    {
        $clone = clone $this;
        $clone->token = $token;

        return $clone;
    }

    /**
     * Use the application's bot token.
     */
    public function usingBot(): self
    {
        return $this->usingToken(
            config('slack.bot_token')
        );
    }

    /**
     * Use the connected Slack account of an AATO user.
     */
    public function usingUser(User $user): self
    {
        $account = UserSlackAccount::where(
            'user_id',
            $user->id
        )->firstOrFail();

        if (!$account->connected || empty($account->access_token)) {
            throw new \Exception('Slack account is not connected.');
        }

        return $this->usingToken(
            $account->access_token
        );
    }

    protected function client()
    {
        if (!$this->token) {
            throw new \Exception(
                'Slack token has not been configured. Call usingBot() or usingUser() first.'
            );
        }

        return Http::withToken($this->token)
            ->acceptJson();
    }

    protected function request(
        string $method,
        string $endpoint,
        array $payload = []
    ) {
        $response = $this->client()->send(
            strtoupper($method),
            "{$this->baseUrl}/{$endpoint}",
            [
                'query' => strtoupper($method) === 'GET'
                    ? $payload
                    : [],

                'json' => strtoupper($method) !== 'GET'
                    ? $payload
                    : [],
            ]
        );

        if (!$response->successful()) {
            throw new \Exception(
                "Slack API request failed ({$response->status()})"
            );
        }

        $data = $response->json();

        if (!($data['ok'] ?? false)) {
            throw new \Exception(
                $data['error'] ?? 'Unknown Slack API error.'
            );
        }

        return $data;
    }

    /* -----------------------------------------------------------------
     | Authentication
     * -----------------------------------------------------------------*/

    public function authTest()
    {
        return $this->request(
            'GET',
            'auth.test'
        );
    }

    /* -----------------------------------------------------------------
     | Channels
     * -----------------------------------------------------------------*/

    public function listChannels()
    {
        $response = $this->request(
            'GET',
            'conversations.list',
            [
                'types' => 'public_channel,private_channel',
                'exclude_archived' => true,
                'limit' => 1000,
            ]
        );

        return collect($response['channels'])
            ->where('is_member', true)
            ->map(function ($channel) {
                return [
                    'id' => $channel['id'],
                    'name' => $channel['name'],
                    'private' => $channel['is_private'],
                    'members' => $channel['num_members'] ?? null,
                ];
            })
            ->values();
    }

    public function createChannel(string $name)
    {
        $response = $this->request(
            'POST',
            'conversations.create',
            [
                'name' => $name,
            ]
        );

        return [
            'id' => $response['channel']['id'],
            'name' => $response['channel']['name'],
            'private' => $response['channel']['is_private'],
        ];
    }

    public function lookupUserByEmail(string $email)
    {
        $response = $this->request(
            'GET',
            'users.lookupByEmail',
            [
                'email' => $email,
            ]
        );

        return [
            'id' => $response['user']['id'],
            'name' => $response['user']['real_name'],
            'display_name' => $response['user']['profile']['display_name'],
            'email' => $response['user']['profile']['email'],
        ];
    }

    public function openDirectMessage(string $slackUserId)
    {
        $response = $this->request(
            'POST',
            'conversations.open',
            [
                'users' => $slackUserId,
            ]
        );

        return $response['channel']['id'];
    }

    public function sendMessage(
        string $channelId,
        string $message
    ) {
        $response = $this->request(
            'POST',
            'chat.postMessage',
            [
                'channel' => $channelId,
                'text' => $message,
            ]
        );

        return [
            'ts' => $response['ts'],
            'channel' => $response['channel'],
        ];
    }

    public function inviteMembers(
        string $channelId,
        array $memberIds
    ) {
        return $this->request(
            'POST',
            'conversations.invite',
            [
                'channel' => $channelId,
                'users' => implode(',', $memberIds),
            ]
        );
    }

    public function getChannelMembers(string $channelId)
    {
        $response = $this->request(
            'GET',
            'conversations.members',
            [
                'channel' => $channelId,
            ]
        );

        return $response['members'];
    }

    public function getChannelMessages(string $channelId)
    {
        $response = $this->request(
            'GET',
            'conversations.history',
            [
                'channel' => $channelId,
            ]
        );

        return $response['messages'];
    }

    public function sendPrivateMessage(
        string $email,
        string $message
    ) {
        $user = $this->lookupUserByEmail($email);

        $dm = $this->openDirectMessage(
            $user['id']
        );

        return $this->sendMessage(
            $dm,
            $message
        );
    }
}
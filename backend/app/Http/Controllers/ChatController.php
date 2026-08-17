<?php

namespace App\Http\Controllers;

use App\Services\Slack\SlackService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    public function __construct(
        protected SlackService $slack
    ) {
    }

    public function channels()
    {
        $channels = $this->slack
            ->usingUser(auth()->user())
            ->listChannels();

        return response()->json([
            'success' => true,
            'message' => 'Channels fetched successfully.',
            'data' => $channels,
        ]);
    }

    public function createChannel(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:80',
        ]);

        $name = Str::of($validated['name'])
            ->lower()
            ->replace(' ', '-')
            ->replaceMatches('/[^a-z0-9\-_]/', '')
            ->toString();

        $channel = $this->slack
            ->usingUser(auth()->user())
            ->createChannel($name);

        return response()->json([
            'success' => true,
            'message' => 'Channel created successfully.',
            'data' => $channel,
        ], 201);
    }

    public function inviteMembers(Request $request, string $channel)
    {
        $validated = $request->validate([
            'members' => 'required|array|min:1',
            'members.*' => 'required|string',
        ]);

        $this->slack
            ->usingUser(auth()->user())
            ->inviteMembers(
                $channel,
                $validated['members']
            );

        return response()->json([
            'success' => true,
            'message' => 'Members invited successfully.',
        ]);
    }

    public function sendChannelMessage(Request $request, string $channel)
    {
        $validated = $request->validate([
            'message' => 'required|string',
        ]);

        $message = $this->slack
            ->usingUser(auth()->user())
            ->sendMessage(
                $channel,
                $validated['message']
            );

        return response()->json([
            'success' => true,
            'message' => 'Message sent successfully.',
            'data' => $message,
        ]);
    }

    public function channelMessages(string $channel)
    {
        $messages = $this->slack
            ->usingUser(auth()->user())
            ->getChannelMessages($channel);

        return response()->json([
            'success' => true,
            'data' => $messages,
        ]);
    }

    public function sendPrivateMessage(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'message' => 'required|string',
        ]);

        $result = $this->slack
            ->usingUser(auth()->user())
            ->sendPrivateMessage(
                $validated['email'],
                $validated['message']
            );

        return response()->json([
            'success' => true,
            'message' => 'Private message sent successfully.',
            'data' => $result,
        ]);
    }
}
<?php

return [
    'api_url' => env('SLACK_API_URL', 'https://slack.com/api'),

    'oauth_url' => env('SLACK_OAUTH_URL', 'https://slack.com/oauth/v2'),

    'client_id' => env('SLACK_CLIENT_ID'),

    'client_secret' => env('SLACK_CLIENT_SECRET'),

    'redirect_uri' => env('SLACK_REDIRECT_URI'),

    'bot_token' => env('SLACK_BOT_TOKEN'),

    'bot_scopes' => [
        'channels:read',
        'channels:manage',
        'channels:history',
        'groups:read',
        'groups:write',
        'groups:history',
        'chat:write',
        'users:read',
    ],

    'user_scopes' => [
        'channels:history',
        'channels:read',
        'channels:write',
        'chat:write',
        'groups:history',
        'groups:read',
        'groups:write',
        'im:history',
        'im:read',
        'im:write',
        'users:read',
        'users:read.email',
    ],

];
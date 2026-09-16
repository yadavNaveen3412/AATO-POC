<?php

/*
| Zoom host pool — POC configuration.
|
| Server-to-Server OAuth only: the app acts on the AATO Zoom account, and no
| instructor ever signs into Zoom. See ZOOM_HOST_POOL_POC_PLAN.md §4.
*/

return [

    'account_id' => env('ZOOM_ACCOUNT_ID'),

    'client_id' => env('ZOOM_CLIENT_ID'),

    /*
    | ⚠️ Not the same value as webhook_secret_token below. Zoom's app has both,
    | on different tabs, and they look alike.
    */
    'client_secret' => env('ZOOM_CLIENT_SECRET'),

    'api_url' => env('ZOOM_API_URL', 'https://api.zoom.us/v2'),

    'oauth_url' => env('ZOOM_OAUTH_URL', 'https://zoom.us/oauth/token'),

    /*
    | How long a minted ZAK stays usable, in seconds.
    |
    | 600 rather than 120 deliberately: an instructor with no desktop client has
    | to sign into Zoom in the browser first, and a two-minute ZAK is dead by
    | the time they arrive — reproducing the exact failure the short TTL exists
    | to prevent. Still a ~12x reduction against Zoom's two-hour default.
    */
    'zak_ttl' => (int) env('ZOOM_ZAK_TTL', 600),

    /*
    | The staleness bound on observed occupancy: how long after a start with no
    | recorded end a pool account is presumed free again.
    |
    | ⚠️ Set this GENEROUSLY — well past the longest class anyone would teach.
    | Its job is catching a stuck row, not trimming an overrun. Shorten it to
    | make releases prompter and it will hand out an account that is still
    | teaching. Promptness is the poll's job (ZoomClient::liveMeetings), and the
    | poll is a measurement where this is a guess.
    */
    'max_session_hours' => (int) env('ZOOM_MAX_SESSION_HOURS', 5),

    /*
    | The webhook Secret Token, from the app's Feature tab. Zoom holds no
    | session and cannot be issued one, so the HMAC signature IS the
    | authentication for that route.
    */
    'webhook_secret_token' => env('ZOOM_WEBHOOK_SECRET_TOKEN'),

    /* Replay window for webhook signatures, in seconds. */
    'webhook_tolerance' => (int) env('ZOOM_WEBHOOK_TOLERANCE', 300),

    'timezone' => env('ZOOM_TIMEZONE', 'Asia/Kolkata'),

    /* How many minutes before start_at the learner's Join button goes live. */
    'learner_gate_minutes' => (int) env('ZOOM_LEARNER_GATE_MINUTES', 10),

    /*
    | Life of the single-use start ticket, in seconds. Short because it is only
    | carrying the instructor from one click to the next request.
    |
    | ⚠️ The ticket is minted in one request and burned in another, so the cache
    | store must survive between requests. CACHE_STORE=array forgets instantly
    | and makes every redirect 410 the ticket it was just handed.
    */
    'ticket_ttl' => (int) env('ZOOM_TICKET_TTL', 120),

];

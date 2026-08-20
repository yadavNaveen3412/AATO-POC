<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Package storage
    |--------------------------------------------------------------------------
    |
    | Unzipped packages live under <prefix> on <disk>. The 'public' disk plus
    | `php artisan storage:link` is the zero-setup option and is what the POC
    | assumes.
    |
    */

    'disk' => env('CMI5_DISK', 'public'),

    'prefix' => env('CMI5_PREFIX', 'content-packages'),

    /*
    |--------------------------------------------------------------------------
    | Content origin
    |--------------------------------------------------------------------------
    |
    | Where the unzipped package is served from.
    |
    | A published Articulate package is third-party HTML and JavaScript. Served
    | from the application's own origin it can read the app's storage and call
    | the API as the signed-in user, so in production this MUST be a separate
    | host with its own CSP.
    |
    | cmi5 makes that affordable: the AU talks to the LRS over HTTP with a
    | bearer credential, so it does not need same-origin access to anything —
    | unlike SCORM, which reaches for window.parent.API and therefore cannot be
    | isolated without a postMessage shim.
    |
    | Null means "same origin as the app" — acceptable for a local POC, not for
    | anything a learner touches.
    |
    */

    'content_base_url' => env('CMI5_CONTENT_BASE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Runtime
    |--------------------------------------------------------------------------
    |
    | fetch_token_ttl is how long the single-use launch token stays valid. cmi5
    | expects this to be short: it exists so the credential never has to travel
    | in the launch URL the way plain xAPI's does.
    |
    */

    'fetch_token_ttl' => (int) env('CMI5_FETCH_TOKEN_TTL', 300),

    'session_max_hours' => (int) env('CMI5_SESSION_MAX_HOURS', 24),

    /*
    | How often a learner's session may be stamped as still alive, in seconds.
    |
    | Every authenticated call the content makes is a sign of life, and there
    | are a lot of them — Rise writes its resume document after almost every
    | interaction. Writing the timestamp on each one would put a row in the
    | audit log for every page turn, so it is throttled: the figure is a lower
    | bound on how long the learner was in the course, accurate to within this
    | many seconds, which is all it needs to be.
    */

    'activity_throttle' => (int) env('CMI5_ACTIVITY_THROTTLE', 30),

    /*
    |--------------------------------------------------------------------------
    | Wire trace
    |--------------------------------------------------------------------------
    |
    | Record every HTTP call the published package makes, headers and bodies
    | included, whether or not it reached an endpoint we implement.
    |
    | On for the POC, because the point of the POC is to find out exactly what
    | Articulate does. It is a diagnostic and not evidence: it duplicates every
    | statement body, it keeps whatever the content chose to put in one, and it
    | grows with every launch. Turn it off in production with CMI5_TRACE=false.
    |
    */

    'trace' => (bool) env('CMI5_TRACE', true),

    'trace_body_limit' => (int) env('CMI5_TRACE_BODY_LIMIT', 65536),

    /*
    | Identifies this LMS as the account homePage in the xAPI actor. Stable —
    | changing it changes every learner's identity in the statement history.
    */

    'actor_home_page' => env('CMI5_ACTOR_HOME_PAGE', env('APP_URL', 'http://localhost')),

    /*
    | Extension and verb IRIs fixed by the cmi5 specification.
    */

    'iri' => [
        'session_id' => 'https://w3id.org/xapi/cmi5/context/extensions/sessionid',
        'mastery_score' => 'https://w3id.org/xapi/cmi5/context/extensions/masteryscore',
        'launch_mode' => 'https://w3id.org/xapi/cmi5/context/extensions/launchmode',
        'category_moveon' => 'https://w3id.org/xapi/cmi5/context/categories/moveon',
        'category_cmi5' => 'https://w3id.org/xapi/cmi5/context/categories/cmi5',
        'progress' => 'https://w3id.org/xapi/cmi5/result/extensions/progress',
    ],

    /*
    | Activity types, for the Activities resource. cmi5 names the course type;
    | the assignable unit is a lesson in ADL's vocabulary.
    */

    'activity_type' => [
        'course' => 'https://w3id.org/xapi/cmi5/activitytype/course',
        'au' => 'http://adlnet.gov/expapi/activities/lesson',
    ],

    /*
    | The activity type Articulate's runtime stamps on a quiz question. It is
    | how a per-question statement is told apart from one about the course, and
    | that distinction decides both the score and the duration: a question
    | carries its own mark and its own answer latency, and folding either into
    | the session totals corrupts them.
    */

    'interaction_activity_type' => 'http://adlnet.gov/expapi/activities/cmi.interaction',

    'verbs' => [
        'launched' => 'http://adlnet.gov/expapi/verbs/launched',
        'initialized' => 'http://adlnet.gov/expapi/verbs/initialized',
        'completed' => 'http://adlnet.gov/expapi/verbs/completed',
        'passed' => 'http://adlnet.gov/expapi/verbs/passed',
        'failed' => 'http://adlnet.gov/expapi/verbs/failed',
        'terminated' => 'http://adlnet.gov/expapi/verbs/terminated',
        'satisfied' => 'https://w3id.org/xapi/adl/verbs/satisfied',
        'abandoned' => 'https://w3id.org/xapi/adl/verbs/abandoned',
        'waived' => 'https://w3id.org/xapi/adl/verbs/waived',
        'answered' => 'http://adlnet.gov/expapi/verbs/answered',
        'experienced' => 'http://adlnet.gov/expapi/verbs/experienced',
        'attempted' => 'http://adlnet.gov/expapi/verbs/attempted',
        'progressed' => 'http://adlnet.gov/expapi/verbs/progressed',
    ],

];

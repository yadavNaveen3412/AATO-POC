<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    /*
     * The content host is listed alongside the frontend because a published
     * Articulate package calls the cmi5 endpoints from wherever it is served.
     * Once that is a separate origin — which it should be, so third-party
     * JavaScript is not running on the application's own domain — those calls
     * are cross-origin and preflighted.
     *
     * Null when CMI5_CONTENT_BASE_URL is unset (content served same-origin,
     * acceptable only for a local POC), and filtered out rather than becoming
     * a wildcard.
     */
    'allowed_origins' => array_values(array_filter([
        env('FRONTEND_URL', 'http://localhost:5174'),
        env('CMI5_CONTENT_BASE_URL'),
    ])),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];

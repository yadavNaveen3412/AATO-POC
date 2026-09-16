<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        /*
         * The cmi5 runtime endpoints are called by the published course
         * package, which has no CSRF token and no Laravel session — it carries
         * a single-purpose launch credential instead.
         *
         * This matters specifically when content is served same-origin: Sanctum
         * would then treat those calls as stateful and reject them with a 419.
         */
        $middleware->validateCsrfTokens(except: [
            'api/cmi5/*',

            /*
             * The SCORM player's calls come from a page we serve but carry a
             * launch credential rather than a session — and a sendBeacon on
             * unload cannot attach a CSRF token at all.
             */
            'api/scorm/*',

            /*
             * Zoom posts webhooks from its own infrastructure with no session
             * and no CSRF token. It authenticates with an HMAC over the raw
             * body instead — see App\Services\Zoom\ZoomSignature.
             */
            'api/zoom-poc/zoom/webhook',
        ]);
        $middleware->alias([
            'permission' => \App\Http\Middleware\PermissionMiddleware::class,
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'workflow' => \App\Http\Middleware\WorkflowMiddleware::class,
            'audit.user' => \App\Http\Middleware\SetAuditUserContext::class,
            'cmi5.token' => \App\Http\Middleware\Cmi5TokenAuth::class,
            'cmi5.trace' => \App\Http\Middleware\Cmi5Trace::class,
            'scorm.token' => \App\Http\Middleware\ScormTokenAuth::class,

            // Role, not capability — see the middlewares' own docblocks.
            'learner' => \App\Http\Middleware\EnsureLearner::class,
            'staff' => \App\Http\Middleware\EnsureStaff::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Unauthenticated.',
                ], 401);
            }
        });
    })->create();

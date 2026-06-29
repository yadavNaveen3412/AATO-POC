<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Services\WorkflowAuthorizationService;

class WorkflowMiddleware
{
    public function handle(
        Request $request,
        Closure $next,
        string $workflow,
        string $stage
    ): Response {

        $user = $request->user();

        $canAct = app(WorkflowAuthorizationService::class)
            ->canActOnStage(
                $user,
                $workflow,
                $stage
            );

        if (!$canAct) {

            return response()->json([
                'message' => 'You are not authorized to act on this workflow stage',
            ], 403);
        }

        return $next($request);
    }
}
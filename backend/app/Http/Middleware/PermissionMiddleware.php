<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Services\PermissionResolverService;

class PermissionMiddleware
{
    public function handle(
        Request $request,
        Closure $next,
        string $component,
        string $capability
    ): Response {

        $user = $request->user();

        $hasPermission = app(PermissionResolverService::class)
            ->hasPermission($user, $component, $capability);

        // dd([
        //     'user' => $user->email,
        //     'roles' => $user->roles->pluck('key'),
        //     'resolved_permissions' => app(PermissionResolverService::class)->resolve($user),
        //     'has_permission' => $hasPermission,
        // ]);

        if (!$hasPermission) {
            return response()->json([
                'message' => "You don't have the permission to perform this action",
            ], 403);
        }

        return $next($request);
    }
}
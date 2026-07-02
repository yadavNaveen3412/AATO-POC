<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class SetAuditUserContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {

            $user = Auth::user();

            DB::statement("SET @audit_user_id = ?", [$user->id]);
            DB::statement("SET @audit_user = ?", [$user->name]);
        } else {
            DB::statement("SET @audit_user_id = NULL");
            DB::statement("SET @audit_user = NULL");
        }

        return $next($request);
    }
}
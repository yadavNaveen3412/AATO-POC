<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid credentials',
            ], 401);
        }

        $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user()->load([
            'roles',
            'permissionOverrides',
        ]);

        $permissions = app(\App\Services\PermissionResolverService::class)
            ->resolve($user);

        $flatPermissions = [];

        foreach ($permissions as $component => $capabilities) {
            foreach ($capabilities as $capability => $scope) {
                $flatPermissions[] = "{$component}.{$capability}";
            }
        }

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,

            'is_admin' => $user->roles->contains('key', 'admin'),

            'roles' => $user->roles->map(fn($role) => [
                'id' => $role->id,
                'key' => $role->key,
                'display_name' => $role->display_name,
            ]),

            'permissions' => $flatPermissions,

            'workflow_stage_ids' => [],
        ]);
    }

    public function logout(Request $request)
    {
        $token = $request->user()?->currentAccessToken();

        if ($token) {
            $token->delete();
        }

        return response()->json([
            'message' => 'Logged out successfully',
        ]);

    }
}
<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Role;
use App\Services\RoleCombinationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;


class UserController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Create New User
    |--------------------------------------------------------------------------
    */
    public function store(
        Request $request,
        RoleCombinationService $roleCombinationService
    ) {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'min:6'],
            'role_ids' => ['required', 'array'],
            'role_ids.*' => ['uuid', 'exists:roles,id'],
        ]);

        // Validate Role Compatibility
        $isCompatible = $roleCombinationService->validateRoleCompatibility($validated['role_ids']);

        if (!$isCompatible) {
            return response()->json([
                'message' => 'Selected roles are not combinable'
            ], 422);
        }
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        // $roleIds = Role::whereIn('key', $validated['roles'])
        //     ->pluck('id')->toArray();


        $user->roles()->attach($validated['role_ids']);

        return response()->json([
            'message' => 'User created successfully',
            'user' => $user->load('roles'),
        ], 201);
    }


    /*
    |--------------------------------------------------------------------------
    | Update User
    |--------------------------------------------------------------------------
    */
    public function update(
        Request $request,
        User $user,
        RoleCombinationService $roleCombinationService
    ) {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'email' => ['sometimes', 'email', 'unique:users,email'],
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => ['uuid', 'exists:roles,id'],
        ]);


        if ($request->has('role_ids')) {
            $isCompatible = $roleCombinationService->validateRoleCompatibility($validated['role_ids']);

            if (!$isCompatible) {
                return response()->json([
                    'message' => 'Selected roles are not combinable'
                ], 422);
            }
            $user->update($validated);
            $user->roles()->sync($validated['role_ids']);
        } else {
            $user->update($validated);
        }


        return response()->json([
            'message' => 'User updated successfully',
            'user' => $user->load('roles'),
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | Delete User
    |--------------------------------------------------------------------------
    */
    public function destroy(User $user)
    {
        $user->delete();

        return response()->json([
            'message' => 'User deleted Successfully'
        ], 200);
    }


    /*
    |--------------------------------------------------------------------------
    | Assign Role to User
    |--------------------------------------------------------------------------
    */

    public function assignRole(
        Request $request,
        User $user,
        RoleCombinationService $roleCombinationService
    ) {
        $validated = $request->validate([
            'role' => ['required', 'exists:roles,key'],
        ]);

        $role = Role::where('key', $validated['role'])
            ->first();

        //Prevent duplicate role assignment

        if ($user->roles()->where('role_id', $role->id)->exists()) {

            return response()->json([
                'message' => 'User already has this role',
            ], 422);
        }

        //Validate role compatibility
        $existingRoleIds = $user->roles->pluck('id')->toArray();
        $allRoleIds = [...$existingRoleIds, $role->id];

        $isCompatible = $roleCombinationService->validateRoleCompatibility($allRoleIds);

        if (!$isCompatible) {
            return response()->json([
                'message' => 'Role is not compatible with existing user roles',
            ], 422);
        }


        $user->roles()->attach($role->id);

        return response()->json([
            'message' => 'Role assigned successfully',
            'roles' => $user->fresh()->roles,
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | Remove Role from User
    |--------------------------------------------------------------------------
    */
    public function removeRole(
        User $user,
        Role $role
    ) {
        //Prevent removing admin role
        if ($role->key === 'admin') {

            return response()->json([
                'message' => 'Admin role cannot be removed',
            ], 422);
        }

        $user->roles()->detach($role->id);

        return response()->json([
            'message' => 'Role removed successfully',
            'roles' => $user->fresh()->roles,
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | Permission Overrides
    |--------------------------------------------------------------------------
    */
    public function permissionOverrides(
        User $user,
        Request $request
    ) {
        $validated = $request->validate([
            'grant' => ['nullable', 'array'],
            'grant.*' => ['uuid', 'exists:permissions,id'],

            'revoke' => ['nullable', 'array'],
            'revoke.*' => ['uuid', 'exists:permissions,id'],
        ]);

        $grantIds = $validated['grant'] ?? [];
        $revokeIds = $validated['revoke'] ?? [];


        // __________ Checking Duplicate overrides ____________________________________________________
        $duplicates = array_intersect($grantIds, $revokeIds);

        if (!empty($duplicates)) {
            return response()->json([
                'message' => 'A permission cannot be both granted and revoked at the same time.',
            ], 422);
        }


        // __________ Building Sync Payload ___________________________________________________________
        $syncPayload = [];

        foreach ($grantIds as $permissionId) {
            $syncPayload[$permissionId] = [
                'effect' => 'grant',
                'scope' => 'all',
            ];
        }

        foreach ($revokeIds as $permissionId) {
            $syncPayload[$permissionId] = [
                'effect' => 'revoke',
                'scope' => null,
            ];
        }

        $user->permissionOverrides()->sync($syncPayload);

        return response()->json([
            'message' => 'Permission overrides applied successfully',
            'overrides' => $user->fresh()->permissionOverrides
        ]);
    }
}
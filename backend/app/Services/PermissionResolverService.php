<?php

namespace App\Services;

use App\Models\User;

class PermissionResolverService
{
    /**
     * Resolve final effective permissions for user
     */
    public function resolve(User $user): array
    {
        $resolvedPermissions = [];

        /*
        |--------------------------------------------------------------------------
        | STEP 1
        | Collect permissions from all roles
        |--------------------------------------------------------------------------
        */

        foreach ($user->roles as $role) {

            foreach ($role->permissions as $permission) {

                $component = $permission->component;
                $capability = $permission->capability;

                $scope = $permission->pivot->scope;

                /*
                |--------------------------------------------------------------------------
                | Store permission
                |--------------------------------------------------------------------------
                */

                $resolvedPermissions[$component][$capability] = $scope;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | STEP 2
        | Apply user overrides
        |--------------------------------------------------------------------------
        */

        foreach ($user->permissionOverrides as $permission) {

            $component = $permission->component;
            $capability = $permission->capability;

            $effect = $permission->pivot->effect;

            /*
            |--------------------------------------------------------------------------
            | Revoke permission
            |--------------------------------------------------------------------------
            */

            if ($effect === 'revoke') {

                unset(
                    $resolvedPermissions[$component][$capability]
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Grant permission
            |--------------------------------------------------------------------------
            */

            if ($effect === 'grant') {

                $resolvedPermissions[$component][$capability]
                    = $permission->pivot->scope ?? 'all';
            }
        }

        return $resolvedPermissions;
    }

    /**
     * Check if user has permission
     */
    public function hasPermission(
        ?User $user,
        string $component,
        string $capability
    ): bool {

        if (!$user) {
            return false;
        }

        $permissions = $this->resolve($user);

        // dd($permissions[$component]);

        return isset(
            $permissions[$component][$capability]
        );
    }
}
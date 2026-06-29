<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

use App\Models\Role;
use App\Services\RoleCombinationService;

class RoleController extends Controller
{

    public function index(
        RoleCombinationService $roleCombinationService
    ) {
        $roles = Role::with([
            'permissions',
            'workflowStages',
        ])->get();

        $roles->each(function ($role) use ($roleCombinationService) {
            $roleCombinationService
                ->appendCombinableRoles($role);
        });

        return response()->json($roles);
    }


    public function store(
        Request $request,
        RoleCombinationService $roleCombinationService
    ) {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:roles,display_name'],

            "permission_ids" => ["required", 'array'],
            "permission_ids.*" => ["uuid", "exists:permissions,id"],

            "combinable_role_ids" => ["sometimes", "array"],
            "combinable_role_ids.*" => ["uuid", "exists:roles,id"],

            "workflow_stage_ids" => ["sometimes", "array"],
            "workflow_stage_ids.*" => ["uuid", "exists:workflow_stages,id"],
        ]);

        $role = DB::transaction(function () use ($request, $validated, $roleCombinationService) {

            $role = Role::create([
                'display_name' => $validated['name'],
                'key' => Str::slug($validated['name'], '_'),
            ]);

            /*
            |--------------------------------------------------------------------------
            | Permissions
            |--------------------------------------------------------------------------
            */

            $role->permissions()->sync(
                $validated['permission_ids']
            );


            /*
            |--------------------------------------------------------------------------
            | Workflow stages
            |--------------------------------------------------------------------------
            */

            if ($request->has('workflow_stage_ids')) {
                $role->workflowStages()->sync(
                    $validated['workflow_stage_ids']
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Role combinations
            |--------------------------------------------------------------------------
            */

            if ($request->has('combinable_role_ids')) {
                $roleKeys = Role::whereIn(
                    'id',
                    $validated['combinable_role_ids']
                )
                    ->pluck('key')
                    ->toArray();

                $roleCombinationService->syncCombinations(
                    $role,
                    $roleKeys
                );
            }

            $role->load([
                'permissions',
                'workflowStages',
            ]);

            return $roleCombinationService
                ->appendCombinableRoles($role);
        });

        return response()->json($role, 201);

    }


    public function update(
        Request $request,
        Role $role,
        RoleCombinationService $roleCombinationService
    ) {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'display_name')
                    ->ignore($role->id),
            ],

            'permission_ids' => ['required', 'array'],
            'permission_ids.*' => ['uuid', 'exists:permissions,id'],

            'workflow_stage_ids' => ['sometimes', 'array'],
            'workflow_stage_ids.*' => ['uuid', 'exists:workflow_stages,id'],

            'combinable_role_ids' => ['sometimes', 'array'],
            'combinable_role_ids.*' => [
                'uuid',
                'exists:roles,id',
                Rule::notIn([$role->id]),
            ],
        ]);

        $role = DB::transaction(function () use ($request, $role, $validated, $roleCombinationService) {

            /*
            |--------------------------------------------------------------------------
            | Role fields
            |--------------------------------------------------------------------------
            */

            $role->update([
                'display_name' => $validated['name'],
                'key' => Str::slug($validated['name'], '_'),
            ]);

            /*
            |--------------------------------------------------------------------------
            | Permissions
            |--------------------------------------------------------------------------
            */

            $role->permissions()->sync(
                $validated['permission_ids']
            );

            /*
            |--------------------------------------------------------------------------
            | Workflow Stages
            |--------------------------------------------------------------------------
            */
            if ($request->has('workflow_stage_ids')) {
                $role->workflowStages()->sync(
                    $validated['workflow_stage_ids']
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Combinable Roles
            |--------------------------------------------------------------------------
            */
            if ($request->has('combinable_role_ids')) {
                $roleKeys = Role::whereIn(
                    'id',
                    $validated['combinable_role_ids']
                )
                    ->pluck('key')
                    ->toArray();

                $roleCombinationService->syncCombinations(
                    $role,
                    $roleKeys
                );
            }

            $role->load([
                'permissions',
                'workflowStages',
            ]);

            return $roleCombinationService
                ->appendCombinableRoles($role);
        });

        return response()->json([
            'message' => 'Role updated successfully',
            'data' => $role,
        ]);
    }


    public function destroy(Role $role)
    {
        if ($role->users()->exists()) {
            return response()->json([
                'message' => 'Cannot delete role because it is assigned to users.',
            ], 422);
        }

        DB::transaction(function () use ($role) {

            /*
            |--------------------------------------------------------------------------
            | Cleanup pivots
            |--------------------------------------------------------------------------
            */

            $role->permissions()->detach();

            $role->workflowStages()->detach();

            /*
            |--------------------------------------------------------------------------
            | Cleanup role combinations
            |--------------------------------------------------------------------------
            */

            DB::table('role_combinations')
                ->where('role_a_id', $role->id)
                ->orWhere('role_b_id', $role->id)
                ->delete();

            /*
            |--------------------------------------------------------------------------
            | Delete role
            |--------------------------------------------------------------------------
            */

            $role->delete();
        });

        return response()->json([
            'message' => 'Role deleted successfully',
        ]);
    }


    public function updateCombinations(
        Request $request,
        Role $role,
        RoleCombinationService $service
    ) {

        $validated = $request->validate([
            'combinable_roles' => ['required', 'array'],
            'combinable_roles.*' => ['exists:roles,key'],
        ]);

        $service->syncCombinations(
            $role,
            $validated['combinable_roles']
        );

        return response()->json([
            'message' => 'Role combinations updated successfully',
        ]);
    }


    public function updateWorkflowStages(
        Request $request,
        Role $role,
        RoleCombinationService $roleCombinationService
    ) {
        $validated = $request->validate([
            'stages' => ['required', 'array'],
            'stages.*.workflow' => ['required', 'string'],
            'stages.*.stage' => ['required', 'string'],
        ]);

        $roleCombinationService->syncWorkflowStages($role, $validated['stages']);

        return response()->json([
            'message' => 'Workflow stages updated successfully',
        ]);
    }

}
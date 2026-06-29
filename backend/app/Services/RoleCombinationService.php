<?php

namespace App\Services;

use App\Models\Role;
use App\Models\Workflow;
use App\Models\WorkflowStage;
use Illuminate\Support\Facades\DB;

class RoleCombinationService
{
    /**
     * Sync combinable roles for a role
     */
    public function syncCombinations(
        Role $role,
        array $combinableRoleKeys
    ): void {

        /*
        |--------------------------------------------------------------------------
        | Fetch combinable roles
        |--------------------------------------------------------------------------
        */

        $roles = Role::whereIn(
            'key',
            $combinableRoleKeys
        )->get();

        DB::transaction(function () use ($role, $roles) {

            /*
            |--------------------------------------------------------------------------
            | Remove existing combinations for role
            |--------------------------------------------------------------------------
            */

            DB::table('role_combinations')
                ->where('role_a_id', $role->id)
                ->orWhere('role_b_id', $role->id)
                ->delete();

            /*
            |--------------------------------------------------------------------------
            | Insert normalized pairs
            |--------------------------------------------------------------------------
            */

            foreach ($roles as $combinableRole) {

                /*
                |--------------------------------------------------------------------------
                | Prevent self-combination
                |--------------------------------------------------------------------------
                */

                if ($role->id === $combinableRole->id) {
                    continue;
                }

                [$roleAId, $roleBId]
                    = Role::normalizeCombinationPair(
                        $role->id,
                        $combinableRole->id
                    );

                DB::table('role_combinations')
                    ->insertOrIgnore([
                        'role_a_id' => $roleAId,
                        'role_b_id' => $roleBId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
            }
        });
    }


    /**
     * Validate if roles can coexist together
     */
    public function validateRoleCompatibility(
        array $roleIds
    ): bool {

        /*
        |--------------------------------------------------------------------------
        | Single role is always valid
        |--------------------------------------------------------------------------
        */

        if (count($roleIds) <= 1) {
            return true;
        }

        /*
        |--------------------------------------------------------------------------
        | Check every pair
        |--------------------------------------------------------------------------
        */

        foreach ($roleIds as $index => $roleIdA) {

            foreach (array_slice($roleIds, $index + 1) as $roleIdB) {

                [$a, $b]
                    = Role::normalizeCombinationPair(
                        $roleIdA,
                        $roleIdB
                    );

                $exists = DB::table('role_combinations')
                    ->where('role_a_id', $a)
                    ->where('role_b_id', $b)
                    ->exists();

                /*
                |--------------------------------------------------------------------------
                | Missing combination pair
                |--------------------------------------------------------------------------
                */

                if (!$exists) {
                    return false;
                }
            }
        }

        return true;
    }


    /**
     * Sync workflow stages
     */
    public function syncWorkflowStages(
        Role $role,
        array $stages
    ): void {
        $stageIds = [];

        foreach ($stages as $stageData) {
            $workflow = Workflow::where(
                'key',
                $stageData['workflow']
            )->first();

            if (!$workflow) {
                continue;
            }

            $stage = WorkflowStage::where([
                'workflow_id' => $workflow->id,
                'key' => $stageData['stage']
            ])->first();

            if (!$stage) {
                continue;
            }

            $stageIds[$stage->id] = [
                'can_act' => true,
            ];
        }

        $role->workflowStages()->sync($stageIds);
    }


    public function appendCombinableRoles(Role $role)
    {
        $roleIds = DB::table('role_combinations')
            ->where('role_a_id', $role->id)
            ->pluck('role_b_id')
            ->merge(
                DB::table('role_combinations')
                    ->where('role_b_id', $role->id)
                    ->pluck('role_a_id')
            )
            ->unique()
            ->values();

        $role->setAttribute(
            'combinable_roles',
            Role::whereIn('id', $roleIds)->get()
        );

        return $role;
    }
}
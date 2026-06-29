<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowStage;

class WorkflowAuthorizationService
{
    /**
     * Determine if user can act on workflow stage
     */
    public function canActOnStage(
        User $user,
        string $workflowKey,
        string $stageKey
    ): bool {

        /*
        |--------------------------------------------------------------------------
        | Get workflow
        |--------------------------------------------------------------------------
        */

        $workflow = Workflow::where(
            'key',
            $workflowKey
        )->first();

        if (!$workflow) {
            return false;
        }

        /*
        |--------------------------------------------------------------------------
        | Get workflow stage
        |--------------------------------------------------------------------------
        */

        $stage = WorkflowStage::where([
            'workflow_id' => $workflow->id,
            'key' => $stageKey,
        ])->first();

        if (!$stage) {
            return false;
        }

        /*
        |--------------------------------------------------------------------------
        | Get user roles
        |--------------------------------------------------------------------------
        */

        $userRoleIds = $user->roles
            ->pluck('id');

        /*
        |--------------------------------------------------------------------------
        | Check if any role can act on stage
        |--------------------------------------------------------------------------
        */

        return $stage->roles()
            ->whereIn('roles.id', $userRoleIds)
            ->wherePivot('can_act', true)
            ->exists();
    }
}
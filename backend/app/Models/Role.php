<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;


class Role extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = "string";

    protected $fillable = [
        'key',
        'display_name'
    ];

    /**
     * Permissions assigned to this role
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(
            Permission::class,
            'role_permissions'
        )
            ->withPivot('scope')
            ->withTimestamps();
    }

    /**
     * Users having this role
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'user_roles'
        )
            ->withTimestamps();
    }


    /**
     * Combinable Roles
     */
    public function combinableRoles()
    {
        return $this->belongsToMany(
            Role::class,
            'role_combinations',
            'role_a_id',
            'role_b_id'
        );
    }

    public static function normalizeCombinationPair(string $roleAId, string $roleBId): array
    {
        return collect([$roleAId, $roleBId])->sort()->values()->all();
    }

    public function workflowStages()
    {
        return $this->belongsToMany(
            WorkflowStage::class,
            'role_workflow_stages'
        )->withPivot([
                    'can_act',
                ]);
    }
}
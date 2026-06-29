<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class WorkflowStage extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = "string";


    protected $fillable = [
        'workflow_id',
        'key',
        'display_name',
        'sequence',
    ];

    public function workflow()
    {
        return $this->belongsTo(Workflow::class);
    }

    public function roles()
    {
        return $this->belongsToMany(
            Role::class,
            'role_workflow_stages'
        )->withPivot([
                    'can_act',
                ]);
    }
}
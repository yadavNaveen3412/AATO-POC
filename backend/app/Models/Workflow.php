<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Workflow extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = "string";


    protected $fillable = [
        'key',
        'display_name',
    ];

    public function stages()
    {
        return $this->hasMany(WorkflowStage::class);
    }
}
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Permission extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = "string";


    protected $fillable = [
        'component',
        'capability'
    ];

    /**
     * Roles having this permission
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            'role_permissions'
        )
            ->withPivot('scope')
            ->withTimestamps();
    }
}
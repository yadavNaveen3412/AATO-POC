<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserSlackAccount extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'user_id',
        'team_id',
        'team_name',
        'slack_user_id',
        'access_token',
        'refresh_token',
        'expires_at',
        'connected',
        'connected_at',
        'last_used_at',
    ];

    protected $casts = [
        'connected' => 'boolean',
        'connected_at' => 'datetime',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
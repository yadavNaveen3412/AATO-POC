<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One licensed Zoom identity in the pool.
 *
 * Deliberately has no occupancy column. Whether this account is free is a
 * question asked of poc_zoom_meetings — see HostPoolAllocator — because a
 * boolean flag here is a distributed lock, and it leaks every time a webhook
 * goes missing, an instructor closes the tab, or a request dies between
 * "mark busy" and "create meeting". Each leak permanently removes a licence.
 */
class ZoomHostAccount extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'label',
        'zoom_user_id',
        'max_concurrent',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'max_concurrent' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** Every class ever booked onto this licence. */
    public function meetings()
    {
        return $this->hasMany(PocZoomMeeting::class, 'host_account_id');
    }
}

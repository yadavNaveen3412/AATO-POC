<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One HTTP call from the published package, recorded as it arrived.
 *
 * Written by middleware rather than by a controller, so a call that reached no
 * controller at all is still recorded. That is the case it exists for.
 */
class ContentPackageTraffic extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $table = 'content_package_traffic';

    protected $fillable = [
        'content_package_session_id',
        'method',
        'path',
        'query',
        'request_headers',
        'request_body',
        'request_bytes',
        'response_status',
        'response_body',
        'response_bytes',
        'duration_ms',
        'handled',
        'received_at',
    ];

    protected $casts = [
        'query' => 'array',
        'request_headers' => 'array',
        'handled' => 'boolean',
        'received_at' => 'datetime',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    public function session()
    {
        return $this->belongsTo(ContentPackageSession::class, 'content_package_session_id');
    }
}

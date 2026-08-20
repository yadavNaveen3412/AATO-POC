<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A received xAPI statement, stored verbatim.
 *
 * No HasUuids: the id is the statement's OWN uuid, assigned by the sending AU
 * (or by us when it omits one), never generated on save. Two arrivals of the
 * same statement are the same row — that is what makes the endpoint safely
 * retryable.
 *
 * Append-only. Nothing in the application updates or deletes a row here.
 */
class ContentPackageStatement extends Model
{
    public $incrementing = false;

    protected $keyType = "string";

    // The table carries received_at instead of created_at/updated_at: a
    // statement is received once and never touched again.
    public $timestamps = false;

    /*
    | Microseconds, deliberately.
    |
    | received_at is the order the journal is replayed in, and a whole AU
    | session arrives inside a second or two. At second resolution the sort is
    | a tie broken by a random uuid, so rebuilding an attempt could reach a
    | different answer each time it ran — which would make a reprojection
    | useless as a repair and worthless as evidence.
    */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'id',
        'content_package_session_id',
        'verb_id',
        'raw',
        'received_at',
    ];

    protected $casts = [
        'raw' => 'array',
        'received_at' => 'datetime',
    ];

    public function session()
    {
        return $this->belongsTo(ContentPackageSession::class, 'content_package_session_id');
    }
}

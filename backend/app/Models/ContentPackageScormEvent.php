<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One call the SCORM content made, kept verbatim.
 *
 * The SCORM equivalent of the statement journal: append-only, never edited,
 * and the thing every derived figure on the attempt can be rebuilt from. A
 * SCORM course reports by writing values into a flat data model, so this is a
 * log of those writes in the order they happened — which matters, because the
 * order is often the only thing that says whether a score was set before or
 * after the status it is supposed to justify.
 */
class ContentPackageScormEvent extends Model
{
    use HasUuids;

    protected $table = 'content_package_scorm_events';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'content_package_session_id',
        'action',
        'element',
        'value',
        'result',
        'error_code',
        'at',
    ];

    protected $casts = ['at' => 'datetime'];

    public function session()
    {
        return $this->belongsTo(ContentPackageSession::class, 'content_package_session_id');
    }
}

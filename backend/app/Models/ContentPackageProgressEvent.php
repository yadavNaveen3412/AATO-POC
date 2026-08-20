<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One moment a learner reached something, reconstructed from the resume feed.
 *
 * Append-only. Articulate overwrites a single resume document, so this is the
 * only record that a block was reached at a particular time rather than merely
 * reached at some point before the end — and every duration on the engagement
 * screen is measured between two rows of this table.
 */
class ContentPackageProgressEvent extends Model
{
    use HasUuids;

    protected $table = 'content_package_progress_events';

    public $incrementing = false;

    protected $keyType = 'string';

    // The table carries `at` rather than created_at/updated_at: the moment is
    // the record, and nothing here is ever modified.
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'content_package_session_id',
        'lesson_index',
        'block_index',
        'event',
        'detail',
        'at',
    ];

    protected $casts = [
        'lesson_index' => 'integer',
        'block_index' => 'integer',
        'detail' => 'array',
        'at' => 'datetime',
    ];

    public function session()
    {
        return $this->belongsTo(ContentPackageSession::class, 'content_package_session_id');
    }
}

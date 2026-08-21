<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The SCORM data model as it currently stands for one attempt.
 *
 * Derived from the event journal and rebuildable from it. It exists because the
 * content reads its own values back — a course resuming asks for
 * cmi.suspend_data and cmi.core.lesson_location, and replaying the whole
 * journal on every GetValue would be absurd.
 */
class ContentPackageScormValue extends Model
{
    use HasUuids;

    protected $table = 'content_package_scorm_values';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'content_package_session_id',
        'element',
        'value',
    ];

    public function session()
    {
        return $this->belongsTo(ContentPackageSession::class, 'content_package_session_id');
    }
}

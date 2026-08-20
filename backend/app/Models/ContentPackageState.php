<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An xAPI State API document.
 *
 * Two kinds of thing live here. LMS.LaunchData is written by us before launch
 * and read by the AU at startup — it carries the session id, moveOn criterion
 * and mastery score. Everything else is the AU's own resume state.
 *
 * That second use is why cmi5 has no equivalent of SCORM's suspend_data
 * ceiling: resume state is a document of arbitrary length, not a 4,096- or
 * 64,000-character data-model field that silently truncates.
 */
class ContentPackageState extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = "string";

    protected $fillable = [
        'content_package_id',
        'user_id',
        'registration',
        'state_id',
        'document',
        'content_type',
    ];

    public function package()
    {
        return $this->belongsTo(ContentPackage::class, 'content_package_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An xAPI Agent Profile document — in practice, the learner's playback
 * preferences, which cmi5 scopes to the person rather than to a course.
 */
class ContentPackageAgentProfile extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['user_id', 'profile_id', 'document', 'content_type'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

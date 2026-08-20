<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Course extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = "string";

    protected $fillable = [
        'title',
        'description',
    ];

    /** Every cmi5 package version ever uploaded for this course. */
    public function packages()
    {
        return $this->hasMany(ContentPackage::class);
    }

    /** The one version learners currently get, if any has been approved. */
    public function activePackage()
    {
        return $this->hasOne(ContentPackage::class)->where('status', 'active');
    }
}
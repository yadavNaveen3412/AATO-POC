<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditControl extends Model
{
    protected $fillable = [
        'table_name',
        'is_audited'
    ];
}

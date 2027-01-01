<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentAnalysis extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['result' => 'encrypted:array', 'reviewed_at' => 'datetime'];
}

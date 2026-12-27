<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Barangay extends Model
{
    protected $fillable = [
        'name',
        'municipality',
        'province',
        'is_active',
        'address',
        'contact_number',
        'email',
        'office_hours',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'setup_completed_at' => 'datetime',
    ];
}
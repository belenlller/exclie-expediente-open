<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Specialty extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'has_visual_module',
        'is_enabled_default',
        'sort_order',
    ];

    protected $casts = [
        'has_visual_module' => 'boolean',
        'is_enabled_default' => 'boolean',
    ];
}

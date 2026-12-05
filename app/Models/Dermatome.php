<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dermatome extends Model
{
    protected $fillable = [
        'code',
        'region',
        'spinal',
        'description',
        'description_anterior',
        'description_posterior',
        'covers',
        'fill_color',
        'sort_order',
    ];

    protected $casts = [
        'spinal' => 'boolean',
        'covers' => 'array',
        'sort_order' => 'integer',
    ];

    public function marks(): HasMany
    {
        return $this->hasMany(DermatomeAssessmentMark::class);
    }
}

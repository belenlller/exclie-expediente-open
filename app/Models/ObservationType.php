<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ObservationType extends Model
{
    protected $fillable = [
        'code',
        'name',
        'unit',
        'value_type',
        'specialty_code',
        'chart_hint',
        'normal_ranges',
    ];

    protected $casts = [
        'normal_ranges' => 'array',
    ];

    public function observations(): HasMany
    {
        return $this->hasMany(ClinicalObservation::class);
    }
}

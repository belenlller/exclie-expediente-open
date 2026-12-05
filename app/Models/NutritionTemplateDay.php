<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NutritionTemplateDay extends Model
{
    protected $fillable = [
        'template_id',
        'day_number',
        'day_label',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(NutritionTemplate::class, 'template_id');
    }

    public function meals(): HasMany
    {
        return $this->hasMany(NutritionTemplateMeal::class, 'template_day_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NutritionTemplateMeal extends Model
{
    protected $fillable = [
        'template_day_id',
        'meal_code',
        'scheduled_time',
        'totals_cache',
    ];

    protected $casts = [
        'totals_cache' => 'array',
    ];

    public function day(): BelongsTo
    {
        return $this->belongsTo(NutritionTemplateDay::class, 'template_day_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(NutritionTemplateMealItem::class, 'template_meal_id');
    }
}

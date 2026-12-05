<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NutritionPlanMeal extends Model
{
    protected $fillable = [
        'plan_day_id',
        'meal_code',
        'scheduled_time',
        'totals_cache',
    ];

    protected $casts = [
        'totals_cache' => 'array',
    ];

    public function day(): BelongsTo
    {
        return $this->belongsTo(NutritionPlanDay::class, 'plan_day_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(NutritionPlanItem::class, 'plan_meal_id');
    }
}

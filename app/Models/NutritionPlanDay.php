<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NutritionPlanDay extends Model
{
    protected $fillable = [
        'plan_id',
        'day_date',
        'day_of_week',
        'totals_cache',
    ];

    protected $casts = [
        'day_date' => 'date',
        'totals_cache' => 'array',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(NutritionPlan::class, 'plan_id');
    }

    public function meals(): HasMany
    {
        return $this->hasMany(NutritionPlanMeal::class, 'plan_day_id');
    }
}

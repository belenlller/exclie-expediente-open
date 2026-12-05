<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NutritionPlanItem extends Model
{
    protected $fillable = [
        'plan_meal_id',
        'item_type',
        'recipe_id',
        'food_id',
        'quantity',
        'unit',
        'notes',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
    ];

    public function meal(): BelongsTo
    {
        return $this->belongsTo(NutritionPlanMeal::class, 'plan_meal_id');
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(NutritionRecipe::class, 'recipe_id');
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(NutritionFood::class, 'food_id');
    }
}

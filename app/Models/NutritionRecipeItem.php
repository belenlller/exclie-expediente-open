<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NutritionRecipeItem extends Model
{
    protected $fillable = [
        'recipe_id',
        'food_id',
        'portion_id',
        'quantity',
        'unit',
        'grams',
        'notes',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'grams' => 'decimal:2',
    ];

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(NutritionRecipe::class, 'recipe_id');
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(NutritionFood::class, 'food_id');
    }

    public function portion(): BelongsTo
    {
        return $this->belongsTo(NutritionFoodPortion::class, 'portion_id');
    }
}

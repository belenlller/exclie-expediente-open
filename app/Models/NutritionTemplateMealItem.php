<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NutritionTemplateMealItem extends Model
{
    protected $fillable = [
        'template_meal_id',
        'item_type',
        'food_id',
        'recipe_id',
        'quantity',
        'unit',
    ];

    public function meal(): BelongsTo
    {
        return $this->belongsTo(NutritionTemplateMeal::class, 'template_meal_id');
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(NutritionFood::class);
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(NutritionRecipe::class);
    }
}

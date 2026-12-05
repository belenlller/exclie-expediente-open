<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NutritionFoodPortion extends Model
{
    protected $table = 'nutrition_food_portions';

    protected $fillable = [
        'food_id',
        'label',
        'qty',
        'unit',
        'grams_equivalent',
        'is_default',
        'sort_order',
    ];

    protected $casts = [
        'qty' => 'decimal:3',
        'grams_equivalent' => 'decimal:2',
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function food(): BelongsTo
    {
        return $this->belongsTo(NutritionFood::class, 'food_id');
    }
}

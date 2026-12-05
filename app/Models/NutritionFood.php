<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NutritionFood extends Model
{
    protected $table = 'nutrition_foods';

    protected $fillable = [
        'organization_id',
        'name',
        'brand',
        // Convention: if you store nutrition per 100g, set serving_size=100 and serving_unit=g.
        'serving_size',
        'serving_unit',
        'kcal',
        'protein_g',
        'carbs_g',
        'fat_g',
        'fiber_g',
        'sodium_mg',
        'family',
        'synonyms',
        'tags',
        'is_active',
        'created_by_user_id',
    ];

    protected $casts = [
        'serving_size' => 'decimal:2',
        'kcal' => 'decimal:2',
        'protein_g' => 'decimal:2',
        'carbs_g' => 'decimal:2',
        'fat_g' => 'decimal:2',
        'fiber_g' => 'decimal:2',
        'sodium_mg' => 'decimal:2',
        'tags' => 'array',
        'synonyms' => 'array',
        'is_active' => 'boolean',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function portions(): HasMany
    {
        return $this->hasMany(NutritionFoodPortion::class, 'food_id');
    }

    public function recipeItems(): HasMany
    {
        return $this->hasMany(NutritionRecipeItem::class, 'food_id');
    }
}

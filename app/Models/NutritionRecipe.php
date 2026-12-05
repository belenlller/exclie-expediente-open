<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NutritionRecipe extends Model
{
    protected $fillable = [
        'organization_id',
        'name',
        'meal_type',
        'instructions',
        'image_url',
        'portions',
        'tags',
        'calculated_totals',
        'is_active',
        'created_by_user_id',
    ];

    protected $casts = [
        'portions' => 'decimal:2',
        'calculated_totals' => 'array',
        'tags' => 'array',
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

    public function items(): HasMany
    {
        return $this->hasMany(NutritionRecipeItem::class, 'recipe_id');
    }
}

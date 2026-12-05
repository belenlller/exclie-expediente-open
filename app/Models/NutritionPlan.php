<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class NutritionPlan extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'patient_id',
        'created_by_user_id',
        'title',
        'target_kcal_daily',
        'target_macros',
        'starts_on',
        'ends_on',
        'notes',
        'shopping_list_cache',
        'pdf_path',
    ];

    protected $casts = [
        'target_kcal_daily' => 'decimal:2',
        'target_macros' => 'array',
        'shopping_list_cache' => 'array',
        'starts_on' => 'date',
        'ends_on' => 'date',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function days(): HasMany
    {
        return $this->hasMany(NutritionPlanDay::class, 'plan_id');
    }
}

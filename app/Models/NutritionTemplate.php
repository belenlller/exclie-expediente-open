<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class NutritionTemplate extends Model
{
    use SoftDeletes;


    protected $fillable = [
        'organization_id',
        'created_by_user_id',
        'name',
        'description',
        'is_public',
        'duration_days',
        'target_kcal_daily',
        'target_macros',
        'tags',
        'usage_count',
        'last_used_at',
    ];

    protected $casts = [
        'is_public' => 'boolean',
        'target_macros' => 'array',
        'tags' => 'array',
        'last_used_at' => 'datetime',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function days(): HasMany
    {
        return $this->hasMany(NutritionTemplateDay::class, 'template_id');
    }

    /**
     * Increment usage counter
     */
    public function markAsUsed(): void
    {
        $this->increment('usage_count');
        $this->update(['last_used_at' => now()]);
    }

    /**
     * Scope: Public templates or templates created by any of the given user ids
     * (typically the team scope: self + active team members).
     *
     * @param  array<int>  $userIds
     */
    public function scopeAccessible($query, array $userIds, int $orgId)
    {
        return $query->where('organization_id', $orgId)
            ->where(function ($q) use ($userIds) {
                $q->where('is_public', true)
                    ->orWhereIn('created_by_user_id', $userIds);
            });
    }

    /**
     * Scope: Most popular templates
     */
    public function scopePopular($query)
    {
        return $query->where('usage_count', '>', 0)
            ->orderByDesc('usage_count');
    }
}

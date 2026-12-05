<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VaccineCatalog extends Model
{
    protected $fillable = [
        'name',
        'code',
        'manufacturer',
        'description',
        'is_custom',
        'created_by_user_id',
        'organization_id',
        'is_active',
    ];

    protected $casts = [
        'is_custom' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * Scope: official (built-in) vaccines
     */
    public function scopeOfficial($query)
    {
        return $query->where('is_custom', false);
    }

    /**
     * Scope: custom vaccines created by doctors
     */
    public function scopeCustom($query)
    {
        return $query->where('is_custom', true);
    }

    /**
     * Scope: active vaccines only
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope: accessible vaccines for an organization
     * Returns official vaccines + custom vaccines created within the organization.
     */
    public function scopeAccessibleBy($query, int $organizationId)
    {
        return $query->where(function ($q) use ($organizationId) {
            $q->where('is_custom', false)
              ->orWhere(function ($subQ) use ($organizationId) {
                  $subQ->where('is_custom', true)
                       ->where('organization_id', $organizationId);
              });
        });
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}

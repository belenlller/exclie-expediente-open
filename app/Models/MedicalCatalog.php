<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Scout\Searchable;

class MedicalCatalog extends Model
{
    use Searchable;
    protected $fillable = [
        'code',
        'description',
        'type',
        'organization_id',
        // Equivalencia oficial de un Dx PERSONAL (auditoría calidad 2026-10-02)
        'mapped_cie10_code',
        'mapped_cie11_code',
    ];

    protected $casts = [
        'type' => 'string',
    ];

    /**
     * Scope to search by code or description via Scout.
     */
    public function scopeSearch($query, string $term)
    {
        $ids = static::search($term)->keys();

        return $query->whereIn('id', $ids);
    }

    /**
     * Scope to filter by type
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope to get only official catalogs (CIE10 and CIE11)
     */
    public function scopeOfficial($query)
    {
        return $query->whereIn('type', ['CIE10', 'CIE11']);
    }

    /**
     * Scope to get personal diagnoses for an organization
     */
    public function scopePersonal($query, ?int $organizationId = null)
    {
        return $query->where('type', 'PERSONAL')
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId));
    }

    /**
     * Organization relationship (for personal diagnoses)
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'description' => $this->description,
            'type' => $this->type,
            'organization_id' => $this->organization_id,
        ];
    }
}

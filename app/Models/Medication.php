<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Scout\Searchable;

class Medication extends Model
{
    use HasFactory;
    use Searchable;

    protected $fillable = [
        'organization_id',
        'name',
        'generic_name',
        'presentation',
        'concentration',
        'notes',
        'image_url',
        'source',
        'controlled_group',
        'laboratory',
        'tags',
        'is_active',
        'created_by_user_id',
    ];

    protected $casts = [
        'tags' => 'array',
        'is_active' => 'boolean',
    ];

    // Alias para compatibilidad: 'name' es el 'commercial_name'
    public function getCommercialNameAttribute(): string
    {
        return $this->name;
    }

    public function setCommercialNameAttribute(string $value): void
    {
        $this->attributes['name'] = $value;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Scope: Medicamentos visibles para el usuario autenticado.
     * Super Admin/Administrador ven todos los de la org.
     * Médicos ven los propios. Asistentes ven los de su(s) médico(s) principal(es).
     */
    public function scopeVisibleTo($query, \App\Models\User $user)
    {
        $query->where('organization_id', (int) $user->current_organization_id);

        if ($user->hasRole(['Super Admin', 'Administrador'])) {
            return $query;
        }

        $creatorIds = collect([(int) $user->id]);

        // Asistente ve medicamentos de su médico principal
        $teamPrincipalIds = \Illuminate\Support\Facades\DB::table('doctor_team_members')
            ->where('member_user_id', $user->id)
            ->where('status', 'active')
            ->whereNull('removed_at')
            ->pluck('principal_user_id');

        if ($teamPrincipalIds->isNotEmpty()) {
            $creatorIds = $creatorIds->merge($teamPrincipalIds);
        }

        return $query->whereIn('created_by_user_id', $creatorIds);
    }

    /**
     * Scope: Solo medicamentos activos
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope: Búsqueda por nombre comercial o genérico via Scout.
     */
    public function scopeSearch($query, string $term)
    {
        $ids = static::search($term)->keys();

        return $query->whereIn('id', $ids);
    }

    /**
     * Fuentes disponibles para el Vademécum
     */
    public static function sources(): array
    {
        return [
            'manual' => 'Registro Manual',
            'google_images' => 'Google Images',
            'plm' => 'PLM (Medicamentos México)',
            'cofepris' => 'COFEPRIS',
        ];
    }

    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'generic_name' => $this->generic_name,
            'presentation' => $this->presentation,
            'laboratory' => $this->laboratory,
            'organization_id' => $this->organization_id,
            'is_active' => $this->is_active,
        ];
    }
}

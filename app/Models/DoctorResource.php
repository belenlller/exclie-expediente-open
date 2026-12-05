<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;

class DoctorResource extends Model
{
    use HasFactory;
    use Searchable;
    use SoftDeletes;

    protected $table = 'doctor_resources';

    protected $fillable = [
        'user_id',
        'organization_id',
        'name',
        'description',
        'category',
        'content',
        'file_id',
        'is_active',
        'usage_count',
        'tags',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'usage_count' => 'integer',
        'tags' => 'array',
        'content' => 'array', // Si se guarda como JSON estructurado
    ];

    /**
     * Categorías disponibles para recursos médicos
     */
    public const CATEGORIES = [
        'diet' => 'Dieta',
        'recommendation' => 'Recomendación',
        'format' => 'Formato',
        'template' => 'Plantilla',
        'indication' => 'Indicación',
        'letter' => 'Carta Médica',
        'other' => 'Otro',
    ];

    /**
     * Usuario (médico) que creó el recurso
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Organización a la que pertenece el recurso
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Archivo adjunto (si es PDF u otro documento)
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /**
     * Aplicaciones de este recurso a pacientes
     */
    public function applications(): HasMany
    {
        return $this->hasMany(PatientResourceApplication::class, 'doctor_resource_id');
    }

    /**
     * Scope para filtrar por categoría
     */
    public function scopeCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Scope para recursos activos
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope para recursos del usuario actual
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope para búsqueda por nombre via Scout.
     */
    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        $ids = static::search($term)->keys();

        return $query->whereIn('id', $ids);
    }

    /**
     * Incrementar contador de uso
     */
    public function incrementUsage(): void
    {
        $this->increment('usage_count');
    }

    /**
     * Obtener etiqueta legible de la categoría
     */
    public function getCategoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? 'Otro';
    }

    /**
     * Verificar si el recurso tiene archivo adjunto
     */
    public function hasFile(): bool
    {
        return ! is_null($this->file_id);
    }

    /**
     * Verificar si es contenido de texto o archivo
     */
    public function isTextContent(): bool
    {
        return is_null($this->file_id) && ! empty($this->content);
    }

    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'category' => $this->category,
            'user_id' => $this->user_id,
            'organization_id' => $this->organization_id,
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Scout\Searchable;

class MedicalService extends Model
{
    use Searchable;
    protected $fillable = [
        'user_id',
        'name',
        'type',
        'price',
        'code',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'type' => 'string',
    ];

    /**
     * Relación con el usuario (médico)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope para filtrar servicios por usuario
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope para filtrar por tipo
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope para búsqueda por nombre o código via Scout.
     */
    public function scopeSearch($query, string $term)
    {
        $ids = static::search($term)->keys();

        return $query->whereIn('id', $ids);
    }

    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'user_id' => $this->user_id,
        ];
    }
}

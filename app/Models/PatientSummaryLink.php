<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Enlace al resumen médico que el paciente comparte desde su portal (vigencia 24 h).
 * Solo se guarda el SHA-256 del token; el token viaja únicamente en la URL firmada.
 */
class PatientSummaryLink extends Model
{
    public const HOURS = 24;

    protected $fillable = [
        'patient_id', 'created_by_user_id', 'token_hash', 'expires_at', 'revoked_at',
        'view_count', 'last_viewed_at', 'last_viewed_ip',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'last_viewed_at' => 'datetime',
        'view_count' => 'integer',
    ];

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }
}

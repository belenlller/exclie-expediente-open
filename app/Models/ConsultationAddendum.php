<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Addendum de consulta (NOM-004 5.10): nota complementaria con fecha,
 * hora y autor propios. Vía de corrección que no toca la nota original
 * (la edición directa versiona en consultation_versions). Append-only:
 * no se edita ni se borra (candado en booted()).
 */
class ConsultationAddendum extends Model
{
    protected $fillable = [
        'consultation_id',
        'created_by_user_id',
        'content',
        'ip_address',
        'user_agent',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Un addendum de consulta no se edita (NOM-004 5.10).'));
        static::deleting(fn () => throw new LogicException('Un addendum de consulta no se borra (NOM-004 5.10).'));
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}

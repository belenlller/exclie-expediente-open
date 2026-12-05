<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Bitácora de lecturas de expediente (NOM-004). Solo-inserción: sin updated_at,
 * nunca se edita ni se borra desde la aplicación (candado en booted()).
 * `via` y `tool`: quién leyó a nombre del usuario cuando no fue la pantalla (residente, doctor_virtual, mcp) y con
 * qué herramienta. Los renglones nuevos llevan cadena de huellas y se escriben con PatientAccessLogger.
 *
 * No confundir con patient_access_logs (auditoría de grants/revokes de acceso).
 */
class PatientRecordView extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'patient_id',
        'user_id',
        'organization_id',
        'action',
        'route',
        'ip',
        'user_agent',
        'via',
        'tool',
    ];

    protected $hidden = ['chain_org_id', 'chain_seq', 'prev_hash', 'chain_hash'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Una lectura del expediente registrada no se edita (NOM-024 6.6.1).'));
        static::deleting(fn () => throw new LogicException('Una lectura del expediente registrada no se borra (NOM-024 6.6.1).'));
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

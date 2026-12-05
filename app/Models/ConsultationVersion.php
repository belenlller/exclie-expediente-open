<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Snapshot previo de una consulta antes de una edición dentro de la
 * ventana (NOM-024 3.42: reconstrucción de estados anteriores).
 * Registro append-only: no se edita ni se borra (candado en booted()). Lleva cadena de huellas
 * (prev_hash/chain_hash): toda versión nueva se escribe con CadenaDeHuellas, también la de los comandos de datos.
 */
class ConsultationVersion extends Model
{
    protected $fillable = [
        'consultation_id',
        'version',
        'snapshot',
        'edited_by_user_id',
        'edit_reason',
        'ip_address',
        'user_agent',
    ];

    protected $hidden = ['chain_org_id', 'chain_seq', 'prev_hash', 'chain_hash'];

    protected $casts = [
        'snapshot' => 'array',
        'version' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Una versión previa de consulta no se edita (NOM-004/NOM-024).'));
        static::deleting(fn () => throw new LogicException('Una versión previa de consulta no se borra (NOM-004/NOM-024).'));
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function editedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by_user_id');
    }
}

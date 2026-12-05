<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Bitácora general de auditoría (tabla audit_logs). Append-only:
 * solo tiene created_at; nunca se actualiza ni se borra (NOM-024 6.6.1).
 * Candado en booted(); los renglones nuevos se escriben con App\Domain\Clinical\Services\CadenaDeHuellas (no con
 * create()), que los sella después del commit: el sello es el único UPDATE, de NULL a su huella.
 */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $hidden = ['chain_org_id', 'chain_seq', 'prev_hash', 'chain_hash'];

    protected $fillable = [
        'organization_id',
        'actor_user_id',
        'action',
        'entity_type',
        'entity_id',
        'ip_address',
        'user_agent',
        'context',
        'created_at',
    ];

    protected $casts = [
        'context' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Un renglón de la bitácora no se edita (NOM-024 6.6.1).'));
        static::deleting(fn () => throw new LogicException('Un renglón de la bitácora no se borra (NOM-024 6.6.1).'));
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}

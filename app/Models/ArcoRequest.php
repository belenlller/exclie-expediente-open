<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Solicitud de derechos ARCO (acceso, rectificación, cancelación, oposición) con folio y plazos: respuesta en
 * response_due_on y, si procede, hacerla efectiva en effective_due_on (config privacy.arco).
 */
class ArcoRequest extends Model
{
    public const RIGHTS = [
        'access' => 'Acceso',
        'rectification' => 'Rectificación',
        'cancellation' => 'Cancelación',
        'opposition' => 'Oposición',
    ];

    public const STATUS_RECEIVED = 'received';

    public const STATUS_ANSWERED = 'answered';

    public const STATUS_COMPLETED = 'completed';

    public const RESOLUTIONS = [
        'granted' => 'Procedente',
        'denied' => 'Improcedente',
    ];

    protected $fillable = [
        'folio', 'organization_id', 'patient_id', 'requester_user_id', 'responsible_user_id', 'right', 'description', 'meta',
        'status', 'received_at', 'response_due_on', 'extended', 'extension_reason', 'responded_at', 'responded_by',
        'resolution', 'response_text', 'effective_due_on', 'effective_at',
    ];

    protected $casts = [
        'meta' => 'array',
        'received_at' => 'datetime',
        'response_due_on' => 'date',
        'effective_due_on' => 'date',
        'responded_at' => 'datetime',
        'effective_at' => 'datetime',
        'extended' => 'boolean',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ArcoRequestEvent::class)->orderBy('id');
    }

    public function isOverdue(): bool
    {
        $today = now()->startOfDay();

        return match ($this->status) {
            self::STATUS_RECEIVED => $this->response_due_on?->lt($today) ?? false,
            self::STATUS_ANSWERED => $this->resolution === 'granted' && ($this->effective_due_on?->lt($today) ?? false),
            default => false,
        };
    }
}

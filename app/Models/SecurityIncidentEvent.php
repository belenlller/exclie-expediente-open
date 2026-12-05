<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Bitácora de una vulneración (alta, cambios campo por campo, estado, valoración, avisos). De solo inserción. */
class SecurityIncidentEvent extends Model
{
    public const UPDATED_AT = null;

    public const EVENTS = [
        'created' => 'Registro',
        'updated' => 'Cambio de datos',
        'status_changed' => 'Cambio de estado',
        'significance_decided' => 'Valoración de la afectación',
        'note' => 'Nota',
        'notice_generated' => 'Aviso generado',
        'notice_sent' => 'Envío de aviso registrado',
    ];

    protected $fillable = ['security_incident_id', 'user_id', 'event', 'changes', 'note', 'ip', 'user_agent'];

    protected $casts = ['changes' => 'array'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('security_incident_events es de solo inserción.'));
        static::deleting(fn () => throw new LogicException('security_incident_events es de solo inserción.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(SecurityIncident $incident, string $event, ?User $user, ?array $changes = null, ?string $note = null): self
    {
        return self::create([
            'security_incident_id' => $incident->id,
            'user_id' => $user?->id,
            'event' => $event,
            'changes' => $changes ?: null,
            'note' => $note !== null && $note !== '' ? $note : null,
            'ip' => request()?->ip(),
            'user_agent' => mb_substr((string) request()?->userAgent(), 0, 255),
        ]);
    }
}

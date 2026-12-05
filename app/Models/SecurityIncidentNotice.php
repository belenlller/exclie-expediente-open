<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Aviso de una vulneración, generado con la plantilla de resources/views/notices/. El texto queda congelado al generarse
 * (body_sha256); el sistema no lo envía. Una persona lo envía y registra una sola vez cuándo, por qué medio y a cuántos.
 */
class SecurityIncidentNotice extends Model
{
    public const AUDIENCES = [
        'patient' => 'Pacientes (titulares)',
        'establishment' => 'Responsable del establecimiento',
    ];

    public const SENDER_PARTIES = [
        'establishment' => 'El establecimiento (responsable del expediente)',
        'exclie' => 'Exclie (responsable de la cuenta y el portal; encargado del expediente)',
    ];

    public const CHANNELS = [
        'email' => 'Correo electrónico',
        'whatsapp' => 'WhatsApp',
        'sms' => 'Mensaje de texto',
        'phone' => 'Llamada telefónica',
        'letter' => 'Carta o impreso',
        'in_person' => 'En persona',
        'portal' => 'Aviso en el portal',
        'other' => 'Otro',
    ];

    private const DELIVERY_FIELDS = ['sent_at', 'sent_channel', 'sent_recipients_count', 'sent_note', 'sent_recorded_by', 'sent_recorded_at', 'updated_at'];

    protected $fillable = [
        'uuid', 'security_incident_id', 'audience', 'organization_id', 'sender_party', 'recipient_label', 'contact', 'body',
        'body_sha256', 'template_sha256', 'generated_by_user_id', 'sent_at', 'sent_channel', 'sent_recipients_count',
        'sent_note', 'sent_recorded_by', 'sent_recorded_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'sent_recorded_at' => 'datetime',
        'sent_recipients_count' => 'integer',
    ];

    protected static function booted(): void
    {
        // El texto no cambia nunca; el envío se registra una sola vez.
        static::updating(function (self $notice) {
            if ($notice->getOriginal('sent_recorded_at') !== null) {
                throw new LogicException('El envío de este aviso ya quedó registrado.');
            }
            if (array_diff(array_keys($notice->getDirty()), self::DELIVERY_FIELDS) !== []) {
                throw new LogicException('El texto de un aviso generado no se cambia: genera uno nuevo.');
            }
        });
        static::deleting(fn () => throw new LogicException('Los avisos no se borran.'));
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(SecurityIncident::class, 'security_incident_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function isSent(): bool
    {
        return $this->sent_recorded_at !== null;
    }
}

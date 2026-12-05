<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Invitación (magic link con caducidad) para contestar un cuestionario sin login.
 *
 * Estados:
 *  - pending      : creada, aún no abierta.
 *  - in_progress  : abierta al menos una vez / hay borrador.
 *  - submitted    : el cuidador envió (submitted_at sellado). Lista para importar a consulta.
 *  - revoked      : el médico la anuló.
 *  - "expired"    : NO es un valor persistido; se DERIVA (caducó por fecha o agotó aperturas).
 *
 * Frontera de licencia: aquí solo respuestas + cabecera del informante. Sin puntajes,
 * sin recomendaciones.
 */
class QuestionnaireInvitation extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_REVOKED = 'revoked';
    public const STATUS_EXPIRED = 'expired'; // derivado, no persistido

    /** Minutos dentro de los cuales un re-acceso NO cuenta como apertura nueva. */
    public const OPEN_SESSION_WINDOW_MINUTES = 30;

    protected $fillable = [
        'token',
        'questionnaire_instrument_id',
        'patient_id',
        'organization_id',
        'created_by_user_id',
        'consultation_id',
        'status',
        'expires_at',
        'max_opens',
        'opens_count',
        'last_opened_at',
        'last_open_session',
        'informant_name',
        'informant_relationship',
        'subject_age_years',
        'start_items',
        'responses',
        'submitted_at',
        'submitted_ip',
        'opened_ip',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'last_opened_at' => 'datetime',
        'submitted_at' => 'datetime',
        'subject_age_years' => 'decimal:1',
        'start_items' => 'array',
        'responses' => 'array',
        'max_opens' => 'integer',
        'opens_count' => 'integer',
    ];

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireInstrument::class, 'questionnaire_instrument_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** ¿El enlace todavía puede usarse para contestar? */
    public function isUsable(): bool
    {
        if (! in_array($this->status, [self::STATUS_PENDING, self::STATUS_IN_PROGRESS], true)) {
            return false;
        }

        if ($this->isExpiredByTime()) {
            return false;
        }

        return $this->opens_count < $this->max_opens;
    }

    public function isExpiredByTime(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * ¿Puede aceptar respuestas (guardar borrador / enviar)?
     *
     * No depende del conteo de aperturas: las aperturas regulan ENTRAR al enlace, no
     * guardar. Quien ya está dentro de una sesión válida puede autosalvar/enviar.
     */
    public function canAcceptResponses(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_IN_PROGRESS], true)
            && ! $this->isExpiredByTime();
    }

    /** Estado derivado para la UI (incluye "expired"). */
    public function computedStatus(): string
    {
        if ($this->status === self::STATUS_SUBMITTED) {
            return self::STATUS_SUBMITTED;
        }

        if ($this->status === self::STATUS_REVOKED) {
            return self::STATUS_REVOKED;
        }

        if ($this->isExpiredByTime() || $this->opens_count >= $this->max_opens) {
            return self::STATUS_EXPIRED;
        }

        return $this->status; // pending | in_progress
    }

    public function remainingOpens(): int
    {
        return max(0, $this->max_opens - $this->opens_count);
    }
}

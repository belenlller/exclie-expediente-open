<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Estado vigente de un consentimiento expreso del paciente por finalidad (config privacy.consent_purposes).
 * 'objected' solo aplica a 'ai': oposición al tratamiento con IA (LFPDPPP 2025 art. 26-II). Cada cambio queda en
 * patient_consent_events.
 */
class PatientConsent extends Model
{
    public const GRANTED = 'granted';

    public const REVOKED = 'revoked';

    public const OBJECTED = 'objected';

    protected $fillable = ['organization_id', 'patient_id', 'purpose', 'status', 'version', 'user_id', 'decided_at'];

    protected $casts = ['decided_at' => 'datetime'];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Consentimiento explícito y versionado de un módulo de IA del portal
 * ('psicologico', 'mip'). Sin fila vigente, el módulo no responde.
 * user_id = quién consintió (el propio paciente o su tutor).
 */
class PatientAiConsent extends Model
{
    protected $guarded = [];

    protected $casts = [
        'granted_at' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

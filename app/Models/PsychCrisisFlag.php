<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bandera de crisis del Acompañante psicológico: registra SOLO el hecho
 * (nivel + fecha + conversación) para el médico tratante. El contenido de
 * la plática NO vive aquí ni es accesible al médico (registro sellado).
 */
class PsychCrisisFlag extends Model
{
    protected $guarded = [];

    protected $casts = [
        'detected_at' => 'datetime',
        'acknowledged_at' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

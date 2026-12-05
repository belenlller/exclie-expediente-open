<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Medición auto-reportada por el paciente (capa reportada, no registro legal).
 */
class PatientMeasurement extends Model
{
    protected $guarded = [];

    protected $casts = [
        'value' => 'decimal:2',
        'value2' => 'decimal:2',
        'measured_at' => 'datetime',
        'validated_at' => 'datetime',
    ];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Medicamento auto-registrado por el paciente (capa reportada, no receta legal). */
class PatientMedication extends Model
{
    protected $guarded = [];

    protected $casts = [
        'schedule_times' => 'array',
        'reminders' => 'boolean',
        'active' => 'boolean',
        'started_at' => 'datetime',
    ];
}

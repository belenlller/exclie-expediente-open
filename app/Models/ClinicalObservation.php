<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicalObservation extends Model
{
    protected $fillable = [
        'patient_id',
        'consultation_id',
        'observation_type_id',
        'value_number',
        'value_text',
        'value_json',
        'recorded_at',
    ];

    protected $casts = [
        'value_number' => 'decimal:4',
        'value_json' => 'array',
        'recorded_at' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function observationType(): BelongsTo
    {
        return $this->belongsTo(ObservationType::class);
    }
}

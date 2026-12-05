<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsultationPrescription extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'consultation_id',
        'medication_id',
        'medication',
        'dosage',
        'frequency',
        'duration',
        'notes',
        'route',
        'presentation',
        'controlled_group',
    ];

    /**
     * Consultation relationship
     */
    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    /**
     * Linked medication from catalog (nullable — free-text prescriptions won't have this).
     */
    public function medicationCatalog(): BelongsTo
    {
        return $this->belongsTo(Medication::class, 'medication_id');
    }
}

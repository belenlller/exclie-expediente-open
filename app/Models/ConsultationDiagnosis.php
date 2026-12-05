<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsultationDiagnosis extends Model
{
    use SoftDeletes;

    protected $table = 'consultation_diagnoses';

    protected $fillable = [
        'consultation_id',
        'code_system',
        'code',
        'description',
        'is_primary',
        'notes',
        'medical_catalog_id',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    /** Catálogo de origen (para Dx personales: su equivalencia CIE). */
    public function medicalCatalog(): BelongsTo
    {
        return $this->belongsTo(MedicalCatalog::class);
    }
}

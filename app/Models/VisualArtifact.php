<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisualArtifact extends Model
{
    protected $fillable = [
        'patient_id',
        'consultation_id',
        'specialty_code',
        'artifact_type',
        'payload',
        'preview_media_id',
    ];

    protected $casts = [
        'payload' => 'array',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function previewMedia(): BelongsTo
    {
        return $this->belongsTo(ClinicalMedia::class, 'preview_media_id');
    }
}

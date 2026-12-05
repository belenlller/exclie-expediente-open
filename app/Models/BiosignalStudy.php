<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BiosignalStudy extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'patient_id',
        'consultation_id',
        'organization_id',
        'file_type',
        'specialty',
        'original_filename',
        'disk',
        'storage_path',
        'status',
        'processed_data',
        'error_message',
        'size_bytes',
        'uploaded_by',
        'processed_at',
        'ai_evaluation',
    ];

    protected $casts = [
        'processed_at' => 'datetime',
        'size_bytes' => 'integer',
        'ai_evaluation' => 'array',
    ];

    /**
     * Evaluación automática REAL, o null. Las guardadas como "(simulado)" eran un texto fijo de desarrollo que decía
     * "dentro de límites normales" sin analizar nada (retirado 2026-10-19): se conservan en la BD, nunca se muestran.
     */
    public function realAiEvaluation(): ?array
    {
        $eval = $this->ai_evaluation;

        if (! is_array($eval) || str_contains(mb_strtolower((string) ($eval['model'] ?? '')), 'simulado')) {
            return null;
        }

        return $eval;
    }

    // --- Relationships ---

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    // --- Scopes ---

    public function scopeReady($query)
    {
        return $query->where('status', 'ready');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeForPatient($query, int $patientId)
    {
        return $query->where('patient_id', $patientId);
    }

    // --- Helpers ---

    public function isReady(): bool
    {
        return $this->status === 'ready';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    public function getDecodedData(): ?array
    {
        if (! $this->processed_data) {
            return null;
        }

        return json_decode($this->processed_data, true);
    }

    public static array $allowedExtensions = [
        'edf', 'bdf', 'eeg', 'ecg',     // Formatos base
        'gdf',                             // General Data Format (sucesor de EDF)
        'vhdr',                            // BrainVision
        'data',                            // Nicolet (Natus)
        'lay',                             // Persyst
        'cnt',                             // Neuroscan / ANT Neuro
        'set',                             // EEGLAB
        'snirf',                           // fNIRS
    ];

    public static array $specialtyMap = [
        'edf' => 'neurologia',
        'bdf' => 'neurologia',
        'eeg' => 'neurologia',
        'ecg' => 'cardiologia',
        'gdf' => 'neurologia',
        'vhdr' => 'neurologia',
        'data' => 'neurologia',
        'lay' => 'neurologia',
        'cnt' => 'neurologia',
        'set' => 'neurologia',
        'snirf' => 'neurologia',
    ];
}

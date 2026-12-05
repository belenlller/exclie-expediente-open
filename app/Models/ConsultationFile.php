<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationFile extends Model
{
    protected $fillable = [
        'consultation_id',
        'patient_id',
        'file_path',
        'file_name',
        'file_type',
        'file_size',
        'uploaded_by_user_id',
        'category',
        'uploaded_by_patient',
        'patient_visible',
        'description',
        'document_date',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'uploaded_by_patient' => 'boolean',
        'patient_visible' => 'boolean',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    /** Expediente dueño cuando el archivo no pertenece a una consulta (subidas del paciente desde el portal). */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** Archivos de un expediente: los de sus consultas y los que el paciente subió sin consulta. */
    public function scopeForPatient($query, int $patientId)
    {
        return $query->where(function ($q) use ($patientId) {
            $q->where($this->qualifyColumn('patient_id'), $patientId)
                ->orWhereHas('consultation', fn ($c) => $c->where('patient_id', $patientId));
        });
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    /**
     * Get the full URL for the file
     */
    public function getUrlAttribute(): string
    {
        return asset('storage/'.$this->file_path);
    }

    /**
     * Verificar si el archivo fue subido por un paciente
     */
    public function isPatientUpload(): bool
    {
        return $this->uploaded_by_patient === true;
    }

    /**
     * Verificar si la categoría permite subida por paciente
     */
    /**
     * Lo que el paciente puede ver y descargar en su portal: los archivos que él mismo subió y los adjuntos del
     * médico marcados como visibles (patient_visible). Todo lo demás es interno del expediente.
     */
    public function scopeVisibleToPatient($query)
    {
        return $query->where(fn ($q) => $q
            ->where('consultation_files.patient_visible', true)
            ->orWhere('consultation_files.uploaded_by_patient', true));
    }

    public function isVisibleToPatient(): bool
    {
        return (bool) $this->patient_visible || (bool) $this->uploaded_by_patient;
    }

    public static function patientAllowedCategories(): array
    {
        return ['resultado_lab', 'estudio_gabinete', 'otro'];
    }

    /**
     * Verificar si la categoría es válida para subida por paciente
     */
    public static function isValidPatientCategory(string $category): bool
    {
        return in_array($category, self::patientAllowedCategories());
    }
}

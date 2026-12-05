<?php

namespace App\Models;

use App\Models\Concerns\HasDoctorPatientScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PatientAllergy extends Model
{
    use HasDoctorPatientScope;
    use HasFactory;
    use SoftDeletes;

    /** Dato capturado por el propio paciente en su cuestionario de entrada. */
    public const SOURCE_PATIENT_INTAKE = 'patient_intake';

    protected $table = 'patient_allergies';

    protected $fillable = [
        'organization_id',
        'patient_id',
        'allergy_type',
        'allergen',
        'severity',
        'reaction_description',
        'first_reaction_date',
        'is_active',
        'notes',
        'created_by_user_id',
        // Procedencia: 'patient_intake' = capturado por el paciente; NULL = personal clínico
        'source',
        // Procedencia: consulta donde se registró (auditoría calidad 2026-10-02)
        'consultation_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'first_reaction_date' => 'date',
    ];

    /**
     * Get the patient that owns the allergy.
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * Get the organization that owns the allergy.
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Get the user who created this allergy record.
     */
    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Scope a query to only include active allergies.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to filter by allergy type.
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('allergy_type', $type);
    }

    /**
     * Scope a query to filter by severity.
     */
    public function scopeBySeverity($query, string $severity)
    {
        return $query->where('severity', $severity);
    }

    /**
     * Get a human-readable label for the allergy type.
     */
    public function getAllergyTypeLabel(): string
    {
        return match ($this->allergy_type) {
            'MEDICAMENTO' => 'Medicamento',
            'ALIMENTO' => 'Alimento',
            'AMBIENTAL' => 'Ambiental',
            'LATEX' => 'Látex',
            'OTRO' => 'Otro',
            default => $this->allergy_type,
        };
    }

    /**
     * Get a human-readable label for the severity.
     */
    public function getSeverityLabel(): string
    {
        return match ($this->severity) {
            'LEVE' => 'Leve',
            'MODERADA' => 'Moderada',
            'GRAVE' => 'Grave',
            'ANAFILAXIA' => 'Anafilaxia',
            default => $this->severity,
        };
    }

    /**
     * Get the severity color for UI display.
     */
    public function getSeverityColor(): string
    {
        return match ($this->severity) {
            'LEVE' => 'yellow',
            'MODERADA' => 'orange',
            'GRAVE' => 'red',
            'ANAFILAXIA' => 'purple',
            default => 'gray',
        };
    }
}

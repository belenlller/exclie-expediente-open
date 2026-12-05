<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientResourceApplication extends Model
{
    use HasFactory;

    protected $table = 'patient_resource_applications';

    protected $fillable = [
        'patient_id',
        'consultation_id',
        'doctor_resource_id',
        'applied_by_user_id',
        'custom_notes',
        'applied_at',
    ];

    protected $casts = [
        'applied_at' => 'datetime',
    ];

    /**
     * Paciente al que se aplicó el recurso
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * Consulta en la que se aplicó (opcional)
     */
    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    /**
     * Receso del médico que se aplicó
     */
    public function doctorResource(): BelongsTo
    {
        return $this->belongsTo(DoctorResource::class, 'doctor_resource_id');
    }

    /**
     * Usuario (médico/enfermería) que aplicó el recurso
     */
    public function appliedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by_user_id');
    }

    /**
     * Scope para aplicaciones de un paciente específico
     */
    public function scopeForPatient($query, int $patientId)
    {
        return $query->where('patient_id', $patientId);
    }

    /**
     * Scope para aplicaciones de un recurso específico
     */
    public function scopeForResource($query, int $resourceId)
    {
        return $query->where('doctor_resource_id', $resourceId);
    }

    /**
     * Scope ordenado por fecha de aplicación descendente
     */
    public function scopeRecent($query)
    {
        return $query->orderBy('applied_at', 'desc');
    }
}

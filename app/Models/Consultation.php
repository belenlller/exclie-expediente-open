<?php

namespace App\Models;

use App\Models\Concerns\HasDoctorPatientScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;

class Consultation extends Model
{
    use HasDoctorPatientScope;
    use HasFactory;
    use Searchable;
    use SoftDeletes;

    /**
     * Ventana de edición post-creación (días). null = sin límite (decisión de producto 2026-10-02):
     * el autor o el médico titular editan siempre, con la versión previa completa guardada
     * (consultation_versions) y bitácora. Antes eran 3 días y luego solo addendums.
     */
    public const EDIT_WINDOW_DAYS = null;

    /** Pasadas estas horas desde la creación, cada edición exige motivo (queda en la versión). */
    public const EDIT_REASON_AFTER_HOURS = 24;

    protected $fillable = [
        'organization_id',
        'patient_id',
        'doctor_id',
        'service_id',
        'created_by',
        'consulted_at',
        'visit_kind',
        'clinic_or_hospital',
        'consult_charge',
        'pulse',
        'bp_systolic',
        'bp_diastolic',
        'respiratory_rate',
        'temperature_c',
        'oxygen_saturation',
        'glucose_mg_dl',
        'weight_kg',
        'height_m',
        'bmi',
        'reason',
        'subjective',
        'objective',
        'assessment',
        'plan',
        'extra_notes',
        'review_of_systems',
        'physical_exam',
        'created_by_user_id',
        'is_approved',
        'approved_by',
        'approved_at',
        'approval_notes',
        'specialty_code',
        'specialty_version',
        'specialty_data',
        'specialty_visual_data',
        'deleted_reason',
        'deleted_by_user_id',
        'virtual_doctor_notes',
        // Videoconferencia (H-014): sin estos, el update() de GoogleCalendarService
        // y DeleteVideoConferenceAction se descartaba en silencio.
        'is_telemedicine',
        'google_meet_link',
        'google_event_id',
    ];

    public function service(): BelongsTo
    {
        return $this->belongsTo(MedicalService::class, 'service_id');
    }

    /**
     * Recibo de honorarios generado desde esta consulta (si existe).
     */
    public function receipt(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    protected $casts = [
        // Hora de pared de la consulta (hora local del consultorio, no UTC): se serializa SIN zona
        // para que el navegador la lea como local. Con 'Z' el frontend restaba 6 h y Edit la guardaba
        // recorrida en cada edición (bug 2026-06 → 2026-10-14).
        'consulted_at' => 'datetime:Y-m-d\\TH:i:s',
        'consult_charge' => 'decimal:2',
        'temperature_c' => 'decimal:1',
        'weight_kg' => 'decimal:2',
        'height_m' => 'decimal:2',
        'bmi' => 'decimal:1',
        'specialty_version' => 'integer',
        'specialty_data' => 'array',
        'specialty_visual_data' => 'array',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function presentIllnesses(): HasMany
    {
        return $this->hasMany(PresentIllness::class);
    }

    /**
     * @deprecated Use diagnoses() instead. Kept readonly for legacy data access.
     */
    public function diagnosesCie11(): HasMany
    {
        return $this->hasMany(ConsultationDiagnosisCie11::class);
    }

    /**
     * @deprecated Use diagnoses() instead. Kept readonly for legacy data access.
     */
    public function diagnosesCustom(): HasMany
    {
        return $this->hasMany(ConsultationDiagnosisCustom::class);
    }

    public function clinicalResults(): HasMany
    {
        return $this->hasMany(ClinicalResult::class);
    }

    public function biosignalStudies(): HasMany
    {
        return $this->hasMany(BiosignalStudy::class);
    }

    public function radiologyUploads(): HasMany
    {
        return $this->hasMany(RadiologyUpload::class);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(ConsultationPrescription::class);
    }

    /**
     * Canonical diagnosis relationship (Gen 3 — unified table).
     */
    public function diagnoses(): HasMany
    {
        return $this->hasMany(ConsultationDiagnosis::class);
    }

    /**
     * @deprecated Gen 2 pivot relationship. Use diagnoses() (Gen 3) instead.
     */
    public function diagnosesLegacyPivot(): BelongsToMany
    {
        return $this->belongsToMany(MedicalCatalog::class, 'consultation_medical_catalog')
            ->withPivot('diagnosis_type', 'notes')
            ->withTimestamps();
    }

    public function vaccines(): HasMany
    {
        return $this->hasMany(ConsultationVaccine::class);
    }

    public function surgicalNote(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ConsultationSurgicalNote::class);
    }

    public function questionnaireApplication(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(QuestionnaireApplication::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(ConsultationFile::class);
    }

    public function dermatomeAssessments(): HasMany
    {
        return $this->hasMany(DermatomeAssessment::class);
    }

    public function studyOrders(): HasMany
    {
        return $this->hasMany(ConsultationStudyOrder::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ConsultationImage::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(ConsultationOrder::class);
    }

    /**
     * @deprecated Alias of diagnoses(). Use diagnoses() directly.
     */
    public function consultationDiagnoses(): HasMany
    {
        return $this->diagnoses();
    }

    public function clinicalObservations(): HasMany
    {
        return $this->hasMany(ClinicalObservation::class);
    }

    public function clinicalMedia(): HasMany
    {
        return $this->hasMany(ClinicalMedia::class);
    }

    public function visualArtifacts(): HasMany
    {
        return $this->hasMany(VisualArtifact::class);
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Get the user who created this consultation (for nurse approval flow).
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who approved this consultation.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Cita de agenda que originó (o coincide con) esta consulta.
     * La liga vive en `appointments.consultation_id` (ver LinkAppointmentToConsultationAction).
     */
    public function appointment(): HasOne
    {
        return $this->hasOne(Appointment::class);
    }

    /**
     * Snapshots previos a cada edición (NOM-024 3.42).
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ConsultationVersion::class);
    }

    /**
     * Addendums post-ventana (NOM-004 5.10).
     */
    public function addendums(): HasMany
    {
        return $this->hasMany(ConsultationAddendum::class);
    }

    // ============================================
    // EDIT WINDOW (ventana de edición NOM)
    // ============================================

    public function editableUntil(): ?\Illuminate\Support\Carbon
    {
        return self::EDIT_WINDOW_DAYS === null ? null : $this->created_at?->copy()->addDays(self::EDIT_WINDOW_DAYS);
    }

    public function isWithinEditWindow(): bool
    {
        if (self::EDIT_WINDOW_DAYS === null) {
            return true;
        }
        $until = $this->editableUntil();

        return $until !== null && now()->lt($until);
    }

    public function requiresEditReason(): bool
    {
        return $this->created_at !== null && $this->created_at->lt(now()->subHours(self::EDIT_REASON_AFTER_HOURS));
    }

    // ============================================
    // APPROVAL SYSTEM METHODS
    // ============================================

    /**
     * Check if the consultation is approved.
     */
    public function isApproved(): bool
    {
        return $this->is_approved;
    }

    /**
     * Check if the consultation is pending approval.
     */
    public function isPendingApproval(): bool
    {
        return ! $this->is_approved && $this->created_by !== null && $this->created_by !== $this->doctor_id;
    }

    /**
     * Check if the consultation was created by a nurse.
     */
    public function wasCreatedByNurse(): bool
    {
        if (! $this->created_by) {
            return false;
        }
        $creator = $this->creator;

        return $creator && $creator->hasRole('Enfermería');
    }

    /**
     * Approve the consultation.
     */
    public function approve(int $userId, ?string $notes = null): void
    {
        $this->update([
            'is_approved' => true,
            'approved_by' => $userId,
            'approved_at' => now(),
            'approval_notes' => $notes,
        ]);
    }

    /**
     * Scope for approved consultations.
     */
    public function scopeApproved($query)
    {
        return $query->where('is_approved', true);
    }

    /**
     * Scope for pending approval consultations.
     */
    public function scopePendingApproval($query)
    {
        return $query->where('is_approved', false)
            ->whereNotNull('created_by')
            ->whereColumn('created_by', '!=', 'doctor_id');
    }

    /**
     * Scope for consultations that need doctor approval.
     */
    public function scopeNeedsDoctorApproval($query, int $doctorId)
    {
        return $query->where('is_approved', false)
            ->where('doctor_id', $doctorId)
            ->whereNotNull('created_by')
            ->whereColumn('created_by', '!=', 'doctor_id');
    }

    /**
     * Scope: only consultations visible to the given user.
     * Super Admin / Administrador see all within org.
     * Others see consultations for their visible patients, filtered by:
     *   - view_all_consultations permission in doctor_patient, OR
     *   - created_by_user_id matches user or their team principals.
     */
    public function scopeVisibleTo($query, \App\Models\User $user)
    {
        $query->where('consultations.organization_id', (int) $user->current_organization_id);

        if ($user->hasRole(['Super Admin', 'Administrador'])) {
            return $query;
        }

        // IDs de pacientes visibles para este usuario
        $visiblePatientIds = \App\Models\Patient::visibleTo($user)->pluck('id');

        // IDs de pacientes donde tiene view_all_consultations=true en permissions JSON
        $viewAllPatientIds = \Illuminate\Support\Facades\DB::table('doctor_patient')
            ->where('user_id', $user->id)
            ->get(['patient_id', 'permissions'])
            ->filter(fn ($row) => json_decode($row->permissions ?? '{}', true)['view_all_consultations'] ?? false)
            ->pluck('patient_id');

        // Si es miembro de un equipo, incluir permisos del principal
        $teamPrincipalIds = \Illuminate\Support\Facades\DB::table('doctor_team_members')
            ->where('member_user_id', $user->id)
            ->where('status', 'active')
            ->whereNull('removed_at')
            ->pluck('principal_user_id');

        if ($teamPrincipalIds->isNotEmpty()) {
            $principalViewAll = \Illuminate\Support\Facades\DB::table('doctor_patient')
                ->whereIn('user_id', $teamPrincipalIds)
                ->get(['patient_id', 'permissions'])
                ->filter(fn ($row) => json_decode($row->permissions ?? '{}', true)['view_all_consultations'] ?? false)
                ->pluck('patient_id');
            $viewAllPatientIds = $viewAllPatientIds->merge($principalViewAll)->unique();
        }

        // created_by_user_id del usuario y de principales del equipo
        $creatorIds = collect([$user->id])->merge($teamPrincipalIds)->unique();

        return $query->whereIn('patient_id', $visiblePatientIds)
            ->where(function ($q) use ($viewAllPatientIds, $creatorIds) {
                // Consultas de pacientes con view_all=true → ve todas
                $q->whereIn('patient_id', $viewAllPatientIds)
                  // O consultas creadas por él o su equipo
                  ->orWhereIn('created_by_user_id', $creatorIds);
            });
    }

    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'reason' => $this->reason,
            'subjective' => $this->subjective,
            'assessment' => $this->assessment,
            'plan' => $this->plan,
            'organization_id' => $this->organization_id,
            'patient_id' => $this->patient_id,
            'doctor_id' => $this->doctor_id,
            'consulted_at' => $this->consulted_at?->timestamp,
        ];
    }
}

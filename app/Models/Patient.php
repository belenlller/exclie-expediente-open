<?php

namespace App\Models;

use App\Domain\Clinical\Events\PatientAccessGranted;
use App\Domain\Clinical\Events\PatientAccessRevoked;
use App\Domain\Identity\Services\CurpService;
use App\Models\Concerns\HasDoctorPatientScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

class Patient extends Model
{
    use HasDoctorPatientScope;
    use HasFactory;
    use Searchable;
    use SoftDeletes;

    protected $fillable = [
        // Control y organización
        'organization_id',
        'public_id',
        'profile_photo_path',
        'created_by_user_id',
        'user_id',

        // Nombre completo
        'first_name',
        'paternal_last_name',
        'maternal_last_name',

        // Datos demográficos
        'sex',
        'birth_date',
        'birth_place',
        'birth_state_id',
        'nationality',
        'deceased_date',
        'is_multiple_birth',

        // Identificadores oficiales
        'curp',
        'curp_verified_at',
        'rfc',
        'nss',
        'passport_number',

        // Contacto personal
        'email',
        'mobile_phone',
        'home_phone',

        // Contacto de emergencia
        'emergency_contact_name',
        'emergency_phone',
        'emergency_contact_relationship',

        // Datos sociodemográficos
        'marital_status',
        'blood_type',
        'occupation',
        'education_level',
        'religion',
        'ethnic_group',
        'preferred_language',

        // Dirección
        'address_street',
        'address_ext_number',
        'address_int_number',
        'address_neighborhood',
        'address_postal_code',
        'address_state_id',
        'address_municipality_id',
        'mx_postal_code_id',
        'address_reference',

        // Información administrativa
        'referred_by',
        'affiliation',
        'dependency',
        'medical_notes',

        // Recordatorios de cita (2026-10-02): true = el paciente pidió no recibirlos
        'appointment_reminders_opt_out',
        // Cuestionario de entrada capturado por el propio paciente
        'no_known_allergies',
        'intake_progress',
        'intake_completed_at',
        'intake_updated_at',
    ];

    protected $casts = [
        // Date sin time/tz: evita que la serialización UTC ("2000-01-01T00:00:00Z")
        // se interprete en JS como medianoche UTC y caiga al día anterior en
        // navegadores con timezone -XX:00. Patient.birth_date es fecha
        // calendárica, no instant.
        'birth_date' => 'date:Y-m-d',
        'deceased_date' => 'date',
        'is_multiple_birth' => 'boolean',
        'curp_verified_at' => 'datetime',
        'appointment_reminders_opt_out' => 'boolean',
        'no_known_allergies' => 'boolean',
        'intake_progress' => 'array',
        'intake_completed_at' => 'datetime',
        'intake_updated_at' => 'datetime',
    ];

    protected $appends = [
        'age',
        'curp_candidate',
        'full_name',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $patient): void {
            if (! $patient->public_id) {
                $patient->public_id = (string) Str::ulid();
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function antecedents(): HasMany
    {
        return $this->hasMany(PatientAntecedent::class);
    }

    public function taxProfiles(): HasMany
    {
        return $this->hasMany(TaxProfile::class);
    }

    public function insurances(): HasMany
    {
        return $this->hasMany(PatientInsurance::class);
    }

    public function activeInsurance(): HasMany
    {
        return $this->hasMany(PatientInsurance::class)->where('is_active', true);
    }

    public function consultations(): HasMany
    {
        return $this->hasMany(Consultation::class);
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

    public function radiologyReports(): HasMany
    {
        return $this->hasMany(RadiologyReport::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function allergies(): HasMany
    {
        return $this->hasMany(PatientAllergy::class);
    }

    public function activeAllergies(): HasMany
    {
        return $this->hasMany(PatientAllergy::class)->where('is_active', true);
    }

    public function birthState(): BelongsTo
    {
        return $this->belongsTo(MxState::class, 'birth_state_id');
    }

    public function addressState(): BelongsTo
    {
        return $this->belongsTo(MxState::class, 'address_state_id');
    }

    public function addressMunicipality(): BelongsTo
    {
        return $this->belongsTo(MxMunicipality::class, 'address_municipality_id');
    }

    public function mxPostalCode(): BelongsTo
    {
        return $this->belongsTo(MxPostalCode::class, 'mx_postal_code_id');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * The User account that owns this patient record (portal access).
     * Nullable: pacientes sin cuenta aún no tienen User asociado.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Doctors who have access to this patient (collaborative care model).
     * Many-to-many relationship through doctor_patient pivot table.
     *
     * @return BelongsToMany<User>
     */
    public function doctors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'doctor_patient')
            ->withPivot(['role', 'permissions', 'access_granted_at', 'access_expires_at', 'notes'])
            ->withTimestamps();
    }

    /**
     * Primary owner/responsible doctor for this patient.
     *
     * @return BelongsToMany<User>
     */
    public function ownerDoctors(): BelongsToMany
    {
        return $this->doctors()->wherePivot('role', 'owner');
    }

    /**
     * Scope: Filter patients accessible by a specific doctor.
     * This is the core of the collaborative care model.
     */
    public function scopeAccessibleBy($query, int $userId)
    {
        return $query->whereHas('doctors', function ($q) use ($userId) {
            $q->where('users.id', $userId)
                ->where(function ($subQ) {
                    $subQ->whereNull('doctor_patient.access_expires_at')
                        ->orWhere('doctor_patient.access_expires_at', '>', now());
                });
        });
    }

    /**
     * Scope: Única fuente de verdad para visibilidad de pacientes.
     * Admin/SuperAdmin → todos de su org.
     * Médico/Asistente → creados por él, asignados via doctor_patient,
     * o asignados al titular de su equipo.
     */
    public function scopeVisibleTo($query, \App\Models\User $user)
    {
        $query->where('organization_id', (int) $user->current_organization_id);

        if ($user->hasRole(['Super Admin', 'Administrador'])) {
            return $query;
        }

        // Recepción / Asistente / Enfermería: heredan visibilidad de los
        // médicos a los que asisten vía doctor_team_members. El backfill
        // 2026-05-06 vinculó a 28 recepciones con su médico principal según
        // mode(appointments.doctor_id) por usuariox_id.
        // La regla del team membership ya cubre el caso normal (whereHas
        // doctors → users.id ∈ team principals). No se necesita rama
        // especial: cae al filtro general más abajo, que sí incluye
        // teamPrincipalIds.

        $userId = (int) $user->id;

        $teamPrincipalIds = \Illuminate\Support\Facades\DB::table('doctor_team_members')
            ->where('member_user_id', $userId)
            ->where('status', 'active')
            ->whereNull('removed_at')
            ->pluck('principal_user_id');

        // Una relación en doctor_patient con access_expires_at vencido no cuenta (acceso temporal terminado), igual que
        // en DoctorPatientScope y scopeAccessibleBy. Antes se contaba y /storage, el respaldo de datos y todo lo que usa
        // este alcance le seguían mostrando el expediente al invitado vencido (revisión del 2026-11-29).
        $vigente = fn ($dq) => $dq->where(fn ($v) => $v->whereNull('doctor_patient.access_expires_at')
            ->orWhere('doctor_patient.access_expires_at', '>', now()));

        return $query->where(function ($q) use ($userId, $teamPrincipalIds, $vigente) {
            $q->where('created_by_user_id', $userId)
                ->orWhereHas('doctors', fn ($dq) => $vigente($dq->where('users.id', $userId)));

            if ($teamPrincipalIds->isNotEmpty()) {
                $q->orWhereHas('doctors', fn ($dq) => $vigente($dq->whereIn('users.id', $teamPrincipalIds)));
            }
        });
    }

    /**
     * Scope: Filter patients owned by a specific doctor.
     */
    public function scopeOwnedBy($query, int $userId)
    {
        return $query->whereHas('doctors', function ($q) use ($userId) {
            $q->where('users.id', $userId)
                ->where('doctor_patient.role', 'owner');
        });
    }

    /**
     * Check if a specific doctor has access to this patient.
     */
    public function isAccessibleBy(User $doctor): bool
    {
        return $this->doctors()
            ->where('users.id', $doctor->id)
            ->where(function ($query) {
                $query->whereNull('doctor_patient.access_expires_at')
                    ->orWhere('doctor_patient.access_expires_at', '>', now());
            })
            ->exists();
    }

    /**
     * Check if a specific doctor is the owner of this patient.
     */
    public function isOwnedBy(User $doctor): bool
    {
        return $this->doctors()
            ->where('users.id', $doctor->id)
            ->wherePivot('role', 'owner')
            ->exists();
    }

    /**
     * Grant access to a doctor (convenience method).
     */
    public function grantAccessTo(User $doctor, string $role = 'owner', ?array $permissions = null, ?string $notes = null, ?int $grantedByUserId = null): void
    {
        $data = [
            'role' => $role,
            'permissions' => $permissions ? json_encode($permissions) : null,
            'notes' => $notes,
            'access_granted_at' => now(),
        ];

        // Only set granted_by_user_id if provided
        if ($grantedByUserId !== null) {
            $data['granted_by_user_id'] = $grantedByUserId;
        }

        $this->doctors()->syncWithoutDetaching([
            $doctor->id => $data,
        ]);

        PatientAccessGranted::dispatch($this, $doctor, $role, $grantedByUserId ?? auth()->id(), $notes);
    }

    /**
     * Revoke access from a doctor.
     */
    public function revokeAccessFrom(User $doctor, ?int $revokedByUserId = null, ?string $reason = null): void
    {
        $this->doctors()->detach($doctor->id);

        PatientAccessRevoked::dispatch($this, $doctor, $revokedByUserId ?? auth()->id(), $reason);
    }

    /**
     * Get all clinical images for this patient through their consultations.
     * Uses hasManyThrough to access images from all consultations.
     */
    public function clinicalImages(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(
            ConsultationImage::class,
            Consultation::class,
            'patient_id', // Foreign key on consultations table
            'consultation_id', // Foreign key on consultation_images table
            'id', // Local key on patients table
            'id' // Local key on consultations table
        )->orderBy('consultation_images.created_at', 'desc');
    }

    /**
     * Get all unique diagnoses from all consultations for this patient
     * Returns a collection with code and name for each diagnosis
     */
    /**
     * Get all historical diagnoses for this patient from the unified Gen 3 table.
     */
    public function allDiagnoses()
    {
        try {
            return DB::table('consultation_diagnoses')
                ->join('consultations', 'consultation_diagnoses.consultation_id', '=', 'consultations.id')
                ->where('consultations.patient_id', $this->id)
                ->whereNull('consultation_diagnoses.deleted_at')
                ->whereNull('consultations.deleted_at')
                ->select(
                    'consultation_diagnoses.code',
                    'consultation_diagnoses.description as name',
                    'consultation_diagnoses.code_system',
                    'consultations.consulted_at as date',
                    'consultations.id as consultation_id'
                )
                ->distinct()
                ->get()
                ->unique('name')
                ->sortByDesc('date')
                ->values();
        } catch (\Exception $e) {
            Log::error('Error fetching patient diagnoses: '.$e->getMessage(), [
                'patient_id' => $this->id,
            ]);

            return collect([]);
        }
    }

    public function getCurpCandidateAttribute(): ?string
    {
        if (! $this->birth_date || ! $this->sex || ! $this->birthState?->curp_code) {
            return null;
        }

        $birthDate = Carbon::parse($this->birth_date);

        $base16 = app(CurpService::class)->generateBase(
            $this->first_name,
            $this->paternal_last_name,
            $this->maternal_last_name,
            $birthDate,
            $this->sex,
            $this->birthState->curp_code
        );

        // NO es una CURP oficial: la homoclave y el dígito los asigna RENAPO. Se agrega el sufijo de borrador «XX»
        // (posiciones 17-18), que nunca cierra una CURP válida, para un candidato estable de 18 caracteres.
        return $base16.\App\Domain\Identity\Services\CurpValidator::SUFIJO_BORRADOR;
    }

    public function getAgeAttribute(): ?int
    {
        if (! $this->birth_date) {
            return null;
        }

        return Carbon::parse($this->birth_date)->age;
    }

    public function getAgeInMonthsAttribute(): ?int
    {
        if (! $this->birth_date) {
            return null;
        }

        return (int) Carbon::parse($this->birth_date)->diffInMonths(now());
    }

    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([
            $this->first_name,
            $this->paternal_last_name,
            $this->maternal_last_name,
        ])));
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->profile_photo_path
            ? '/storage/'.$this->profile_photo_path
            : null;
    }

    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'paternal_last_name' => $this->paternal_last_name,
            'maternal_last_name' => $this->maternal_last_name,
            'curp' => $this->curp,
            'public_id' => $this->public_id,
            'email' => $this->email,
            'organization_id' => $this->organization_id,
        ];
    }

    /**
     * Scope: búsqueda por tokens contra nombre/apellidos/CURP/email/teléfono.
     * Cada token debe aparecer en al menos un campo (AND entre tokens, OR entre campos).
     * Tokens <2 caracteres se descartan. Teléfonos se normalizan a sólo dígitos
     * tanto en columna como en token. Acentos y mayúsculas se ignoran via collation
     * `utf8mb4_unicode_ci`.
     */
    public function scopeSearchTokens($query, ?string $search)
    {
        $tokens = static::tokenizeSearch((string) $search);
        if (empty($tokens)) {
            return $query;
        }

        foreach ($tokens as $token) {
            $needle = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $token).'%';
            $phoneDigits = preg_replace('/\D+/', '', $token) ?? '';

            $query->where(function ($q) use ($needle, $phoneDigits) {
                $q->where('first_name', 'like', $needle)
                    ->orWhere('paternal_last_name', 'like', $needle)
                    ->orWhere('maternal_last_name', 'like', $needle)
                    ->orWhere('curp', 'like', $needle)
                    ->orWhere('email', 'like', $needle)
                    ->orWhere('public_id', 'like', $needle);

                if (strlen($phoneDigits) >= 3) {
                    $phoneNeedle = '%'.$phoneDigits.'%';
                    $q->orWhereRaw(
                        "REGEXP_REPLACE(COALESCE(mobile_phone, ''), '[^0-9]', '') LIKE ?",
                        [$phoneNeedle]
                    )->orWhereRaw(
                        "REGEXP_REPLACE(COALESCE(home_phone, ''), '[^0-9]', '') LIKE ?",
                        [$phoneNeedle]
                    );
                }
            });
        }

        return $query;
    }

    /**
     * Tokeniza un string de búsqueda: trim, split por espacios, descarta tokens <2 chars.
     */
    public static function tokenizeSearch(string $search): array
    {
        $search = trim($search);
        if ($search === '') {
            return [];
        }

        $parts = preg_split('/\s+/u', $search) ?: [];

        return array_values(array_filter(
            $parts,
            fn ($t) => mb_strlen((string) $t, 'UTF-8') >= 2
        ));
    }
}

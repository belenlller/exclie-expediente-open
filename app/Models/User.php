<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Casts\EncryptedWithPlaintextFallback;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Cashier\Billable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use Billable, HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /** Horario de consultorio por defecto cuando el médico no lo ha configurado. */
    public const OFFICE_HOURS_DEFAULT_START = '07:00:00';

    public const OFFICE_HOURS_DEFAULT_END = '21:00:00';

    /** Perfil elegido al darse de alta (users.account_type). */
    public const ACCOUNT_DOCTOR = 'doctor';

    public const ACCOUNT_PATIENT = 'patient';

    /** Roles con acceso al entorno clínico (para distinguir al paciente "puro"). */
    public const CLINICAL_ROLES = ['Super Admin', 'Administrador', 'Médico', 'Medico', 'Asistente', 'Enfermería', 'Enfermeria', 'Recepción', 'Recepcion'];

    /** Roles para los que es el alta inicial de médico (cédula, especialidad, institución). */
    public const DOCTOR_ONBOARDING_ROLES = ['Médico', 'Medico', 'Super Admin'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'professional_title',
        'first_name',
        'last_name_paternal',
        'last_name_maternal',
        'email',
        'password',
        'password_changed_at',
        'ui_version',
        // 'is_admin' removido de fillable por seguridad — asignar explícitamente
        'current_organization_id',
        'assigned_doctor_user_id',
        // Professional fields
        'rfc',
        'curp', // CURPPRESTADOR del export SINBA (M-005); curp_verified_at NO es fillable
        'professional_license',
        'specialty_license',
        'specialty',
        'active_specialties',
        'default_specialty_code',
        'institution',
        // Horario de consultorio (hora local) — define el rango visible de la agenda
        'office_hours_start',
        'office_hours_end',
        // Contact and location
        'consultory_address',
        'consultory_phone',
        'mobile_phone',
        // Banking information
        'bank_name',
        'clabe',
        // Branding
        'logo_path',
        'signature_path',
        // Legal/Administrative fields for insurance reports
        'ssa_registry',
        'university',
        'professional_statement',
        'is_active',
        'preferred_language',
        'preferred_region',
        'is_onboarding_complete',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        // Tokens OAuth de Google: nunca deben viajar al frontend (Inertia
        // serializa al User en varias props, p. ej. el onboarding).
        'google_token',
        'google_refresh_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
            'is_onboarding_complete' => 'boolean',
            'active_specialties' => 'array',
            // Tokens OAuth de Google cifrados en reposo (SGSI A.8.24). El cast
            // tolera las filas viejas en claro; ver EncryptedWithPlaintextFallback.
            'google_token' => EncryptedWithPlaintextFallback::class,
            'google_refresh_token' => EncryptedWithPlaintextFallback::class,
            'google_token_expires_at' => 'datetime',
            'google_calendar_enabled' => 'boolean',
            'privacy_accepted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsToMany<Organization>
     */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)
            ->withPivot(['role'])
            ->withTimestamps();
    }

    /**
     * Pertenencia real a un establecimiento: la fila en organization_user, la misma que pide la compuerta
     * access-clinical (AppServiceProvider). El establecimiento «actual» solo no basta: el paciente con cuenta lo
     * tiene apuntando a su expediente personal sin ser miembro de nada.
     */
    public function belongsToOrganization(int $organizationId): bool
    {
        if ($organizationId <= 0) {
            return false;
        }

        return $this->organizations()->whereKey($organizationId)->exists();
    }

    public function currentOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'current_organization_id');
    }

    public function assignedDoctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_doctor_user_id');
    }

    public function assignedTeamMembers(): HasMany
    {
        return $this->hasMany(User::class, 'assigned_doctor_user_id');
    }

    /**
     * @return HasMany<UserPinnedPatient>
     */
    public function pinnedPatients(): HasMany
    {
        return $this->hasMany(UserPinnedPatient::class);
    }

    /**
     * Patients this doctor has access to (collaborative care model).
     * Many-to-many relationship through doctor_patient pivot table.
     *
     * @return BelongsToMany<Patient>
     */
    public function patients(): BelongsToMany
    {
        return $this->belongsToMany(Patient::class, 'doctor_patient')
            ->withPivot(['role', 'permissions', 'access_granted_at', 'access_expires_at', 'notes'])
            ->withTimestamps();
    }

    /**
     * Patients where this user is the primary owner/responsible doctor.
     *
     * @return BelongsToMany<Patient>
     */
    public function ownedPatients(): BelongsToMany
    {
        return $this->patients()->wherePivot('role', 'owner');
    }

    /**
     * Patients where this user has guest access.
     *
     * @return BelongsToMany<Patient>
     */
    public function guestPatients(): BelongsToMany
    {
        return $this->patients()->wherePivot('role', 'guest');
    }

    /**
     * Patient records owned by this user account (1 user → N patient records,
     * uno por organización donde fue atendido). FK directa patients.user_id.
     *
     * @return HasMany<Patient>
     */
    public function patientRecords(): HasMany
    {
        return $this->hasMany(Patient::class, 'user_id');
    }

    /**
     * Horario de consultorio (hora local) que define el rango visible de la agenda.
     * Devuelve siempre 'HH:MM:SS'; cae al default histórico 07:00–21:00 si el
     * médico no lo ha configurado en su perfil.
     */
    public function officeHoursRange(): array
    {
        $normalize = function (?string $value, string $fallback): string {
            if (! $value) {
                return $fallback;
            }

            // La columna es TIME ('08:00:00'), pero toleramos 'HH:MM' por si el
            // front manda el valor corto.
            return strlen($value) === 5 ? $value.':00' : $value;
        };

        $start = $normalize($this->office_hours_start, self::OFFICE_HOURS_DEFAULT_START);
        $end = $normalize($this->office_hours_end, self::OFFICE_HOURS_DEFAULT_END);

        // Rango invertido o vacío → default, para no dejar la agenda en blanco.
        if ($start >= $end) {
            return [
                'start' => self::OFFICE_HOURS_DEFAULT_START,
                'end' => self::OFFICE_HOURS_DEFAULT_END,
            ];
        }

        return ['start' => $start, 'end' => $end];
    }

    /**
     * Returns the primary Patient record for this user. If $organizationId
     * is given, returns the record for that org (or null). Otherwise returns
     * the first record by id ASC, or null.
     */
    /**
     * Paciente "puro": tiene rol Paciente y ningún rol clínico. No debe entrar
     * al entorno clínico aunque sea miembro de una organización (p. ej. el
     * paciente del sandbox demo o uno invitado por su médico).
     */
    public function isPatientOnly(): bool
    {
        return $this->hasRole('Paciente') && ! $this->hasAnyRole(self::CLINICAL_ROLES);
    }

    /**
     * ¿La cuenta ya tiene un rol que no es de médico (Asistente, Enfermería, Recepción, Administrador, Paciente...)?
     * Entonces el alta inicial de médico no le toca: antes la mandaba ahí el middleware y al terminarla le asignaba el
     * rol Médico. Una cuenta sin ningún rol sigue yendo al alta, como antes.
     */
    public function skipsDoctorOnboarding(): bool
    {
        return $this->getRoleNames()->isNotEmpty() && ! $this->hasAnyRole(self::DOCTOR_ONBOARDING_ROLES);
    }

    /**
     * Paciente que se registró solo (account_type=patient) y todavía no tiene
     * expediente: el primer paso del cuestionario de entrada lo crea.
     * Los pacientes invitados por su médico ya tienen expediente y no aplican.
     */
    public function needsSelfIntakeRecord(): bool
    {
        return $this->account_type === self::ACCOUNT_PATIENT
            && $this->isPatientOnly()
            && ! $this->patientRecords()->exists();
    }

    public function primaryPatientRecord(?int $organizationId = null): ?Patient
    {
        $query = $this->patientRecords();

        if ($organizationId !== null) {
            return $query->where('organization_id', $organizationId)->first();
        }

        return $query->orderBy('id')->first();
    }

    /**
     * Check if user has access to a specific patient.
     */
    public function hasAccessToPatient(Patient $patient): bool
    {
        return $this->patients()
            ->where('patients.id', $patient->id)
            ->where(function ($query) {
                $query->whereNull('doctor_patient.access_expires_at')
                    ->orWhere('doctor_patient.access_expires_at', '>', now());
            })
            ->exists();
    }

    /**
     * Check if user is the owner of a specific patient.
     */
    public function isOwnerOfPatient(Patient $patient): bool
    {
        return $this->patients()
            ->where('patients.id', $patient->id)
            ->wherePivot('role', 'owner')
            ->exists();
    }

    public function doctor(): HasOne
    {
        return $this->hasOne(Doctor::class, 'user_id');
    }

    public function medicalClient(): HasOne
    {
        return $this->hasOne(MedicalClient::class);
    }

    public function customization(): HasOne
    {
        return $this->hasOne(UserCustomization::class);
    }

    public function aiWallet(): HasOne
    {
        return $this->hasOne(AiWallet::class);
    }

    public function aiUsageLogs(): HasMany
    {
        return $this->hasMany(AiUsageLog::class);
    }

    /**
     * Check if user has a specific specialty activated.
     */
    public function hasSpecialty(string $code): bool
    {
        return in_array($code, $this->activeSpecialties(), true);
    }

    /**
     * Get active specialties array with a safe fallback.
     */
    public function activeSpecialties(): array
    {
        return is_array($this->active_specialties) ? $this->active_specialties : [];
    }

    /**
     * Criterio ÚNICO de habilitación del módulo de dermatomas.
     *
     * Antes había dos y se contradecían: la consulta usaba el permiso Spatie
     * `dermatomas` y el expediente la especialidad activa `dermatomes`, así que
     * un médico podía ver el tab en un sitio y no en el otro. Gana la
     * especialidad, que es la que el propio médico activa en Configuración y el
     * mismo mecanismo que usan cuestionarios y nutrición. El permiso Spatie
     * queda deprecado (no se borra: en prod no se borran permisos).
     */
    public function canUseDermatomes(): bool
    {
        return $this->hasRole('Super Admin') || $this->hasSpecialty('dermatomes');
    }

    /**
     * Scope: búsqueda por tokens contra nombre, correo y usuario heredado (mismo criterio que
     * Patient::scopeSearchTokens: AND entre tokens, OR entre campos, tokens <2 se descartan,
     * comodines de LIKE escapados). Lo usa «Consultas avanzadas», que lo llamaba sin existir.
     */
    public function scopeSearchTokens($query, ?string $search)
    {
        foreach (Patient::tokenizeSearch((string) $search) as $token) {
            $needle = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $token).'%';
            $query->where(function ($q) use ($needle) {
                $q->where('name', 'like', $needle)
                    ->orWhere('email', 'like', $needle)
                    ->orWhere('legacy_username', 'like', $needle);
            });
        }

        return $query;
    }
}

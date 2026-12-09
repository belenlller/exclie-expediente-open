<?php

namespace App\Models;

use App\Models\Concerns\HasDoctorPatientScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Appointment extends Model
{
    use HasDoctorPatientScope;
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'doctor_id',
        'patient_id',
        'consultation_id',
        'appointment_type_id',
        'patient_name',
        'title',
        'start',
        'end',
        'status',
        'is_in_office',
        'arrived_at',
        'notes',
        'color',
        'phone',
        'phone2',
        'referred_by',
        'cargo',
        'is_telemedicine',
        'google_meet_link',
        'google_event_id',
        'cancellation_reason',
        'canceled_at',
        'canceled_by_user_id',
        'reminder_sent_at',
        'whatsapp_reminded_at',
        'whatsapp_reminded_by',
        'auto_closed_at',
    ];

    protected $casts = [
        'start' => 'datetime',
        'end' => 'datetime',
        'arrived_at' => 'datetime',
        'canceled_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
        'whatsapp_reminded_at' => 'datetime',
        'auto_closed_at' => 'datetime',
        'is_in_office' => 'boolean',
        'is_telemedicine' => 'boolean',
    ];

    /**
     * Status constants for easy reference
     */
    const STATUS_SCHEDULED = 'scheduled';

    const STATUS_CONFIRMED = 'confirmed';

    const STATUS_WAITING = 'waiting';

    const STATUS_IN_CONSULTATION = 'in_consultation';

    const STATUS_FINISHED = 'finished';

    const STATUS_CANCELED = 'canceled';

    const STATUS_NO_SHOW = 'no_show';

    /**
     * Estado que dejó la importación legacy v1 (citas históricas).
     * Equivale a "finalizada"; las citas nuevas usan STATUS_FINISHED.
     */
    const STATUS_COMPLETED_LEGACY = 'completed';

    /** Estados "abiertos": la cita aún no se resolvió (ni atendida, ni cancelada, ni falta). */
    const OPEN_STATUSES = [
        self::STATUS_SCHEDULED,
        self::STATUS_CONFIRMED,
        self::STATUS_WAITING,
        self::STATUS_IN_CONSULTATION,
    ];

    protected static function booted(): void
    {
        // Si la cita se reagenda, el recordatorio enviado ya no aplica: se
        // limpia para que el comando (o recepción) recuerde la NUEVA fecha.
        static::updating(function (self $appointment): void {
            if ($appointment->isDirty('start') && $appointment->getOriginal('start') !== null) {
                if (! $appointment->isDirty('reminder_sent_at')) {
                    $appointment->reminder_sent_at = null;
                }
                if (! $appointment->isDirty('whatsapp_reminded_at')) {
                    $appointment->whatsapp_reminded_at = null;
                    $appointment->whatsapp_reminded_by = null;
                }
            }
        });
    }

    /**
     * Get the doctor/user assigned to this appointment
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Alias for user relationship (more semantic)
     */
    public function doctor(): BelongsTo
    {
        return $this->user();
    }

    /**
     * Get the patient for this appointment (nullable)
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * Perfil Doctor real de la cita (`doctor_id` → doctors). Ojo: `doctor()` es
     * alias histórico de `user()` y devuelve el User que agendó.
     */
    public function doctorProfile(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id');
    }

    public function canceledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'canceled_by_user_id');
    }

    /**
     * Get the appointment type
     */
    public function appointmentType(): BelongsTo
    {
        return $this->belongsTo(AppointmentType::class);
    }

    /**
     * Get the consultation for this appointment (nullable)
     */
    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    /**
     * Scope to filter appointments by date range.
     *
     * ⚠️ Normaliza SIEMPRE a UTC antes de comparar. FullCalendar manda el rango
     * como ISO-8601 con offset (`2026-07-24T00:00:00-06:00`) y MariaDB NO soporta
     * offsets en literales datetime: los trunca con warning 1292 y lee
     * `2026-07-24 00:00:00` a secas. Como la columna `start` está en UTC, eso
     * desplazaba la ventana 6 horas y hacía DESAPARECER de la agenda toda cita
     * posterior a las 18:00 hora local (bug reportado 2026-07-15).
     */
    public function scopeDateRange($query, $start, $end)
    {
        $start = Carbon::parse($start)->utc()->format('Y-m-d H:i:s');
        $end = Carbon::parse($end)->utc()->format('Y-m-d H:i:s');

        return $query->where(function ($q) use ($start, $end) {
            $q->whereBetween('start', [$start, $end])
                ->orWhereBetween('end', [$start, $end])
                ->orWhere(function ($q2) use ($start, $end) {
                    $q2->where('start', '<=', $start)
                        ->where('end', '>=', $end);
                });
        });
    }

    /**
     * Scope to filter by doctor/user.
     *
     * Devuelve las citas donde el usuario aparece como creador (user_id) o
     * donde el médico (doctor_id) corresponde a un Doctor del usuario.
     * Cubre el caso legacy: agendas v1 con `usuariox_id` = recepción y
     * `doctor_id` = médico real.
     */
    public function scopeForDoctor($query, $userId)
    {
        $doctorIds = Doctor::query()
            ->where('user_id', $userId)
            ->pluck('id')
            ->all();

        return $query->where(function ($q) use ($userId, $doctorIds) {
            $q->where('user_id', $userId);
            if (! empty($doctorIds)) {
                $q->orWhereIn('doctor_id', $doctorIds);
            }
        });
    }

    /**
     * Citas de las agendas que el usuario puede ver/administrar.
     *
     * Recepción / Asistente / Enfermería ven la agenda del/los médico(s) a
     * quienes asisten (doctor_team_members). Médico ve la propia.
     * Super Admin / Administrador: toda su organización.
     */
    public function scopeVisibleInAgendaOf($query, User $user)
    {
        $isAdminLike = $user->hasAnyRole(['Super Admin', 'Administrador']);

        if ($isAdminLike && $user->currentOrganization) {
            $orgUserIds = $user->currentOrganization->users()->pluck('users.id')->toArray();

            $query->whereIn('appointments.user_id', $orgUserIds);

            return $this->limitToPolicyEstablishment($query, $user);
        }

        $teamPrincipals = \DB::table('doctor_team_members')
            ->where('member_user_id', $user->id)
            ->where('status', 'active')
            ->whereNull('removed_at')
            ->pluck('principal_user_id')
            ->all();
        $authorizedUserIds = array_values(array_unique(array_merge([(int) $user->id], $teamPrincipals)));
        $authorizedDoctorIds = Doctor::query()
            ->whereIn('user_id', $authorizedUserIds)
            ->pluck('id')
            ->all();

        $query->where(function ($q) use ($authorizedUserIds, $authorizedDoctorIds) {
            $q->whereIn('appointments.user_id', $authorizedUserIds);
            if (! empty($authorizedDoctorIds)) {
                $q->orWhereIn('appointments.doctor_id', $authorizedDoctorIds);
            }
        });

        return $this->limitToPolicyEstablishment($query, $user);
    }

    /**
     * La agenda no lista lo que AppointmentPolicy niega al abrir: para
     * Administrador, Asistente, Recepción y Enfermería, una cita que no crearon ni atienden solo aparece si es de su
     * establecimiento actual, con la misma regla que AppointmentPolicy::isInCurrentOrganization (paciente; sin paciente,
     * médico; sin ninguno, que el creador pertenezca). Super Admin y los médicos quedan como estaban.
     */
    private function limitToPolicyEstablishment($query, User $user)
    {
        if ($user->hasRole('Super Admin') || ! $user->hasAnyRole([
            'Administrador', 'Asistente', 'Recepción', 'Recepcion', 'Enfermería', 'Enfermeria',
        ])) {
            return $query;
        }

        $orgId = (int) $user->current_organization_id;
        if ($orgId > 0 && ! $user->belongsToOrganization($orgId)) {
            $orgId = 0;
        }
        $ownDoctorIds = Doctor::query()->where('user_id', $user->id)->pluck('id')->all();

        return $query->where(function ($q) use ($user, $orgId, $ownDoctorIds) {
            $q->where('appointments.user_id', $user->id);
            if (! empty($ownDoctorIds)) {
                $q->orWhereIn('appointments.doctor_id', $ownDoctorIds);
            }
            if ($orgId <= 0) {
                return;
            }
            $q->orWhere(function ($w) use ($orgId) {
                $w->whereNotNull('appointments.patient_id')
                  ->whereExists(fn ($e) => $e->selectRaw('1')->from('patients')
                      ->whereColumn('patients.id', 'appointments.patient_id')
                      ->where('patients.organization_id', $orgId));
            })->orWhere(function ($w) use ($orgId) {
                $w->whereNull('appointments.patient_id')
                  ->whereNotNull('appointments.doctor_id')
                  ->whereExists(fn ($e) => $e->selectRaw('1')->from('doctors')
                      ->whereColumn('doctors.id', 'appointments.doctor_id')
                      ->where('doctors.organization_id', $orgId));
            })->orWhere(function ($w) use ($orgId) {
                $w->whereNull('appointments.patient_id')
                  ->whereNull('appointments.doctor_id')
                  ->whereExists(fn ($e) => $e->selectRaw('1')->from('organization_user')
                      ->whereColumn('organization_user.user_id', 'appointments.user_id')
                      ->where('organization_user.organization_id', $orgId));
            });
        });
    }

    /**
     * Scope to filter by status
     */
    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Check if appointment overlaps with another appointment
     */
    public function hasOverlap($start, $end, $userId, $excludeId = null)
    {
        $query = static::where('user_id', $userId)
            ->where('status', '!=', self::STATUS_CANCELED)
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('start', [$start, $end])
                    ->orWhereBetween('end', [$start, $end])
                    ->orWhere(function ($q2) use ($start, $end) {
                        $q2->where('start', '<=', $start)
                            ->where('end', '>=', $end);
                    });
            });

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->exists();
    }

    /**
     * Get display name for the patient
     */
    public function getPatientDisplayNameAttribute(): string
    {
        if ($this->patient) {
            return trim($this->patient->first_name.' '.
                       $this->patient->paternal_last_name.' '.
                       $this->patient->maternal_last_name);
        }

        return $this->patient_name;
    }

    /**
     * Get status label in Spanish
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_SCHEDULED => 'Agendada',
            self::STATUS_CONFIRMED => 'Confirmada',
            self::STATUS_WAITING => 'En Sala de Espera',
            self::STATUS_IN_CONSULTATION => 'En Consulta',
            self::STATUS_FINISHED, self::STATUS_COMPLETED_LEGACY => 'Finalizada',
            self::STATUS_CANCELED => 'Cancelada',
            self::STATUS_NO_SHOW => 'No se presentó',
            default => 'Desconocido',
        };
    }

    /**
     * Format for FullCalendar
     */
    public function toFullCalendarEvent(): array
    {
        // Use appointment type color if available, otherwise use custom color
        $color = $this->color ?? $this->appointmentType?->color ?? '#3788d8';
        $tz = orgTimezone();

        // Construye título evitando repetir el nombre del paciente.
        // En migración legacy, `title` y `patient_name` quedaron iguales
        // (ambos = nombre del paciente), lo que producía "Juan Pérez - Juan Pérez".
        $patientName = trim((string) $this->patient_display_name);
        $rawTitle = trim((string) ($this->title ?? ''));
        $typeName = trim((string) ($this->appointmentType?->name ?? ''));

        if ($rawTitle !== '' && strcasecmp($rawTitle, $patientName) !== 0) {
            // Título distinto del paciente (ej. "2500. Holter", "Cirugía") → muestra ambos
            $finalTitle = $rawTitle.($patientName !== '' ? ' - '.$patientName : '');
        } elseif ($typeName !== '' && $patientName !== '') {
            // Tipo de cita + nombre paciente
            $finalTitle = $typeName.' - '.$patientName;
        } elseif ($patientName !== '') {
            $finalTitle = $patientName;
        } else {
            $finalTitle = $typeName !== '' ? $typeName : 'Cita';
        }

        return [
            'id' => $this->id,
            'title' => $finalTitle,
            'start' => $this->start->timezone($tz)->toIso8601String(),
            'end' => $this->end->timezone($tz)->toIso8601String(),
            'backgroundColor' => $color,
            'borderColor' => $color,
            'extendedProps' => [
                'appointment_type_id' => $this->appointment_type_id,
                'appointment_type_name' => $this->appointmentType?->name,
                'patient_id' => $this->patient_id,
                'patient_name' => $this->patient_display_name,
                'status' => $this->status,
                'status_label' => $this->status_label,
                'is_in_office' => $this->is_in_office,
                'arrived_at' => optional($this->arrived_at)->toIso8601String(),
                'notes' => $this->notes,
                'phone' => $this->phone,
                'phone2' => $this->phone2,
                'referred_by' => $this->referred_by,
                'cargo' => $this->cargo,
                'user_id' => $this->user_id,
                'is_telemedicine' => $this->is_telemedicine,
                'google_meet_link' => $this->google_meet_link,
                'google_event_id' => $this->google_event_id,
                'consultation_id' => $this->consultation_id,
                'cancellation_reason' => $this->cancellation_reason,
                'reminder_sent_at' => optional($this->reminder_sent_at)->toIso8601String(),
                'whatsapp_reminded_at' => optional($this->whatsapp_reminded_at)->toIso8601String(),
                'auto_closed' => $this->auto_closed_at !== null,
                'appointment_duration' => $this->appointmentType?->duration,
                'patient_curp' => $this->patient?->curp,
                'patient_birth_date' => optional($this->patient?->birth_date)->format('Y-m-d'),
                'patient_mobile_phone' => $this->patient?->mobile_phone,
                'patient_home_phone' => $this->patient?->home_phone,
                'patient_referred_by' => $this->patient?->referred_by,
            ],
        ];
    }
}

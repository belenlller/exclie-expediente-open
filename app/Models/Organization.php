<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Organization extends Model
{
    use HasFactory;

    /** Organización clínica normal (consultorio, hospital, equipo). */
    public const KIND_CLINIC = 'clinic';

    /**
     * Expediente personal de un paciente que se registró solo. Aislada: sin
     * miembros clínicos, ningún médico ve al paciente hasta que él lo comparta
     * o el médico lo invite.
     */
    public const KIND_PATIENT_PERSONAL = 'patient_personal';

    protected $fillable = [
        'kind',
        'name',
        'slug',
        'status',
        'timezone',
        'business_name',
        'rfc',
        'clues',
        'address',
        'logo_path',
        'diets_enabled',
        'appointment_reminders_enabled',
    ];

    protected function casts(): array
    {
        return [
            'diets_enabled' => 'boolean',
            'appointment_reminders_enabled' => 'boolean',
            // SettingsDietController::index la lee con toIso8601String().
            'smae_premium_requested_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsToMany<User>
     */
    public function isPatientPersonal(): bool
    {
        return $this->kind === self::KIND_PATIENT_PERSONAL;
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot(['role'])
            ->withTimestamps();
    }
}

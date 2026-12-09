<?php

namespace App\Domain\Identity\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class CreateUserAction
{
    private const TEAM_ROLES = ['Asistente', 'Enfermería'];

    private const MEDICO_ROLES = ['Médico', 'Medico'];

    public function execute(array $validated, User $creator): User
    {
        $orgId = $creator->current_organization_id;
        $roleName = trim((string) ($validated['role'] ?? ''));
        $needsDoctorAssignment = in_array($roleName, self::TEAM_ROLES, true);

        // Auto-asignar al médico creador si aplica.
        if ($needsDoctorAssignment && $this->isMedico($creator)) {
            $validated['assigned_doctor_user_id'] = $creator->id;
        }

        // Validar que roles de equipo tengan médico responsable.
        if ($needsDoctorAssignment && empty($validated['assigned_doctor_user_id'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'assigned_doctor_user_id' => 'Debes seleccionar el médico responsable para este usuario.',
            ]);
        }

        // Validar que el médico asignado sea válido.
        if (! empty($validated['assigned_doctor_user_id'])) {
            $isValidDoctor = User::query()
                ->whereKey($validated['assigned_doctor_user_id'])
                ->when($orgId, fn ($q) => $q->where('current_organization_id', $orgId))
                ->whereHas('roles', fn ($q) => $q->whereIn('name', self::MEDICO_ROLES))
                ->exists();

            if (! $isValidDoctor) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'assigned_doctor_user_id' => 'El médico responsable seleccionado no es válido para esta organización.',
                ]);
            }
        }

        return DB::transaction(function () use ($validated, $orgId) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'current_organization_id' => $orgId,
                'assigned_doctor_user_id' => $validated['assigned_doctor_user_id'] ?? null,
            ]);

            // email_verified_at no es fillable: con create() se descartaba en
            // silencio en PROD y el usuario quedaba bloqueado por 'verified'.
            // El alta inicial (cédula, especialidad) es solo del médico: el personal creado aquí con otro rol nace con
            // ella completa. Si naciera pendiente, el middleware lo mandaría al alta y al terminarla quedaría como Médico,
            // con los permisos clínicos de ese rol.
            $user->forceFill([
                'email_verified_at' => now(),
                'is_onboarding_complete' => ! in_array($validated['role'], User::DOCTOR_ONBOARDING_ROLES, true),
            ])->save();

            $user->assignRole($validated['role']);

            if ($orgId) {
                $user->organizations()->syncWithoutDetaching([
                    $orgId => ['role' => 'member'],
                ]);
            }

            return $user;
        }, attempts: 3);
    }

    private function isMedico(User $user): bool
    {
        return (bool) $user->hasAnyRole(self::MEDICO_ROLES);
    }
}

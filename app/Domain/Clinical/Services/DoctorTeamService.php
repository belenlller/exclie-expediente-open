<?php

namespace App\Domain\Clinical\Services;

use App\Models\DoctorTeamMember;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DoctorTeamService
{
    public const MEMBER_NOT_FOUND = 'No encontramos a un médico con ese correo en tu establecimiento.';

    /**
     * Agrega un miembro al equipo del médico principal y otorga acceso
     * de invitado a todos sus pacientes.
     *
     * @throws ValidationException si no pertenecen los dos al establecimiento actual del principal (H2, 2026-11-28)
     */
    public function addMember(User $principal, User $member): DoctorTeamMember
    {
        $orgId = (int) ($principal->current_organization_id ?? 0);
        if (! $principal->belongsToOrganization($orgId) || ! $member->belongsToOrganization($orgId)) {
            throw ValidationException::withMessages(['email' => self::MEMBER_NOT_FOUND]);
        }

        return DB::transaction(function () use ($principal, $member) {
            $teamMember = DoctorTeamMember::create([
                'organization_id'      => $principal->current_organization_id ?? $principal->currentOrganization?->id,
                'principal_user_id'    => $principal->id,
                'member_user_id'       => $member->id,
                'status'               => 'active',
                'created_by_user_id'   => auth()->id(),
            ]);

            // Solo pacientes de establecimientos a los que el miembro pertenece (H2): el principal puede tener
            // pacientes en varios establecimientos.
            $patients = Patient::whereHas('doctors', function ($q) use ($principal) {
                $q->where('users.id', $principal->id)
                  ->where('doctor_patient.role', 'owner');
            })->whereIn('organization_id', $member->organizations()->pluck('organizations.id'))->get();

            foreach ($patients as $patient) {
                $patient->grantAccessTo(
                    $member,
                    'guest',
                    ['view_all_consultations' => true],
                    'Acceso otorgado por equipo médico',
                    $principal->id,
                );
            }

            return $teamMember;
        }, attempts: 3);
    }

    /**
     * Elimina un miembro del equipo y revoca su acceso de invitado
     * a todos los pacientes del principal.
     */
    public function removeMember(User $principal, User $member): void
    {
        DB::transaction(function () use ($principal, $member) {
            DoctorTeamMember::where('principal_user_id', $principal->id)
                ->where('member_user_id', $member->id)
                ->where('status', 'active')
                ->update([
                    'status'               => 'removed',
                    'removed_at'           => now(),
                    'removed_by_user_id'   => auth()->id(),
                ]);

            $patients = Patient::whereHas('doctors', function ($q) use ($principal) {
                $q->where('users.id', $principal->id)
                  ->where('doctor_patient.role', 'owner');
            })->get();

            foreach ($patients as $patient) {
                $guestPivot = $patient->doctors()
                    ->where('users.id', $member->id)
                    ->wherePivot('role', 'guest')
                    ->first();

                if (! $guestPivot) {
                    continue;
                }

                $patient->doctors()->updateExistingPivot($member->id, [
                    'role'        => 'self_only',
                    'permissions' => json_encode(['view_all_consultations' => false]),
                ]);

                DB::table('patient_access_logs')->insert([
                    'patient_id'        => $patient->id,
                    'doctor_user_id'    => $member->id,
                    'action_by_user_id' => auth()->id(),
                    'action'            => 'role_changed',
                    'role'              => 'self_only',
                    'notes'             => 'Acceso reducido por salida del equipo médico',
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ]);
            }
        }, attempts: 3);
    }

    /**
     * Retorna los miembros activos del equipo del médico principal.
     */
    public function getActiveMembers(User $principal): Collection
    {
        return DoctorTeamMember::active()
            ->forPrincipal($principal->id)
            ->with('member')
            ->get();
    }
}

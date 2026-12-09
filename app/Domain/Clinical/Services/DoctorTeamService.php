<?php

namespace App\Domain\Clinical\Services;

use App\Models\DoctorTeamMember;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DoctorTeamService
{
    public const MEMBER_NOT_FOUND = 'No encontramos a un médico con ese correo en tu establecimiento.';

    public const ALREADY_INVITED = 'Ya invitaste a este médico; falta que acepte desde «Mi Equipo».';

    public const INVITATION_GONE = 'Esta invitación ya no está disponible.';

    /**
     * Invita a un médico al equipo del principal. La invitación queda pendiente y no da acceso a nada: antes el
     * vínculo nacía activo sin que el invitado supiera, él veía los pacientes del principal y, cada vez que abría
     * a un paciente suyo, el principal quedaba como dueño de ese paciente. El acceso llega cuando el invitado acepta
     * (acceptInvitation).
     *
     * @throws ValidationException si no pertenecen los dos al establecimiento actual del principal (H2, 2026-11-28)
     */
    public function addMember(User $principal, User $member): DoctorTeamMember
    {
        $orgId = (int) ($principal->current_organization_id ?? 0);
        if (! $principal->belongsToOrganization($orgId) || ! $member->belongsToOrganization($orgId)) {
            throw ValidationException::withMessages(['email' => self::MEMBER_NOT_FOUND]);
        }

        try {
            return $this->createOrReuseInvitation($principal, $member, $orgId);
        } catch (UniqueConstraintViolationException) {
            // Dos invitaciones a la misma persona al mismo tiempo: las dos ven que no hay fila e insertan, y la segunda
            // choca con uq_doctor_team_principal_member. Antes salía como 500; es la misma invitación repetida.
            throw ValidationException::withMessages(['email' => self::ALREADY_INVITED]);
        }
    }

    private function createOrReuseInvitation(User $principal, User $member, int $orgId): DoctorTeamMember
    {
        return DB::transaction(function () use ($principal, $member, $orgId) {
            // La tabla admite una sola fila por pareja (uq_doctor_team_principal_member): una baja o un rechazo
            // anterior se reutiliza como invitación nueva en vez de chocar con el índice.
            $row = DoctorTeamMember::where('principal_user_id', $principal->id)
                ->where('member_user_id', $member->id)
                ->lockForUpdate()
                ->first();

            if ($row && $row->status === DoctorTeamMember::STATUS_PENDING && $row->removed_at === null) {
                throw ValidationException::withMessages(['email' => self::ALREADY_INVITED]);
            }
            if ($row && $row->status === DoctorTeamMember::STATUS_ACTIVE && $row->removed_at === null) {
                throw ValidationException::withMessages(['email' => 'Este médico ya es miembro de tu equipo']);
            }

            $values = [
                'organization_id'    => $orgId,
                'status'             => DoctorTeamMember::STATUS_PENDING,
                'removed_at'         => null,
                'removed_by_user_id' => null,
                'created_by_user_id' => auth()->id() ?? $principal->id,
            ];

            if ($row) {
                $row->forceFill($values)->save();
            } else {
                $row = DoctorTeamMember::create($values + [
                    'principal_user_id' => $principal->id,
                    'member_user_id'    => $member->id,
                ]);
            }

            $principalName = trim((string) $principal->name) ?: 'Un médico de tu establecimiento';
            DB::afterCommit(fn () => Message::create([
                'sender_id'   => $principal->id,
                'receiver_id' => $member->id,
                'subject'     => 'Invitación a un equipo médico',
                'body'        => "{$principalName} te invitó a su equipo médico. Si aceptas, verás a sus pacientes y "
                    .'quien te invitó quedará también a cargo de los pacientes que abras. Acepta o rechaza en «Mi Equipo».',
            ]));

            return $row;
        }, attempts: 3);
    }

    /**
     * El invitado acepta: el vínculo pasa a activo y recibe acceso de invitado a los pacientes del principal (lo que
     * antes pasaba al momento de invitar).
     *
     * @throws ValidationException si la invitación no es de este usuario, ya no está pendiente o alguno de los dos
     *                             dejó el establecimiento
     */
    public function acceptInvitation(User $member, DoctorTeamMember $invitation): DoctorTeamMember
    {
        return DB::transaction(function () use ($member, $invitation) {
            $row = $this->lockedPendingFor($member, $invitation);
            $principal = User::find($row->principal_user_id);
            $orgId = (int) $row->organization_id;

            if (! $principal || ! $principal->belongsToOrganization($orgId) || ! $member->belongsToOrganization($orgId)) {
                throw ValidationException::withMessages(['invitation' => self::INVITATION_GONE]);
            }

            $row->forceFill(['status' => DoctorTeamMember::STATUS_ACTIVE])->save();

            // Solo pacientes de establecimientos a los que el miembro pertenece (H2): el principal puede tener
            // pacientes en varios establecimientos.
            $owned = $this->ownedPatientIds($principal, $member->organizations()->pluck('organizations.id')->all());

            // Lo que el miembro ya tenga con esos pacientes se respeta: titular, no se toca; otra fila (invitada), solo
            // se sube view_all_consultations; sin fila, acceso de invitado. En bloque: un titular puede tener decenas
            // de miles de pacientes y una consulta por paciente dentro de la transacción agotaba el tiempo de espera y
            // deshacía todo.
            $existing = DB::table('doctor_patient')
                ->where('user_id', $member->id)
                ->whereIn('patient_id', $owned)
                ->lockForUpdate()
                ->get(['patient_id', 'role', 'permissions'])
                ->keyBy('patient_id');

            $now = now();
            $actorId = auth()->id() ?? $member->id;
            $rows = [];
            $logs = [];

            foreach ((clone $owned)->orderBy('dp.patient_id')->pluck('dp.patient_id') as $patientId) {
                $pivot = $existing->get($patientId);

                if ($pivot === null) {
                    $rows[] = $this->pivotRow((int) $patientId, $member->id, 'guest', ['view_all_consultations' => true],
                        'Acceso otorgado por equipo médico', $principal->id, $now);
                    $logs[] = $this->logRow((int) $patientId, $member->id, $principal->id, 'granted', 'guest',
                        'Acceso otorgado por equipo médico', $now);

                    continue;
                }

                if ($pivot->role === 'owner') {
                    continue;
                }

                $permissions = $this->decodePermissions($pivot->permissions);
                if (($permissions['view_all_consultations'] ?? false) === true) {
                    continue;
                }
                $permissions['view_all_consultations'] = true;

                $rows[] = $this->pivotRow((int) $patientId, $member->id, $pivot->role, $permissions, null, null, $now);
                $logs[] = $this->logRow((int) $patientId, $member->id, $actorId, 'permissions_updated', $pivot->role,
                    'Acceso ampliado al aceptar el equipo médico', $now);
            }

            $this->writeInBulk($rows, $logs);

            return $row;
        }, attempts: 3);
    }

    /** El invitado rechaza: no se otorga nada y el principal puede volver a invitarlo después. */
    public function declineInvitation(User $member, DoctorTeamMember $invitation): void
    {
        DB::transaction(function () use ($member, $invitation) {
            $this->lockedPendingFor($member, $invitation)->forceFill([
                'status'             => DoctorTeamMember::STATUS_DECLINED,
                'removed_at'         => now(),
                'removed_by_user_id' => $member->id,
            ])->save();
        }, attempts: 3);
    }

    /**
     * Saca a un miembro del equipo (o cancela su invitación pendiente) y le quita la vista de las consultas que no
     * escribió en los pacientes del principal.
     *
     * Antes la pivote se cambiaba a role = 'self_only', que no está en el ENUM de doctor_patient.role; en modo
     * estricto el UPDATE fallaba, la transacción se revertía y el miembro se quedaba en el equipo con todo su acceso.
     * Ahora el rol se queda en 'guest' y lo que cambia es permissions.view_all_consultations = false, que
     * ConsultationPolicy::view, el expediente y el Residente ya respetan (solo ve las consultas que él escribió). Así
     * no hace falta cambiar el ENUM.
     */
    public function removeMember(User $principal, User $member): void
    {
        DB::transaction(function () use ($principal, $member) {
            $row = DoctorTeamMember::where('principal_user_id', $principal->id)
                ->where('member_user_id', $member->id)
                ->whereIn('status', [DoctorTeamMember::STATUS_ACTIVE, DoctorTeamMember::STATUS_PENDING])
                ->whereNull('removed_at')
                ->lockForUpdate()
                ->first();

            if (! $row) {
                return;
            }

            $wasActive = $row->status === DoctorTeamMember::STATUS_ACTIVE;

            $row->forceFill([
                'status'             => DoctorTeamMember::STATUS_REMOVED,
                'removed_at'         => now(),
                'removed_by_user_id' => auth()->id(),
            ])->save();

            // Una invitación que nunca se aceptó no dio acceso: no hay nada que reducir.
            if (! $wasActive) {
                return;
            }

            // En bloque: una lectura con bloqueo y escrituras por lotes, sin importar cuántos pacientes tenga el
            // principal.
            $guestRows = DB::table('doctor_patient')
                ->where('user_id', $member->id)
                ->where('role', 'guest')
                ->whereIn('patient_id', $this->ownedPatientIds($principal))
                ->lockForUpdate()
                ->orderBy('patient_id')
                ->get(['patient_id', 'permissions']);

            $now = now();
            $actorId = auth()->id() ?? $principal->id;
            $rows = [];
            $logs = [];

            foreach ($guestRows as $pivot) {
                $permissions = $this->decodePermissions($pivot->permissions);
                $permissions['view_all_consultations'] = false;
                unset($permissions['pending_view_all_consultations']);

                $rows[] = $this->pivotRow((int) $pivot->patient_id, $member->id, 'guest', $permissions, null, null, $now);
                $logs[] = $this->logRow((int) $pivot->patient_id, $member->id, $actorId, 'permissions_updated', 'guest',
                    'Acceso reducido por salida del equipo médico: solo sus propias consultas', $now);
            }

            $this->writeInBulk($rows, $logs);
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

    /** Invitaciones que el principal mandó y siguen sin respuesta. */
    public function getPendingSent(User $principal): Collection
    {
        return DoctorTeamMember::pending()
            ->forPrincipal($principal->id)
            ->with('member')
            ->get();
    }

    /** Invitaciones que el usuario recibió y siguen sin respuesta. */
    public function getPendingReceived(User $member): Collection
    {
        return DoctorTeamMember::pending()
            ->forMember($member->id)
            ->with('principal')
            ->get();
    }

    /** Tamaño de lote para las escrituras en bloque de doctor_patient y su bitácora. */
    private const CHUNK = 1000;

    /**
     * Subconsulta con los ids de los pacientes (no borrados) de los que el principal es titular, opcionalmente solo de
     * ciertos establecimientos. Va como subconsulta para no armar un IN con decenas de miles de ids.
     *
     * @param  list<int>|null  $organizationIds
     */
    private function ownedPatientIds(User $principal, ?array $organizationIds = null): \Illuminate\Database\Query\Builder
    {
        return DB::table('doctor_patient as dp')
            ->join('patients as p', 'p.id', '=', 'dp.patient_id')
            ->where('dp.user_id', $principal->id)
            ->where('dp.role', 'owner')
            ->whereNull('p.deleted_at')
            ->when($organizationIds !== null, fn ($q) => $q->whereIn('p.organization_id', $organizationIds))
            ->select('dp.patient_id');
    }

    private function decodePermissions(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($decoded) ? $decoded : [];
    }

    /** Fila de doctor_patient para el upsert. En una fila que ya existe solo se escriben permissions y updated_at. */
    private function pivotRow(int $patientId, int $userId, string $role, array $permissions, ?string $notes,
        ?int $grantedBy, \DateTimeInterface $now): array
    {
        return [
            'patient_id'         => $patientId,
            'user_id'            => $userId,
            'role'               => $role,
            'permissions'        => json_encode($permissions),
            'notes'              => $notes,
            'access_granted_at'  => $now,
            'granted_by_user_id' => $grantedBy,
            'created_at'         => $now,
            'updated_at'         => $now,
        ];
    }

    private function logRow(int $patientId, int $doctorUserId, ?int $actorId, string $action, string $role,
        string $notes, \DateTimeInterface $now): array
    {
        return [
            'patient_id'        => $patientId,
            'doctor_user_id'    => $doctorUserId,
            'action_by_user_id' => $actorId,
            'action'            => $action,
            'role'              => $role,
            'notes'             => $notes,
            'created_at'        => $now,
            'updated_at'        => $now,
        ];
    }

    /**
     * Escribe por lotes. upsert por la llave única (patient_id, user_id): la fila nueva entra completa y en la que ya
     * existe solo cambian permissions y updated_at, así que el rol, las notas y quién otorgó nunca se sobrescriben.
     * La bitácora es la misma que dejaba LogPatientAccessChange por cada grantAccessTo.
     */
    private function writeInBulk(array $rows, array $logs): void
    {
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('doctor_patient')->upsert($chunk, ['patient_id', 'user_id'], ['permissions', 'updated_at']);
        }
        foreach (array_chunk($logs, self::CHUNK) as $chunk) {
            DB::table('patient_access_logs')->insert($chunk);
        }
    }

    private function lockedPendingFor(User $member, DoctorTeamMember $invitation): DoctorTeamMember
    {
        $row = DoctorTeamMember::whereKey($invitation->getKey())->lockForUpdate()->first();

        if (! $row
            || (int) $row->member_user_id !== (int) $member->id
            || $row->status !== DoctorTeamMember::STATUS_PENDING
            || $row->removed_at !== null) {
            throw ValidationException::withMessages(['invitation' => self::INVITATION_GONE]);
        }

        return $row;
    }
}

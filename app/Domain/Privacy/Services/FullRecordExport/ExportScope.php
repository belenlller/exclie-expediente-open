<?php

namespace App\Domain\Privacy\Services\FullRecordExport;

use App\Models\Consultation;
use App\Models\Patient;
use App\Models\Scopes\DoctorPatientScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Qué pacientes y qué consultas entran en una copia del expediente, y quién puede pedirla.
 *
 * Solo el dueño de los datos o el administrador de su establecimiento (NOM-004 5.4: el expediente es del prestador
 * que lo genera). Ningún otro rol exporta, aunque vea pacientes en pantalla:
 *  - Médico (o Super Admin, que aquí cuenta como médico), si es miembro de su establecimiento actual: sus
 *    pacientes, es decir, los que creó o de los que es titular vigente por alta o por atención propia (ver
 *    patientsQuery), dentro de ese establecimiento. No entran los
 *    pacientes del titular de un equipo al que pertenece ni los de un acceso temporal o de segunda opinión: son de otro
 *    médico. De cada paciente, las consultas que ve en el expediente: todas si es creador del paciente o su fila
 *    tiene `view_all_consultations` (un titular sin ese dato también: el expediente se lo da al abrir, ver
 *    pivotSeesAll); con `false` explícito, solo las que él creó (misma regla que PatientController::show).
 *  - Administrador: todos los pacientes y consultas de su establecimiento, solo si su membresía en él es de
 *    administración o de dueño (administersOrganization). Con membresía de simple miembro no exporta el
 *    establecimiento; si además es médico, se lleva sus pacientes como cualquier médico.
 *  - Asistente, Recepción, Enfermería, Paciente y cualquier otro rol: nada.
 *
 * Siempre es un subconjunto de Patient::visibleTo (se aplica encima) y nunca depende de la sesión: el scope global
 * DoctorPatientScope no filtra en la cola (sin Auth), así que aquí se quita y el filtro va explícito, igual en una
 * petición, en un job o en una prueba.
 */
final class ExportScope
{
    public const MEDICO = 'medico';

    public const ESTABLECIMIENTO = 'establecimiento';

    /** Membresías (organization_user.role, sin distinguir mayúsculas) que dejan llevarse el establecimiento. */
    private const ESTABLISHMENT_MEMBERSHIPS = ['owner', 'admin', 'administrador'];

    /** @var array<int, bool> */
    private array $viewAllCache = [];

    private function __construct(
        public readonly User $user,
        public readonly string $kind,
        public readonly int $organizationId,
    ) {}

    /** null = este usuario no puede pedir una copia. */
    public static function for(User $user): ?self
    {
        $orgId = (int) $user->current_organization_id;
        if ($orgId <= 0 || $user->hasRole('Paciente')) {
            return null;
        }

        if ($user->hasRole('Administrador') && self::administersOrganization($user, $orgId)) {
            return new self($user, self::ESTABLECIMIENTO, $orgId);
        }

        // El médico exporta solo si sigue siendo miembro del establecimiento donde está parado.
        if ($user->hasRole(['Médico', 'Medico', 'Super Admin']) && $user->belongsToOrganization($orgId)) {
            return new self($user, self::MEDICO, $orgId);
        }

        return null;
    }

    /**
     * ¿Su membresía en ESE establecimiento es de administración o de dueño? El rol «Administrador» es global y basta
     * cualquier fila de organization_user para tenerlo; para llevarse el establecimiento completo no alcanza con ser
     * miembro. Valores que distinguen hoy: `owner` (médico dueño del consultorio, MigrateLegacyConsultorios) y el
     * nombre del rol que copiaron las importaciones del sistema anterior (`Administrador`). La aplicación escribe
     * siempre `member`, así que un administrador dado de alta en Exclie no exporta el establecimiento hasta que su
     * membresía diga otra cosa (decisión pendiente del dueño, 2026-11-29).
     */
    private static function administersOrganization(User $user, int $organizationId): bool
    {
        $membership = DB::table('organization_user')
            ->where('user_id', (int) $user->id)
            ->where('organization_id', $organizationId)
            ->value('role');

        return $membership !== null
            && in_array(mb_strtolower(trim((string) $membership)), self::ESTABLISHMENT_MEMBERSHIPS, true);
    }

    public function label(): string
    {
        return $this->kind === self::ESTABLECIMIENTO
            ? 'Todos los pacientes de tu establecimiento'
            : 'Tus pacientes (los que creaste o de los que eres titular)';
    }

    /** Pacientes que entran. Sin borrados lógicos (tampoco se ven en pantalla). */
    public function patientsQuery(): Builder
    {
        $query = Patient::withoutGlobalScope(DoctorPatientScope::class)->visibleTo($this->user);

        if ($this->kind === self::MEDICO) {
            $userId = (int) $this->user->id;
            $myDoctors = DB::table('doctors')->where('user_id', $userId)->select('id');
            // Equipo actual o pasado; una invitación pendiente o rechazada nunca fue equipo.
            $myTeam = DB::table('doctor_team_members')->where('principal_user_id', $userId)
                ->whereIn('status', ['active', 'removed'])->select('member_user_id');
            $query->where(function (Builder $own) use ($userId, $myDoctors, $myTeam) {
                $own->where('patients.created_by_user_id', $userId)
                    // Titular «por alta o por atención propia» (H7, 2026-11-29). Ser titular no basta: cuando alguien
                    // del equipo abre el expediente de un paciente ajeno, PatientController::writePatientDoctorPivot
                    // vuelve titular al principal, y granted_by_user_id no sirve para distinguirlo (se reescribe con
                    // quien abre en cada apertura). Cuenta si además lo dio de alta alguien de su equipo, viene de una
                    // importación del sistema anterior (legacy_origin) o él lo atendió (consulta o cita suya).
                    ->orWhere(function (Builder $titular) use ($userId, $myDoctors, $myTeam) {
                        $titular->whereExists(function ($pivot) use ($userId) {
                            $pivot->selectRaw('1')
                                ->from('doctor_patient')
                                ->whereColumn('doctor_patient.patient_id', 'patients.id')
                                ->where('doctor_patient.user_id', $userId)
                                ->where('doctor_patient.role', 'owner')
                                ->where(fn ($q) => $q->whereNull('doctor_patient.access_expires_at')
                                    ->orWhere('doctor_patient.access_expires_at', '>', now()));
                        })->where(function (Builder $propio) use ($userId, $myDoctors, $myTeam) {
                            $propio->whereIn('patients.created_by_user_id', $myTeam)
                                ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('doctor_patient as dp_origen')
                                    ->whereColumn('dp_origen.patient_id', 'patients.id')
                                    ->where('dp_origen.user_id', $userId)
                                    ->whereNotNull('dp_origen.legacy_origin'))
                                ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('consultations as c_propia')
                                    ->whereColumn('c_propia.patient_id', 'patients.id')
                                    ->where(fn ($c) => $c->where('c_propia.created_by_user_id', $userId)->orWhereIn('c_propia.doctor_id', $myDoctors)))
                                ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('appointments as a_propia')
                                    ->whereColumn('a_propia.patient_id', 'patients.id')
                                    ->where(fn ($a) => $a->where('a_propia.user_id', $userId)->orWhereIn('a_propia.doctor_id', $myDoctors)));
                        });
                    });
            });
        }

        return $query;
    }

    /** ¿Ve todas las consultas de este paciente o solo las que él creó? */
    public function canViewAllConsultations(int $patientId, ?int $patientCreatedBy): bool
    {
        if ($this->kind === self::ESTABLECIMIENTO) {
            return true;
        }
        if ((int) $patientCreatedBy === (int) $this->user->id) {
            return true;
        }

        return $this->viewAllCache[$patientId] ??= $this->pivotGrantsViewAll($patientId);
    }

    /** Consultas de un paciente que entran (el paciente ya debe venir de patientsQuery). */
    public function consultationsForPatient(int $patientId, ?int $patientCreatedBy): Builder
    {
        $query = Consultation::withoutGlobalScope(DoctorPatientScope::class)
            ->where('consultations.patient_id', $patientId)
            ->where('consultations.organization_id', $this->organizationId);

        if (! $this->canViewAllConsultations($patientId, $patientCreatedBy)) {
            $query->where('consultations.created_by_user_id', (int) $this->user->id);
        }

        return $query;
    }

    /** Todas las consultas que entran, de todos los pacientes (respaldo en JSON Lines). */
    public function consultationsQuery(): Builder
    {
        $query = Consultation::withoutGlobalScope(DoctorPatientScope::class)
            ->whereIn('consultations.patient_id', $this->patientsQuery()->select('patients.id'))
            ->where('consultations.organization_id', $this->organizationId);

        if ($this->kind === self::MEDICO) {
            $viewAll = $this->viewAllPatientIds();
            $userId = (int) $this->user->id;
            $query->where(fn (Builder $q) => $q->where('consultations.created_by_user_id', $userId)
                ->orWhereIn('consultations.patient_id', $viewAll === [] ? [0] : $viewAll));
        }

        return $query;
    }

    /** @return list<int> pacientes del alcance de los que ve todas las consultas (solo médico). */
    private function viewAllPatientIds(): array
    {
        $userId = (int) $this->user->id;
        $created = $this->patientsQuery()->where('patients.created_by_user_id', $userId)->pluck('patients.id');
        $byPivot = DB::table('doctor_patient')
            ->where('user_id', $userId)
            ->where(fn ($q) => $q->whereNull('access_expires_at')->orWhere('access_expires_at', '>', now()))
            ->get(['patient_id', 'role', 'permissions'])
            ->filter(fn ($row) => self::pivotSeesAll($row->role, $row->permissions))
            ->pluck('patient_id');

        return $created->merge($byPivot)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private function pivotGrantsViewAll(int $patientId): bool
    {
        $pivot = DB::table('doctor_patient')
            ->where('patient_id', $patientId)
            ->where('user_id', (int) $this->user->id)
            ->where(fn ($q) => $q->whereNull('access_expires_at')->orWhere('access_expires_at', '>', now()))
            ->first(['role', 'permissions']);

        return $pivot !== null && self::pivotSeesAll($pivot->role, $pivot->permissions);
    }

    /**
     * ¿Esta fila de doctor_patient deja ver todas las consultas? Si trae `view_all_consultations`, manda ese valor
     * (un `false` explícito es un médico separado del equipo). Si no lo trae, el titular las ve todas: al abrir el
     * expediente, PatientController::writePatientDoctorPivot le pone `view_all_consultations = true` a todo titular,
     * así que en pantalla ya las ve; sin esto, un titular de pacientes importados que nunca abrió se llevaría solo
     * las consultas que él capturó.
     */
    public static function pivotSeesAll(?string $role, mixed $permissions): bool
    {
        $decoded = is_string($permissions) ? json_decode($permissions, true) : $permissions;
        if (is_array($decoded) && array_key_exists('view_all_consultations', $decoded)) {
            return (bool) $decoded['view_all_consultations'];
        }

        return $role === 'owner';
    }
}

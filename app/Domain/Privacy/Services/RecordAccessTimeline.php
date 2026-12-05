<?php

namespace App\Domain\Privacy\Services;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Quién vio mi expediente": lecturas (patient_record_views), cambios de acceso (patient_access_logs) y quién tiene
 * acceso hoy (doctor_patient). Solo nombres de profesionales y fechas; nunca IPs ni dispositivos.
 */
final class RecordAccessTimeline
{
    private const ACTIONS = [
        'view_expediente' => 'Abrió tu expediente',
        'view_consultation' => 'Consultó una nota de consulta',
        'download_file' => 'Descargó un archivo',
        'print_prescription' => 'Imprimió una receta',
        'print_study_order' => 'Imprimió una orden de estudios',
        'print_insurance_report' => 'Imprimió un informe para aseguradora',
        'download_insurance_report' => 'Descargó un informe para aseguradora',
        'download_clinical_result' => 'Descargó un resultado de laboratorio o estudio',
        'download_record_copy' => 'Descargó una copia de tu expediente',
    ];

    private const ACCESS_EVENTS = [
        'granted' => 'Recibió acceso a tu expediente',
        'revoked' => 'Se le retiró el acceso',
        'role_changed' => 'Cambió su tipo de acceso',
        'permissions_updated' => 'Cambiaron sus permisos',
    ];

    public const ROLES = [
        'owner' => 'Médico titular',
        'guest' => 'Acceso temporal',
        'consultant' => 'Segunda opinión',
    ];

    /**
     * El expediente y los que se fusionaron en él, también en cadena (A en B y B en C), hasta 10 niveles.
     *
     * @return list<int>
     */
    public static function expedientesFusionadosEn(int $patientId): array
    {
        $ids = [$patientId];
        $frontera = [$patientId];
        for ($nivel = 0; $nivel < 10 && $frontera !== []; $nivel++) {
            $frontera = DB::table('patients')->whereIn('merged_into_patient_id', $frontera)->whereNotIn('id', $ids)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
            $ids = array_merge($ids, $frontera);
        }

        return $ids;
    }

    /** @return array{views: list<array>, access_changes: list<array>, current_access: list<array>} */
    public function forPatient(Patient $patient, int $limit = 100): array
    {
        $selfUserId = (int) $patient->user_id;

        // Las lecturas no se mueven al fusionar duplicados (son bitácora): se incluyen las de los expedientes que se
        // fusionaron en este, para que el paciente siga viendo quién consultó su duplicado.
        $views = DB::table('patient_record_views')
            ->whereIn('patient_id', self::expedientesFusionadosEn((int) $patient->id))
            ->when($selfUserId, fn ($q) => $q->where('user_id', '!=', $selfUserId))
            ->selectRaw('user_id, action, DATE(created_at) as day, MAX(created_at) as last_at, COUNT(*) as times')
            ->groupBy('user_id', 'action', DB::raw('DATE(created_at)'))
            ->orderByDesc('last_at')
            ->limit($limit)
            ->get();

        $changes = DB::table('patient_access_logs')
            ->where('patient_id', $patient->id)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get(['doctor_user_id', 'action', 'role', 'created_at']);

        $current = DB::table('doctor_patient')
            ->where('patient_id', $patient->id)
            ->where(fn ($q) => $q->whereNull('access_expires_at')->orWhere('access_expires_at', '>', now()))
            ->get(['user_id', 'role', 'access_granted_at', 'access_expires_at']);

        $people = $this->people($views->pluck('user_id')->merge($changes->pluck('doctor_user_id'))->merge($current->pluck('user_id')));

        return [
            'views' => $views->map(fn ($v) => [
                'who' => $people[$v->user_id] ?? ['name' => 'Usuario dado de baja', 'role' => null],
                'action' => self::ACTIONS[$v->action] ?? 'Consultó tu expediente',
                'at' => (string) $v->last_at,
                'times' => (int) $v->times,
            ])->values()->all(),
            'access_changes' => $changes->map(fn ($c) => [
                'who' => $people[$c->doctor_user_id] ?? ['name' => 'Usuario dado de baja', 'role' => null],
                'action' => self::ACCESS_EVENTS[$c->action] ?? $c->action,
                'role' => self::ROLES[$c->role] ?? null,
                'at' => (string) $c->created_at,
            ])->values()->all(),
            'current_access' => $current->map(fn ($a) => [
                'user_id' => (int) $a->user_id,
                'who' => $people[$a->user_id] ?? ['name' => 'Usuario dado de baja', 'role' => null],
                'role' => $a->role,
                'role_label' => self::ROLES[$a->role] ?? $a->role,
                'since' => $a->access_granted_at ? (string) $a->access_granted_at : null,
                'until' => $a->access_expires_at ? (string) $a->access_expires_at : null,
            ])->values()->all(),
        ];
    }

    /** @return array<int, array{name: string, role: ?string}> */
    private function people($ids): array
    {
        return User::withTrashed()->with('roles:id,name')->whereIn('id', $ids->filter()->unique()->values())
            ->get(['id', 'name', 'professional_title'])
            ->mapWithKeys(fn (User $u) => [$u->id => ['name' => $u->name, 'role' => self::roleLabel($u)]])
            ->all();
    }

    private static function roleLabel(User $u): ?string
    {
        $roles = $u->roles->pluck('name');
        if ($roles->contains('Super Admin')) {
            return 'Soporte de Exclie';
        }
        foreach (['Médico' => 'Médico', 'Medico' => 'Médico', 'Administrador' => 'Administración de la clínica', 'Enfermería' => 'Enfermería', 'Asistente' => 'Asistente', 'Recepción' => 'Recepción'] as $r => $label) {
            if ($roles->contains($r)) {
                return $label;
            }
        }

        return null;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PortalCleanupPatientOnlyRoles extends Command
{
    protected $signature = 'portal:cleanup-patient-only-roles {--dry-run}';

    protected $description = 'Removes legacy clinical roles from users that should be Patient-only. Excludes staff legítimo (team members, patient creators).';

    private const CLINICAL_ROLES = [
        'Médico', 'Medico', 'doctor',
        'Asistente', 'Recepción', 'Recepcion',
        'Enfermería', 'Enfermeria',
        'Administrador', 'admin',
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $this->info($dryRun ? 'DRY RUN — no role mutations.' : 'LIVE RUN — revoking clinical roles.');

        $users = User::role('Paciente')->with('roles')->orderBy('id')->get();
        $this->info("Users con rol Paciente encontrados: {$users->count()}");

        $cleaned = [];
        $excludedStaff = [];
        $alreadyClean = 0;

        foreach ($users as $user) {
            $otherRoles = $user->roles
                ->filter(fn ($r) => $r->name !== 'Paciente')
                ->pluck('name')
                ->all();

            if (empty($otherRoles)) {
                $alreadyClean++;

                continue;
            }

            // Exclusiones de seguridad
            $isTeamPrincipal = DB::table('doctor_team_members')
                ->where('principal_user_id', $user->id)
                ->where('status', 'active')
                ->whereNull('removed_at')
                ->exists();

            $isTeamMember = DB::table('doctor_team_members')
                ->where('member_user_id', $user->id)
                ->where('status', 'active')
                ->whereNull('removed_at')
                ->exists();

            $createdPatients = DB::table('patients')
                ->where('created_by_user_id', $user->id)
                ->whereNull('deleted_at')
                ->count();

            if ($isTeamPrincipal || $isTeamMember || $createdPatients > 0) {
                $excludedStaff[] = [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'other_roles' => implode(', ', $otherRoles),
                    'reason' => $this->buildReason($isTeamPrincipal, $isTeamMember, $createdPatients),
                ];

                continue;
            }

            if (! $dryRun) {
                foreach ($otherRoles as $roleName) {
                    $user->removeRole($roleName);
                }
            }

            $cleaned[] = [
                'user_id' => $user->id,
                'email' => $user->email,
                'roles_removed' => implode(', ', $otherRoles),
            ];
        }

        $this->newLine();
        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Users solo Paciente (sin cambios)', $alreadyClean],
                ['Users limpiados (roles removidos)', count($cleaned)],
                ['Users excluidos como staff legítimo', count($excludedStaff)],
            ]
        );

        if (! empty($cleaned)) {
            $this->newLine();
            $this->info($dryRun ? 'Se removerían (hasta 50):' : 'Roles removidos (hasta 50):');
            $this->table(
                ['user_id', 'email', 'roles_removed'],
                array_slice($cleaned, 0, 50)
            );
        }

        if (! empty($excludedStaff)) {
            $this->newLine();
            $this->warn('Excluidos (staff legítimo, hasta 50) — NO se tocaron:');
            $this->table(
                ['user_id', 'email', 'other_roles', 'reason'],
                array_slice($excludedStaff, 0, 50)
            );
        }

        return self::SUCCESS;
    }

    private function buildReason(bool $isPrincipal, bool $isMember, int $createdPatients): string
    {
        $reasons = [];
        if ($isPrincipal) {
            $reasons[] = 'team_principal';
        }
        if ($isMember) {
            $reasons[] = 'team_member';
        }
        if ($createdPatients > 0) {
            $reasons[] = "created_patients={$createdPatients}";
        }

        return implode('+', $reasons);
    }
}

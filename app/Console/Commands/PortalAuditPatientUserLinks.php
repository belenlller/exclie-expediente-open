<?php

namespace App\Console\Commands;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PortalAuditPatientUserLinks extends Command
{
    protected $signature = 'portal:audit-patient-user-links';

    protected $description = 'Read-only audit of the patients.user_id linkage and User↔Patient consistency.';

    public function handle(): int
    {
        $totalPatients = Patient::query()->withTrashed()->count();

        $patientsWithUserId = Patient::query()->withTrashed()
            ->whereNotNull('user_id')
            ->count();

        $patientsWithoutUserIdWithEmail = Patient::query()->withTrashed()
            ->whereNull('user_id')
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->count();

        $patientsWithoutUserIdWithoutEmail = Patient::query()->withTrashed()
            ->whereNull('user_id')
            ->where(function ($q) {
                $q->whereNull('email')->orWhere('email', '=', '');
            })
            ->count();

        $patientUsersWithoutRecords = User::role('Paciente')
            ->whereDoesntHave('patientRecords')
            ->count();

        $duplicateEmails = DB::table('users')
            ->select('email', DB::raw('COUNT(*) as total'))
            ->whereNull('deleted_at')
            ->groupBy('email')
            ->having('total', '>', 1)
            ->get();

        $orphanPatients = DB::table('patients')
            ->leftJoin('users', 'patients.user_id', '=', 'users.id')
            ->whereNotNull('patients.user_id')
            ->whereNull('users.id')
            ->select('patients.id', 'patients.user_id', 'patients.email')
            ->limit(50)
            ->get();

        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Total patients (incl. trashed)', $totalPatients],
                ['Patients con user_id NOT NULL', $patientsWithUserId],
                ['Patients sin user_id pero con email', $patientsWithoutUserIdWithEmail],
                ['Patients sin user_id y sin email', $patientsWithoutUserIdWithoutEmail],
                ['Users rol Paciente sin patientRecords (FK)', $patientUsersWithoutRecords],
                ['Emails duplicados en users (no soft-deleted)', $duplicateEmails->count()],
                ['Patients huérfanos (user_id apunta a user inexistente)', $orphanPatients->count()],
            ]
        );

        if ($patientUsersWithoutRecords > 0) {
            $this->newLine();
            $this->warn('Users con rol Paciente que NO tienen patientRecords (hasta 50):');
            $sample = User::role('Paciente')
                ->whereDoesntHave('patientRecords')
                ->limit(50)
                ->get(['id', 'email', 'name']);
            $this->table(
                ['user_id', 'email', 'name'],
                $sample->map(fn ($u) => [$u->id, $u->email, $u->name])->all()
            );
        }

        if ($duplicateEmails->isNotEmpty()) {
            $this->newLine();
            $this->error('Emails duplicados en users:');
            $this->table(
                ['email', 'total'],
                $duplicateEmails->map(fn ($r) => [$r->email, $r->total])->all()
            );
        }

        if ($orphanPatients->isNotEmpty()) {
            $this->newLine();
            $this->error('Patients huérfanos (FK rota — hasta 50):');
            $this->table(
                ['patient_id', 'user_id', 'email'],
                $orphanPatients->map(fn ($r) => [$r->id, $r->user_id, $r->email])->all()
            );
        }

        if ($patientsWithoutUserIdWithEmail > 0) {
            $this->newLine();
            $this->warn('Patients sin user_id pero con email (hasta 50 ejemplos):');
            $sample = Patient::query()->withTrashed()
                ->whereNull('user_id')
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->limit(50)
                ->get(['id', 'email', 'curp']);
            $this->table(
                ['patient_id', 'email', 'curp'],
                $sample->map(fn ($p) => [$p->id, $p->email, $p->curp])->all()
            );
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PortalBackfillPatientUserId extends Command
{
    protected $signature = 'portal:backfill-patient-user-id {--dry-run}';

    protected $description = 'Populates patients.user_id for Users with role Paciente, replicating the email/CURP match logic.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $this->info($dryRun ? 'DRY RUN — no writes will happen.' : 'LIVE RUN — writing patients.user_id.');

        $users = User::role('Paciente')->orderBy('id')->get();

        $total = $users->count();
        $assigned = 0;
        $patientRecordsWritten = 0;
        $alreadyLinked = 0;
        $noMatch = [];
        $conflicts = [];

        $this->info("Procesando {$total} users con rol Paciente...");

        foreach ($users as $user) {
            $email = (string) $user->email;
            $matches = $this->findPatientsForUser($email);

            if ($matches->isEmpty()) {
                $noMatch[] = ['user_id' => $user->id, 'email' => $email];

                continue;
            }

            $distinctCurps = $matches->pluck('curp')
                ->filter(fn ($c) => ! empty($c))
                ->unique();

            if ($distinctCurps->count() > 1) {
                $conflicts[] = [
                    'user_id' => $user->id,
                    'email' => $email,
                    'curps' => $distinctCurps->implode(','),
                    'patient_ids' => $matches->pluck('id')->implode(','),
                ];

                continue;
            }

            $needsWrite = $matches->filter(fn (Patient $p) => (int) $p->user_id !== (int) $user->id);

            if ($needsWrite->isEmpty()) {
                $alreadyLinked++;

                continue;
            }

            if ($dryRun) {
                $assigned++;
                $patientRecordsWritten += $needsWrite->count();

                continue;
            }

            try {
                DB::transaction(function () use ($needsWrite, $user) {
                    foreach ($needsWrite as $patient) {
                        $patient->user_id = $user->id;
                        $patient->save();
                    }
                });
                $assigned++;
                $patientRecordsWritten += $needsWrite->count();
            } catch (\Throwable $e) {
                $this->error("user_id={$user->id} email={$email} → fallo al escribir: ".$e->getMessage());
            }
        }

        $this->newLine();
        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Total users rol Paciente', $total],
                ['Users con patient(s) linkeado(s) en este run', $assigned],
                ['Patient records escritos/a escribir', $patientRecordsWritten],
                ['Users ya vinculados (sin cambios)', $alreadyLinked],
                ['Users sin patient asignable', count($noMatch)],
                ['Conflictos (CURPs distintos)', count($conflicts)],
            ]
        );

        if (! empty($noMatch)) {
            $this->newLine();
            $this->warn('Users sin patient asignable (mostrando hasta 50):');
            $this->table(
                ['user_id', 'email'],
                array_slice($noMatch, 0, 50)
            );
        }

        if (! empty($conflicts)) {
            $this->newLine();
            $this->error('Conflictos (mostrando hasta 50) — NO se escribió:');
            $this->table(
                ['user_id', 'email', 'curps', 'patient_ids'],
                array_slice($conflicts, 0, 50)
            );
        }

        return self::SUCCESS;
    }

    /**
     * Replica getPatientForUser($user) — match por email exacto case-insensitive,
     * o por CURP cuando el email es técnico @patient.exclie.invalid.
     */
    private function findPatientsForUser(string $email)
    {
        if (empty($email)) {
            return collect();
        }

        if (Str::endsWith(strtolower($email), '@patient.exclie.invalid')) {
            $localPart = Str::before($email, '@');
            $curp = strtoupper(trim($localPart));

            if ($curp === '') {
                return collect();
            }

            return Patient::query()
                ->where('curp', $curp)
                ->get();
        }

        return Patient::query()
            ->whereRaw('LOWER(email) = ?', [strtolower($email)])
            ->get();
    }
}

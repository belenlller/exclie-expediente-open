<?php

declare(strict_types=1);

namespace App\Console\Commands\Exclie\Demo;

use App\Models\DemoSession;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Borra los sandboxes demo vencidos: nada de lo que hizo el visitante persiste.
 * Idempotente y acotado por organización efímera — nunca toca orgs reales.
 */
class DemoCleanupCommand extends Command
{
    protected $signature = 'exclie:demo:cleanup {--limit=25 : Máximo de sesiones por corrida}';

    protected $description = 'Elimina las organizaciones de las sesiones demo vencidas';

    public function handle(): int
    {
        $sessions = DemoSession::reapable()->limit((int) $this->option('limit'))->get();

        if ($sessions->isEmpty()) {
            $this->info('Sin sesiones demo vencidas.');

            return self::SUCCESS;
        }

        $borradas = 0;

        foreach ($sessions as $session) {
            // Salvaguarda: solo orgs con slug demo-* (jamás una org real).
            $org = $session->organization;
            if (! $org || ! str_starts_with((string) $org->slug, 'demo-')) {
                $session->update(['cleaned_at' => now()]);
                $this->warn("Sesión {$session->id}: org no elegible, marcada como limpia sin borrar.");

                continue;
            }

            try {
                DB::transaction(function () use ($org, $session) {
                    $this->purgeOrganization((int) $org->id);
                    $session->update(['cleaned_at' => now()]);
                }, attempts: 3);

                $borradas++;
                $this->line("  ✓ sesión {$session->id} (org {$org->slug}) borrada");
            } catch (\Throwable $e) {
                Log::error('Demo cleanup falló', ['session_id' => $session->id, 'error' => $e->getMessage()]);
                $this->error("  ✗ sesión {$session->id}: ".$e->getMessage());
            }
        }

        $this->info("Sandboxes demo eliminados: {$borradas}/{$sessions->count()}");

        return self::SUCCESS;
    }

    /**
     * Borra en orden hijo→padre. Las tablas con FK cascade caen solas, pero
     * las que cuelgan por consulta o paciente se limpian explícitamente para
     * no dejar huérfanos.
     */
    private function purgeOrganization(int $orgId): void
    {
        $patientIds = DB::table('patients')->where('organization_id', $orgId)->pluck('id');
        $consultationIds = DB::table('consultations')->where('organization_id', $orgId)->pluck('id');
        $userIds = DB::table('users')->where('current_organization_id', $orgId)->pluck('id');

        if ($consultationIds->isNotEmpty()) {
            // consultation_versions no se borra aquí: es bitácora (sin DELETE desde la aplicación, NOM-024 6.6.1).
            // Sus renglones de la demo caen solos con la consulta (llave foránea en cascada); la verificación de la
            // cadena de huellas no revisa las cadenas de la demo.
            foreach ([
                'consultation_prescriptions', 'consultation_diagnoses', 'consultation_orders',
                'consultation_study_orders', 'consultation_vaccines', 'consultation_files',
                'consultation_images', 'consultation_addendums',
            ] as $table) {
                if (DB::getSchemaBuilder()->hasTable($table)) {
                    DB::table($table)->whereIn('consultation_id', $consultationIds)->delete();
                }
            }
        }

        if ($patientIds->isNotEmpty()) {
            foreach ([
                'patient_antecedents', 'clinical_results', 'radiology_reports', 'biosignal_studies',
                'nutrition_plans', 'appointments', 'receipts', 'doctor_patient', 'patient_allergies',
                'patient_anthropometrics', 'patient_insurances',
            ] as $table) {
                if (DB::getSchemaBuilder()->hasTable($table)) {
                    DB::table($table)->whereIn('patient_id', $patientIds)->delete();
                }
            }
        }

        DB::table('consultations')->where('organization_id', $orgId)->delete();
        DB::table('patients')->where('organization_id', $orgId)->delete();
        DB::table('doctors')->where('organization_id', $orgId)->delete();

        if ($userIds->isNotEmpty()) {
            // Los movimientos del wallet cuelgan del wallet, no del usuario.
            if (DB::getSchemaBuilder()->hasTable('ai_wallets')) {
                $walletIds = DB::table('ai_wallets')->whereIn('user_id', $userIds)->pluck('id');
                if ($walletIds->isNotEmpty() && DB::getSchemaBuilder()->hasTable('ai_wallet_transactions')) {
                    DB::table('ai_wallet_transactions')->whereIn('ai_wallet_id', $walletIds)->delete();
                }
            }

            foreach (['ai_usage_logs', 'ai_wallets', 'appointment_types', 'model_has_roles'] as $table) {
                if (! DB::getSchemaBuilder()->hasTable($table)) {
                    continue;
                }
                $column = $table === 'model_has_roles' ? 'model_id' : 'user_id';
                DB::table($table)->whereIn($column, $userIds)->delete();
            }
            DB::table('organization_user')->whereIn('user_id', $userIds)->delete();
            // Soltar la FK antes de borrar el usuario: la sesión sobrevive
            // (conserva el lead capturado y sirve de métrica de uso).
            DB::table('demo_sessions')->whereIn('user_id', $userIds)
                ->update(['user_id' => null, 'cleaned_at' => now()]);
            DB::table('users')->whereIn('id', $userIds)->delete();
        }

        DB::table('organizations')->where('id', $orgId)->delete();
    }
}

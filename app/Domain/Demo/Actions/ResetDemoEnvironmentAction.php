<?php

declare(strict_types=1);

namespace App\Domain\Demo\Actions;

use App\Domain\Billing\Services\AiCreditService;
use App\Domain\Demo\DTOs\DemoResetReport;
use App\Domain\Demo\Services\DemoDataGenerator;
use App\Models\Doctor;
use App\Models\Organization;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Models\SystemSetting;

/**
 * Orquestador del reset diario de la cuenta demo:
 * tenant → wipe → reseed → wallet a 1000 → marker persistente.
 *
 * Serializado con Cache::lock: el cron de las 8am y el fallback lazy del
 * login nunca corren dos resets a la vez (el segundo simplemente no hace nada).
 */
final class ResetDemoEnvironmentAction
{
    public function __construct(
        private readonly EnsureDemoTenantAction $ensureTenant,
        private readonly WipeDemoDataAction $wipe,
        private readonly DemoDataGenerator $generator,
        private readonly AiCreditService $creditService,
    ) {}

    public function execute(bool $dryRun = false): ?DemoResetReport
    {
        if ($dryRun) {
            return $this->dryRunReport();
        }

        $lock = Cache::lock('demo-reset', 900);

        if (! $lock->get()) {
            Log::info('Demo reset: omitido, otro reset en curso');

            return null;
        }

        try {
            $user = $this->ensureTenant->execute();
            $org = Organization::where('slug', config('demo.org_slug'))->firstOrFail();
            $doctor = Doctor::where('user_id', $user->id)->firstOrFail();

            $wiped = $this->wipe->execute($org, $user);

            $volumes = config('demo.volumes');
            $historic = $this->generator->seedHistoricPatients($org, $user, $doctor, (int) $volumes['historic_patients']);
            $new = $this->generator->seedNewPatientsToday($org, $user, (int) $volumes['new_patients_today']);
            $appointments = $this->generator->seedTodayAgenda($org, $user, $doctor, $historic, $new, (int) $volumes['appointments_today']);

            // Wallet exacto a daily_credits (no acumula sobrantes)
            $wallet = $this->creditService->ensureWalletExists($user);
            $delta = config('demo.daily_credits') - (float) $wallet->balance;
            if (abs($delta) >= 0.0001) {
                $this->creditService->adjust($user, $delta, 'Reset diario cuenta demo');
            }

            SystemSetting::setValue(
                config('demo.last_reset_setting_key'),
                now()->toIso8601String(),
                'string',
                ['category' => 'demo', 'is_system' => true, 'description' => 'Último reset completado de la cuenta demo'],
            );

            $report = new DemoResetReport(
                dryRun: false,
                wipedAppointments: $wiped['appointments'],
                wipedConsultations: $wiped['consultations'],
                wipedPatients: $wiped['patients'],
                seededHistoricPatients: $historic->count(),
                seededNewPatients: $new->count(),
                seededConsultations: $this->generator->seededConsultations(),
                seededAppointments: $appointments,
                walletBalance: (float) config('demo.daily_credits'),
                finishedAt: now()->toIso8601String(),
            );

            Log::info('Demo reset: completado', $report->toArray());

            return $report;
        } finally {
            $lock->release();
        }
    }

    /**
     * ¿Toca reset? Compara el marker persistente contra el último corte
     * de las 8:00 am (tz demo). Usado por el fallback lazy del login.
     */
    public function isResetDue(): bool
    {
        $lastReset = SystemSetting::getValue(config('demo.last_reset_setting_key'));

        if (! $lastReset) {
            return true;
        }

        return \Carbon\Carbon::parse($lastReset)->lessThan(self::lastScheduledCutoff());
    }

    public static function lastScheduledCutoff(): \Carbon\Carbon
    {
        $cutoff = \Carbon\Carbon::now(config('demo.timezone'))
            ->setTime((int) config('demo.reset_hour'), 0);

        if ($cutoff->isFuture()) {
            $cutoff->subDay();
        }

        return $cutoff->utc();
    }

    private function dryRunReport(): DemoResetReport
    {
        $org = Organization::where('slug', config('demo.org_slug'))->first();
        $demoUser = \App\Models\User::withTrashed()->where('email', config('demo.user_email'))->first();
        $volumes = config('demo.volumes');

        return new DemoResetReport(
            dryRun: true,
            wipedAppointments: $demoUser ? \App\Models\Appointment::withoutGlobalScopes()->where('user_id', $demoUser->id)->count() : 0,
            wipedConsultations: $org ? \App\Models\Consultation::withoutGlobalScopes()->withTrashed()->where('organization_id', $org->id)->count() : 0,
            wipedPatients: $org ? \App\Models\Patient::withoutGlobalScopes()->withTrashed()->where('organization_id', $org->id)->count() : 0,
            seededHistoricPatients: (int) $volumes['historic_patients'],
            seededNewPatients: (int) $volumes['new_patients_today'],
            seededConsultations: 0,
            seededAppointments: (int) $volumes['appointments_today'],
            walletBalance: (float) config('demo.daily_credits'),
            finishedAt: now()->toIso8601String(),
        );
    }
}

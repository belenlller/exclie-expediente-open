<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\DTOs\UpdatePatientConsentDTO;
use App\Models\Patient;
use App\Models\PatientConsent;
use App\Models\PatientConsentEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Otorga, revoca u opone (solo IA) un consentimiento del paciente. La decisión es de la persona: se aplica a todos sus
 * expedientes (uno por organización). Cada cambio deja evento en la bitácora.
 */
final class UpdatePatientConsentAction
{
    /** @param iterable<Patient> $patients */
    public function execute(User $actor, iterable $patients, UpdatePatientConsentDTO $dto): void
    {
        $version = (string) config('privacy.consent_version');

        DB::transaction(function () use ($actor, $patients, $dto, $version) {
            foreach ($patients as $patient) {
                $current = PatientConsent::where('patient_id', $patient->id)->where('purpose', $dto->purpose)->lockForUpdate()->first();
                if ($current && $current->status === $dto->status && $current->version === $version) {
                    continue;
                }
                PatientConsent::updateOrCreate(
                    ['patient_id' => $patient->id, 'purpose' => $dto->purpose],
                    ['organization_id' => $patient->organization_id, 'status' => $dto->status, 'version' => $version,
                        'user_id' => $actor->id, 'decided_at' => now()]
                );
                PatientConsentEvent::create([
                    'patient_id' => $patient->id,
                    'purpose' => $dto->purpose,
                    'status' => $dto->status,
                    'previous_status' => $current?->status,
                    'version' => $version,
                    'user_id' => $actor->id,
                    'channel' => $dto->channel,
                    'ip' => $dto->ip,
                    'user_agent' => $dto->userAgent,
                ]);
            }
        }, attempts: 3);

        Log::info('Privacidad: consentimiento actualizado', ['user_id' => $actor->id, 'purpose' => $dto->purpose, 'status' => $dto->status]);
    }
}

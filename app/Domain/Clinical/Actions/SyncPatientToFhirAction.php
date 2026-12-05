<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\Services\GoogleHealthcareService;
use App\Models\Patient;

final class SyncPatientToFhirAction
{
    public function __construct(
        private readonly GoogleHealthcareService $healthcareService,
    ) {}

    /**
     * Sincroniza un paciente con el FHIR Store de Google Healthcare.
     *
     * No usa DB::transaction porque la operación principal es una llamada
     * HTTP externa; el único DB write ($patient->update) lo maneja el servicio
     * de forma atómica.
     *
     * @return array{success: bool, operation?: string, fhir_id?: string, error?: string}
     */
    public function execute(Patient $patient): array
    {
        return $this->healthcareService->syncPatientToFhir($patient);
    }
}

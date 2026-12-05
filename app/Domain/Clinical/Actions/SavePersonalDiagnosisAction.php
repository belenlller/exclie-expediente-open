<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\DTOs\SavePersonalDiagnosisDTO;
use App\Domain\Clinical\Services\DiagnosisCodingService;
use App\Models\MedicalCatalog;
use Illuminate\Support\Facades\DB;

/**
 * Crea o edita un diagnóstico PERSONAL de la organización, con equivalencia CIE opcional
 * (auditoría calidad 2026-10-02). La equivalencia se guarda en formato de despliegue (N80.0).
 */
final class SavePersonalDiagnosisAction
{
    public function execute(SavePersonalDiagnosisDTO $dto, ?MedicalCatalog $existing = null): MedicalCatalog
    {
        return DB::transaction(function () use ($dto, $existing) {
            $catalog = $existing ?? new MedicalCatalog([
                'type' => 'PERSONAL',
                'organization_id' => $dto->organizationId,
                'code' => $dto->code ?: 'PERS-'.strtoupper(substr(md5((string) $dto->description), 0, 8)),
            ]);

            if ($dto->description !== null && $dto->description !== '') {
                $catalog->description = $dto->description;
            }

            if ($dto->mappingProvided || ! $existing) {
                $catalog->mapped_cie10_code = $dto->mappedCie10Code ? DiagnosisCodingService::displayCode('icd10', $dto->mappedCie10Code) : null;
                $catalog->mapped_cie11_code = $dto->mappedCie11Code;
            }

            $catalog->save();

            return $catalog;
        }, attempts: 3);
    }
}

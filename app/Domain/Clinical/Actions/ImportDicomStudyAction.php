<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\Services\PacsIntegrationService;
use App\Jobs\DownloadDicomStudy;
use App\Models\Patient;
use Illuminate\Support\Facades\Log;

final class ImportDicomStudyAction
{
    public function execute(Patient $patient, string $pacsUrl, int $userId): void
    {
        $pacsService = new PacsIntegrationService;
        $pacsService->parseLink($pacsUrl);

        // Ejecutar síncrono — queue worker puede no estar activo
        try {
            (new DownloadDicomStudy($patient->id, $pacsUrl, $userId))
                ->handle($pacsService);
        } catch (\Throwable $e) {
            Log::error('PACS import sync failed, falling back to queue', [
                'error' => $e->getMessage(),
            ]);
            DownloadDicomStudy::dispatch($patient->id, $pacsUrl, $userId);
        }
    }
}

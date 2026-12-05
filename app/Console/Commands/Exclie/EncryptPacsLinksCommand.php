<?php

namespace App\Console\Commands\Exclie;

use App\Models\RadiologyUpload;
use Illuminate\Console\Command;

/**
 * P0-4 (2026-11-02): cifra los enlaces de PACS externos guardados en claro en radiology_uploads.studies_json
 * (traían usuario y contraseña del PACS en la URL). Idempotente; no imprime URLs.
 */
class EncryptPacsLinksCommand extends Command
{
    protected $signature = 'exclie:pacs:cifrar-enlaces {--dry-run : Solo cuenta, no escribe}';

    protected $description = 'Cifra los enlaces de PACS externos guardados en claro (radiology_uploads).';

    public function handle(): int
    {
        $pending = 0;
        $done = 0;

        RadiologyUpload::withoutGlobalScopes()
            ->where('studies_json', 'like', '%"pacs_url"%')
            ->orderBy('id')
            ->each(function (RadiologyUpload $row) use (&$pending, &$done) {
                $changed = false;
                $studies = collect(is_array($row->studies_json) ? $row->studies_json : [])
                    ->map(function (array $study) use (&$changed) {
                        if (empty($study['pacs_url'])) {
                            return $study;
                        }
                        $changed = true;
                        $plain = (string) $study['pacs_url'];
                        unset($study['pacs_url']);

                        return RadiologyUpload::encryptPacsLink($plain) + $study;
                    })->all();

                if (! $changed) {
                    return;
                }
                $pending++;
                if (! $this->option('dry-run')) {
                    $row->forceFill(['studies_json' => $studies])->saveQuietly();
                    $done++;
                }
            });

        $this->info("Enlaces en claro: {$pending}; cifrados ahora: {$done}.");

        return self::SUCCESS;
    }
}

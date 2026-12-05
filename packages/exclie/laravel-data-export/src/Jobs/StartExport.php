<?php

declare(strict_types=1);

namespace Exclie\DataExport\Jobs;

use Exclie\DataExport\Contracts\ExportProfile;
use Exclie\DataExport\Enums\ExportStatus;
use Exclie\DataExport\Models\DataExport;
use Exclie\DataExport\Services\PartWriter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Paso 1 de 3: cuenta el trabajo y arranca la cadena.
 *
 * No exporta nada. Solo resuelve cuántas secciones hay y encola la primera. Así el progreso
 * que ve el titular es real desde el segundo uno, y ningún job largo bloquea la cola.
 */
class StartExport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public function __construct(public DataExport $export)
    {
        $this->onQueue(config('data-export.queue'));
        $this->onConnection(config('data-export.connection'));
    }

    public function handle(ExportProfile $profile): void
    {
        $owner = $this->export->owner;

        if ($owner === null) {
            $this->fail(new \RuntimeException('La exportación no tiene titular.'));

            return;
        }

        $sections = $profile->sections($owner);

        // Conteo por sección: barato (COUNT), y es lo que hace verificable el manifiesto.
        // Si al final el ZIP trae menos filas que esto, algo se perdió en el camino.
        $total = 0;
        foreach ($sections as $section) {
            $total += ($section->query)()->count();
        }

        $this->export->update([
            'status' => ExportStatus::Building,
            'sections_total' => count($sections),
            'sections_done' => 0,
            'records_total' => $total,
        ]);

        // Cadena, no fan-out: las partes deben escribirse en orden conocido para que el
        // ensamblado final sea determinista y el manifiesto reproducible.
        ExportSectionJob::dispatch($this->export, 0);
    }

    public function failed(\Throwable $e): void
    {
        $this->export->update([
            'status' => ExportStatus::Failed,
            'error' => $e->getMessage(),
        ]);
        // Los temporales van en claro: se borran también cuando falla, no solo al terminar bien.
        app(PartWriter::class)->discard($this->export);
    }
}

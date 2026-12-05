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
 * Paso 2 de 3: escribe UNA sección y encola la siguiente.
 *
 * Cada ejecución dura segundos, así que sobrevive al --timeout=300 del worker y al reinicio
 * horario por --max-time=3600. Si el worker muere a media cadena, se reanuda desde la sección
 * pendiente sin rehacer las anteriores.
 */
class ExportSectionJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public function __construct(
        public DataExport $export,
        public int $index,
    ) {
        $this->onQueue(config('data-export.queue'));
        $this->onConnection(config('data-export.connection'));
    }

    public function handle(ExportProfile $profile, PartWriter $writer): void
    {
        if ($this->export->status === ExportStatus::Failed) {
            return; // alguien canceló o falló antes; no seguir la cadena
        }

        $owner = $this->export->owner;
        $sections = $profile->sections($owner);

        if (! isset($sections[$this->index])) {
            FinalizeExport::dispatch($this->export);

            return;
        }

        $section = $sections[$this->index];

        // Escribe la parte en streaming (lazyById + transform + Redactor + sha256).
        // El meta {count, sha256, bytes} queda junto a la parte para el manifiesto.
        $writer->writeSection($this->export, $section);

        $this->export->increment('sections_done');

        ExportSectionJob::dispatch($this->export, $this->index + 1);
    }

    public function failed(\Throwable $e): void
    {
        $this->export->update([
            'status' => ExportStatus::Failed,
            'error' => sprintf('Sección %d: %s', $this->index, $e->getMessage()),
        ]);
        // Los temporales van en claro: se borran también cuando falla, no solo al terminar bien.
        app(PartWriter::class)->discard($this->export);
    }
}

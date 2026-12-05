<?php

namespace App\Console\Commands;

use App\Domain\Clinical\Actions\BuildSinbaConsultaExternaRowAction;
use App\Domain\Clinical\Actions\ExportConsultaExternaSinbaAction;
use App\Domain\Clinical\Actions\FlattenConsultationForSinbaAction;
use App\Models\Consultation;
use Illuminate\Console\Command;
use Throwable;

/**
 * Genera el archivo de intercambio TXT/CIF para carga masiva SINBA
 * (GIIS-B015-04-11 · Consulta Externa) a partir de las consultas del expediente.
 *
 * Exportación de Consulta Externa (GIIS-B015): vuelve OPERABLE el exportador. El mapper
 * ({@see BuildSinbaConsultaExternaRowAction}) y el exporter
 * ({@see ExportConsultaExternaSinbaAction}) son transformadores puros ya
 * probados; este comando es el punto de entrada que carga las Consultation
 * reales, las aplana ({@see FlattenConsultationForSinbaAction}) y escribe el TXT.
 *
 * SEGURIDAD (PROD/PHI):
 *  - SOLO LECTURA de la BD: únicamente ejecuta SELECT (query + chunk). No hace
 *    INSERT/UPDATE/DELETE ni migraciones. El único efecto de escritura es el
 *    archivo TXT de salida (PHI en reposo: guardarlo en ruta protegida).
 *  - Errores por-fila aislados: una consulta que rompa el layout (p. ej. un
 *    valor con `|`) se reporta y se omite; NO aborta el lote completo.
 *  - El TXT contiene PHI de pacientes → NO subir a git; tratarlo como export
 *    regulado (LFPDPPP: bitácora del export es responsabilidad del operador).
 */
final class ExportSinbaConsultaExternaCommand extends Command
{
    protected $signature = 'exclie:export-sinba-consulta-externa
        {--from= : Fecha inicio inclusiva (Y-m-d) sobre consulted_at}
        {--to= : Fecha fin inclusiva (Y-m-d) sobre consulted_at}
        {--org= : ID de organización (establecimiento) a filtrar}
        {--clues= : CLUES del establecimiento a inyectar (var 1; respaldo si organizations.clues está vacío)}
        {--output= : Ruta del TXT de salida (default: storage/app/sinba/…)}';

    protected $description = 'Exporta consultas al TXT/CIF SINBA (GIIS-B015-04-11, Consulta Externa). Solo lectura de BD.';

    public function handle(
        FlattenConsultationForSinbaAction $flatten,
        BuildSinbaConsultaExternaRowAction $build,
        ExportConsultaExternaSinbaAction $export,
    ): int {
        $query = Consultation::query()
            ->with(['patient', 'doctor.user', 'organization', 'diagnoses'])
            ->orderBy('consulted_at');

        if ($from = $this->option('from')) {
            $query->where('consulted_at', '>=', $from);
        }
        if ($to = $this->option('to')) {
            $query->where('consulted_at', '<=', $to.' 23:59:59');
        }
        if ($org = $this->option('org')) {
            $query->where('organization_id', $org);
        }

        $clues = $this->option('clues');

        $lines  = [$export->header()];
        $ok      = 0;
        $skipped = 0;

        $query->chunk(200, function ($chunk) use (&$lines, &$ok, &$skipped, $flatten, $build, $export, $clues): void {
            foreach ($chunk as $consultation) {
                try {
                    $expediente = $flatten->execute($consultation);
                    // CLUES (var 1) sale de `organizations.clues`; si la organización aún
                    // no la tiene capturada y el operador la pasa por --clues, se inyecta.
                    if ($clues && empty($expediente['establecimiento']['clues'])) {
                        $expediente['establecimiento']['clues'] = $clues;
                    }
                    $map     = $build->execute($expediente);
                    $lines[] = $export->execute($map);
                    $ok++;
                } catch (Throwable $e) {
                    $skipped++;
                    $this->warn("Consulta {$consultation->id} omitida: {$e->getMessage()}");
                }
            }
        });

        $path = $this->option('output')
            ?: storage_path('app/sinba/consulta-externa-'.now()->format('Ymd-His').'.txt');

        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        // El PEC exige el .TXT en ANSI (Windows-1252) con terminador CRLF
        // (spec GIIS-B015-04-11 p.49). Escribir UTF-8/LF crudo corrompería los
        // nombres acentuados en silencio; toAnsiCrlf() produce los bytes fieles.
        file_put_contents($path, $export->toAnsiCrlf(implode("\n", $lines)."\n"));

        $this->info("SINBA Consulta Externa: {$ok} fila(s) escritas a {$path}"
            .($skipped > 0 ? " ({$skipped} omitida(s) por error de layout)" : ''));

        return self::SUCCESS;
    }
}

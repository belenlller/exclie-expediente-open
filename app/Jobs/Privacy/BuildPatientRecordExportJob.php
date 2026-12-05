<?php

namespace App\Jobs\Privacy;

use App\Domain\Privacy\Services\PatientRecordCopyBuilder;
use App\Domain\Signing\Services\IssuedDocumentRenderer;
use App\Models\IssuedDocument;
use App\Models\PatientRecordExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Arma el ZIP de "Mi copia": expediente.pdf (sin SOAP), los PDF de documentos firmados visibles al paciente y los
 * archivos de resultados. Lo guarda en el disco privado (privacy.export.disk) con caducidad.
 */
class BuildPatientRecordExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(public int $exportId) {}

    public function handle(PatientRecordCopyBuilder $builder, IssuedDocumentRenderer $renderer): void
    {
        $export = PatientRecordExport::with('patient')->find($this->exportId);
        if (! $export || ! $export->patient) {
            return;
        }
        $export->update(['status' => 'running']);
        $tmp = tempnam(sys_get_temp_dir(), 'exp');

        try {
            $copy = $builder->build($export->patient);
            $zip = new ZipArchive;
            $zip->open($tmp, ZipArchive::OVERWRITE);
            $zip->addFromString('expediente.pdf', Pdf::loadView('privacy.record-copy', ['copy' => $copy])->setPaper('letter')->output());
            $zip->addFromString('LEEME.txt', $this->readme());

            $docs = IssuedDocument::whereIn('uuid', collect($copy['signed_documents'])->pluck('uuid'))->get();
            foreach ($docs as $doc) {
                try {
                    $zip->addFromString('documentos-firmados/'.Str::slug($doc->folio_display).($doc->isCancelled() ? '-CANCELADO' : '').'.pdf', $renderer->pdf($doc)->output());
                } catch (Throwable $e) {
                    // Un documento que no se pueda pintar no impide entregar el resto; queda listado en expediente.pdf.
                    Log::warning('Mi copia: documento firmado omitido', ['issued_document_id' => $doc->id, 'error' => $e->getMessage()]);
                }
            }

            foreach ($builder->results($export->patient) as $i => $r) {
                if (! $r['file']) {
                    continue;
                }
                try {
                    $bytes = Storage::disk($r['file']['disk'])->get($r['file']['path']);
                } catch (Throwable) {
                    $bytes = null;
                }
                if ($bytes !== null) {
                    $name = Str::limit(Str::slug(pathinfo((string) $r['file']['name'], PATHINFO_FILENAME)) ?: 'archivo', 60, '');
                    $ext = pathinfo((string) ($r['file']['name'] ?: $r['file']['path']), PATHINFO_EXTENSION);
                    $zip->addFromString(sprintf('resultados/%s-%02d-%s%s', $r['date'] ?? 'sin-fecha', $i + 1, $name, $ext ? ".{$ext}" : ''), $bytes);
                }
            }
            $zip->close();

            $disk = (string) config('privacy.export.disk');
            $path = "privacy-exports/{$export->patient_id}/{$export->uuid}.zip";
            Storage::disk($disk)->put($path, (string) file_get_contents($tmp));
            $export->update([
                'status' => 'ready', 'disk' => $disk, 'path' => $path, 'size_bytes' => filesize($tmp),
                'completed_at' => now(), 'expires_at' => now()->addHours((int) config('privacy.export.retention_hours')),
            ]);
        } catch (Throwable $e) {
            Log::error('Mi copia: no se pudo generar', ['export_id' => $export->id, 'error' => $e->getMessage()]);
            $export->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
        } finally {
            @unlink($tmp);
        }
    }

    private function readme(): string
    {
        return 'Copia de tu expediente clínico generada en Exclie el '.now()->format('d/m/Y H:i')." (UTC).\n\n"
            ."- expediente.pdf: tus datos, historia clínica, diagnósticos, tratamientos, vacunas y resultados.\n"
            ."- documentos-firmados/: recetas, órdenes e informes que emitió tu médico con e.firma. Cada uno trae un\n"
            ."  código QR para verificar que es auténtico.\n"
            ."- resultados/: archivos de estudios y resultados.\n\n"
            ."Las notas clínicas del médico (interrogatorio, exploración, análisis y plan) no se incluyen: son parte del\n"
            ."trabajo profesional del médico (NOM-004-SSA3-2012). Si necesitas un resumen clínico, pídeselo a tu médico.\n";
    }
}

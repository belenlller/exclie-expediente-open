<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Clinical\Actions\RequestDataExportAction;
use App\Http\Requests\StoreDataExportRequest;
use Exclie\DataExport\Models\DataExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DataExportController extends Controller
{
    /** Solicita el respaldo. Consentimiento validado en el FormRequest. */
    public function store(StoreDataExportRequest $request, RequestDataExportAction $action)
    {
        $export = $action->execute($request->user(), $request->ip(), $request->userAgent());

        return response()->json(['uuid' => $export->uuid, 'status' => $export->status->value], 202);
    }

    /** Estado del respaldo más reciente del usuario (para la barra de progreso). */
    public function status(Request $request)
    {
        $export = DataExport::query()
            ->where('owner_type', $request->user()->getMorphClass())
            ->where('owner_id', $request->user()->id)
            ->latest('id')
            ->first();

        if ($export === null) {
            return response()->json(['status' => null]);
        }

        return response()->json([
            'uuid' => $export->uuid,
            'status' => $export->status->value,
            'status_label' => $export->status->label(),
            'progress' => $export->progressPercent(),
            'records_total' => $export->records_total,
            'bytes_total' => $export->bytes_total,
            'expires_at' => $export->expires_at?->toIso8601String(),
            'downloadable' => $export->isDownloadable(),
            // Solo el dueño autenticado llega aquí (filtro por owner arriba), así que
            // exponerle SU enlace con token es correcto — sin esto no hay forma de bajar.
            'download_url' => $export->isDownloadable()
                ? route('data-export.download', ['uuid' => $export->uuid, 't' => $export->download_token])
                : null,
            // Tiempos visibles en la UI — condición de la decisión 15 (2026-08-19):
            // el vencimiento nunca debe tomar al médico por sorpresa.
            'link_ttl_minutes' => (int) config('data-export.link_ttl_minutes'),
            'single_use' => (bool) config('data-export.single_use_link'),
        ]);
    }

    /**
     * Descarga: dueño verificado + token de un solo uso + borrado tras la descarga.
     * Pasa por la app y no por URL firmada del bucket: una URL firmada no puede
     * garantizar el un-solo-uso; esta ruta sí.
     */
    public function download(Request $request, string $uuid): BinaryFileResponse
    {
        $export = DataExport::query()
            ->where('uuid', $uuid)
            ->where('owner_type', $request->user()->getMorphClass())
            ->where('owner_id', $request->user()->id)
            ->firstOrFail();

        abort_unless($export->isDownloadable(), 410, 'El enlace de descarga ya no está disponible.');
        abort_unless(hash_equals($export->download_token ?? '', (string) $request->query('t')), 403);

        $export->update([
            'downloaded_at' => now(),
            'downloaded_ip' => $request->ip(),
            'status' => \Exclie\DataExport\Enums\ExportStatus::Downloaded,
        ]);

        $disk = Storage::disk($export->disk);

        // deleteFileAfterSend: el objeto se borra en cuanto termina de servirse (decisión
        // 2026-08-19). Si la descarga se corta, data-export:purge lo barre por retención.
        // response()->download (BinaryFileResponse) y no Storage::download (StreamedResponse):
        // solo el primero sabe borrar el archivo al terminar. v1 es disco local, así que
        // path() absoluto existe.
        return response()
            ->download($disk->path($export->path), basename($export->path))
            ->deleteFileAfterSend(true);
    }
}

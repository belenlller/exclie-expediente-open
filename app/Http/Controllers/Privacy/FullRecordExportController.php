<?php

namespace App\Http\Controllers\Privacy;

use App\Domain\Privacy\Actions\DeleteFullRecordExportAction;
use App\Domain\Privacy\Actions\RecordFullRecordExportDownloadAction;
use App\Domain\Privacy\Actions\RequestFullRecordExportAction;
use App\Domain\Privacy\DTOs\RequestFullRecordExportDTO;
use App\Domain\Privacy\Services\FullRecordExport\ExportScope;
use App\Domain\Privacy\Services\FullRecordExport\PackageStorage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Privacy\StoreFullRecordExportRequest;
use App\Models\FullRecordExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * «Mi copia» del médico (Configuración → Sistema → Mi copia, `/v2/mi-copia`): pedir una copia completa y cifrada del
 * expediente, ver su avance, descargarla mientras no caduque y ver el historial. Solo quien la pidió ve sus copias.
 */
class FullRecordExportController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $scope = ExportScope::for($user);

        return Inertia::render('V2/Privacy/MiCopia', [
            'alcance' => $scope === null ? null : ['tipo' => $scope->kind, 'descripcion' => $scope->label()],
            'copias' => FullRecordExport::query()->where('user_id', $user->id)->latest('id')->limit(10)->get()
                ->map(fn (FullRecordExport $e) => $this->forScreen($e))->values(),
            'limites' => [
                'horas_enlace' => (int) config('copia-completa.link_ttl_hours'),
                'contrasena_minimo' => (int) config('copia-completa.password_min'),
                'tope_paquete' => PackageStorage::human((int) round((float) config('copia-completa.max_package_gb') * 1073741824)),
            ],
        ]);
    }

    public function store(StoreFullRecordExportRequest $request, RequestFullRecordExportAction $action): RedirectResponse
    {
        $action->execute($request->user(), RequestFullRecordExportDTO::fromRequest($request));

        return back()->with('success', 'Estamos preparando tu copia. Puedes seguir trabajando: el avance se ve aquí mismo.');
    }

    public function download(Request $request, string $uuid, RecordFullRecordExportDownloadAction $record): BinaryFileResponse
    {
        $export = $this->mine($request, $uuid);
        $this->authorize('download', $export);
        abort_unless($export->isDownloadable(), 410, 'Esta copia ya caducó o se borró del servidor. Pide una nueva.');
        $path = $export->packagePath();
        abort_unless($path !== null && is_file($path), 410, 'Esta copia ya no está en el servidor. Pide una nueva.');

        $record->execute($export, $request);

        BinaryFileResponse::trustXSendfileTypeHeader();
        $response = response()->download($path, basename($path), [
            'Content-Type' => 'application/zip',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
        $response->setPrivate();

        return $response;
    }

    public function destroy(Request $request, string $uuid, DeleteFullRecordExportAction $action): RedirectResponse
    {
        $export = $this->mine($request, $uuid);
        $this->authorize('delete', $export);
        $action->execute($export, $request);

        return back()->with('success', 'Borramos la copia del servidor. La que ya descargaste sigue siendo tuya.');
    }

    /** Solo las copias propias: la de otra persona responde 404, no 403 (no se confirma que exista). */
    private function mine(Request $request, string $uuid): FullRecordExport
    {
        return FullRecordExport::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->firstOrFail();
    }

    private function forScreen(FullRecordExport $e): array
    {
        return [
            'uuid' => $e->uuid,
            'estado' => $e->status,
            'estado_legible' => $e->statusLabel(),
            'fase' => $e->phase,
            'parte' => $e->part,
            'partes' => $e->parts_total,
            'avance' => $e->progress,
            'pacientes' => $e->patients_total,
            'pacientes_listos' => $e->patients_done,
            'archivos' => $e->files_total,
            'archivos_faltantes' => $e->files_missing,
            'tamano' => $e->bytes_total > 0 ? PackageStorage::human($e->bytes_total) : null,
            'alcance' => $e->scope,
            'pedida' => $e->created_at?->toIso8601String(),
            'lista' => $e->ready_at?->toIso8601String(),
            'caduca' => $e->expires_at?->toIso8601String(),
            'descargas' => $e->downloads_count,
            'ultima_descarga' => $e->last_downloaded_at?->toIso8601String(),
            'error' => $e->status === FullRecordExport::STATUS_FAILED ? $e->error : null,
            'descargable' => $e->isDownloadable(),
            'url_descarga' => $e->isDownloadable() ? route('v2.copia-completa.download', $e->uuid) : null,
        ];
    }
}

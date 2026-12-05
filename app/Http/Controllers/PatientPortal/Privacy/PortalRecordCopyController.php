<?php

namespace App\Http\Controllers\PatientPortal\Privacy;

use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Domain\Privacy\Actions\RequestRecordExportAction;
use App\Domain\Privacy\Services\PatientPortalRollout;
use App\Domain\Privacy\Services\PatientRecordCopyBuilder;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientRecordExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** "Mi copia": ver y descargar mi expediente (sin notas SOAP del médico), en PDF o ZIP completo. */
class PortalRecordCopyController extends Controller
{
    public function show(Request $request, PatientRecordCopyBuilder $builder): Response
    {
        $patient = $this->patient($request);
        $copy = $builder->build($patient);
        // Las rutas internas de almacenamiento no salen al navegador.
        $copy['results'] = collect($copy['results'])->map(fn ($r) => ['has_file' => (bool) $r['file']] + collect($r)->except('file')->all())->all();

        return Inertia::render('V2/PatientPortal/MyCopy', [
            'copy' => $copy,
            'exports' => PatientRecordExport::where('patient_id', $patient->id)->latest('id')->limit(5)->get()
                ->map(fn (PatientRecordExport $e) => [
                    'uuid' => $e->uuid, 'status' => $e->isReady() ? 'ready' : ($e->status === 'ready' ? 'expired' : $e->status),
                    'created_at' => $e->created_at?->toIso8601String(), 'expires_at' => $e->expires_at?->toIso8601String(),
                    'size_bytes' => $e->size_bytes,
                ]),
        ]);
    }

    public function pdf(Request $request, PatientRecordCopyBuilder $builder)
    {
        $patient = $this->patient($request);
        $pdf = Pdf::loadView('privacy.record-copy', ['copy' => $builder->build($patient)])->setPaper('letter');
        // SGSI A.8.15: la copia completa sale del sistema como archivo; queda en la bitácora de accesos.
        PatientAccessLogger::log($patient, 'download_record_copy', $request);

        return $pdf->download('mi-expediente-'.now()->format('Y-m-d').'.pdf');
    }

    public function store(Request $request, RequestRecordExportAction $action): RedirectResponse
    {
        $action->execute($request->user(), $this->patient($request));

        return back()->with('success', 'Estamos preparando tu expediente. En unos minutos aparece aquí para descargarlo.');
    }

    public function download(Request $request, string $uuid)
    {
        $patient = $this->patient($request);
        $export = PatientRecordExport::where('uuid', $uuid)->where('patient_id', $patient->id)->firstOrFail();
        abort_unless($export->isReady(), 410, 'Esta descarga ya caducó; pide una nueva.');
        $export->update(['downloaded_at' => now()]);
        PatientAccessLogger::log($patient, 'download_record_copy', $request);

        return Storage::disk($export->disk)->download($export->path, 'mi-expediente-'.$export->created_at->format('Y-m-d').'.zip');
    }

    private function patient(Request $request): Patient
    {
        return PatientPortalRollout::vaultPatientFor($request->user()) ?? abort(404);
    }
}

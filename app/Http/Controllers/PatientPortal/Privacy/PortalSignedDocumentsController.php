<?php

namespace App\Http\Controllers\PatientPortal\Privacy;

use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Domain\Privacy\Services\PatientPortalRollout;
use App\Domain\Privacy\Services\SignedDocumentCatalog;
use App\Domain\Signing\Services\IssuedDocumentRenderer;
use App\Http\Controllers\Controller;
use App\Models\IssuedDocument;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** "Mis documentos firmados": recetas, órdenes e informes con e.firma que el médico dejó visibles al paciente. */
class PortalSignedDocumentsController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(PatientPortalRollout::vaultEnabledForUser($request->user()), 404);
        $docs = SignedDocumentCatalog::forPatients($request->user()->patientRecords()->pluck('id')->all());

        return Inertia::render('V2/PatientPortal/SignedDocuments', [
            'documents' => $docs->map(fn (IssuedDocument $d) => SignedDocumentCatalog::toPortalArray($d))->values(),
        ]);
    }

    public function pdf(Request $request, string $uuid, IssuedDocumentRenderer $renderer)
    {
        abort_unless(PatientPortalRollout::vaultEnabledForUser($request->user()), 404);
        // Solo documentos del propio paciente y marcados visibles; cualquier otro caso es 404 (no revela existencia).
        $doc = IssuedDocument::where('uuid', $uuid)->where('patient_visible', true)
            ->whereIn('patient_id', $request->user()->patientRecords()->pluck('id'))->firstOrFail();
        PatientAccessLogger::log((int) $doc->patient_id, 'portal_signed_document', $request);

        return $renderer->pdf($doc)->download($doc->folio_display.'.pdf');
    }
}

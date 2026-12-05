<?php

namespace App\Http\Controllers\Signing;

use App\Domain\Signing\Actions\CancelIssuedDocumentAction;
use App\Domain\Signing\Actions\IssuePrescriptionAction;
use App\Domain\Signing\Services\ComplianceRollout;
use App\Domain\Signing\Services\IssuedDocumentRenderer;
use App\Domain\Signing\Services\UnlockVault;
use App\Http\Controllers\Controller;
use App\Http\Requests\Signing\CancelIssuedDocumentRequest;
use App\Models\Consultation;
use App\Models\IssuedDocument;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Emitir (firmar), ver PDF y cancelar documentos clínicos firmados. */
class IssuedDocumentController extends Controller
{
    public function issuePrescription(Request $request, Consultation $consultation, UnlockVault $vault, IssuePrescriptionAction $action): JsonResponse
    {
        $user = $request->user();
        abort_unless(ComplianceRollout::enabledFor($user) && $user->hasAnyRole(['Médico', 'Super Admin']), 403);
        abort_unless(Patient::visibleTo($user)->whereKey($consultation->patient_id)->exists(), 404);
        // H12 (2026-11-28): la receta de la consulta la firma su autor o el médico titular, igual que la nota.
        abort_unless($user->can('addendum', $consultation), 403, 'Solo el autor de la consulta o el médico titular firman la receta.');

        $open = $vault->current($user, $request);
        if (! $open) {
            return response()->json(['message' => 'Desbloquea tu e.firma para firmar.', 'locked' => true], 423);
        }

        $docs = $action->execute($user, $consultation, $open['credential'], $open['certificate'], $open['unlock']);

        return response()->json(['documents' => collect($docs)->map(fn (IssuedDocument $d) => [
            'uuid' => $d->uuid,
            'folio' => $d->folio_display,
            'pdf_url' => route('issued-documents.pdf', $d),
            'verify_url' => $d->verificationUrl(),
        ])->all()]);
    }

    public function pdf(Request $request, IssuedDocument $issuedDocument, IssuedDocumentRenderer $renderer)
    {
        abort_unless($this->canView($request, $issuedDocument), 404);

        return $renderer->pdf($issuedDocument)->stream($issuedDocument->folio_display.'.pdf');
    }

    public function cancel(CancelIssuedDocumentRequest $request, IssuedDocument $issuedDocument, UnlockVault $vault, CancelIssuedDocumentAction $action): JsonResponse
    {
        $open = $vault->current($request->user(), $request);
        if (! $open) {
            return response()->json(['message' => 'Desbloquea tu e.firma para cancelar.', 'locked' => true], 423);
        }
        $doc = $action->execute($request->user(), $issuedDocument, (string) $request->input('reason'), $open['credential']);

        return response()->json(['status' => $doc->status]);
    }

    private function canView(Request $request, IssuedDocument $doc): bool
    {
        $user = $request->user();
        if ((int) $doc->issuer_user_id === (int) $user->id) {
            return true;
        }
        if ($doc->patient_visible && $user->hasRole('Paciente') && $user->patientRecords()->whereKey($doc->patient_id)->exists()) {
            return true;
        }

        return ! $user->hasRole('Paciente') && Patient::visibleTo($user)->whereKey($doc->patient_id)->exists();
    }
}

<?php

namespace App\Http\Controllers\Signing;

use App\Domain\Signing\Actions\IssueDocumentAction;
use App\Domain\Signing\DTOs\IssueSignedDocumentDTO;
use App\Domain\Signing\Services\ComplianceRollout;
use App\Domain\Signing\Services\DocumentTypes;
use App\Domain\Signing\Services\UnlockVault;
use App\Http\Controllers\Controller;
use App\Http\Requests\Signing\IssueBiosignalReportRequest;
use App\Http\Requests\Signing\IssueNarrativeDocumentRequest;
use App\Http\Requests\Signing\IssueSignedDocumentRequest;
use App\Models\BiosignalStudy;
use App\Models\Consultation;
use App\Models\IssuedDocument;
use App\Models\Patient;
use App\Models\RadiologyReport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Emitir con e.firma los documentos distintos de la receta (Cumplimiento 2026, Fases 2.5, 5 y 6) y listarlos. */
class SignedDocumentController extends Controller
{
    private const SOURCES = ['consulta' => Consultation::class, 'radiologia' => RadiologyReport::class, 'biosenales' => BiosignalStudy::class];

    public function studyOrder(IssueSignedDocumentRequest $request, Consultation $consultation): JsonResponse
    {
        // H12 (2026-11-28): sobre la consulta firma su autor o el médico titular, igual que la nota.
        abort_unless($request->user()->can('addendum', $consultation), 403, 'Solo el autor de la consulta o el médico titular firman documentos sobre ella.');

        return $this->issue($request, 'study_order', $consultation, $consultation->patient_id);
    }

    public function consultationNote(IssueSignedDocumentRequest $request, Consultation $consultation): JsonResponse
    {
        // NOM-004: la nota la firma su autor o el médico titular (misma regla que los addendums).
        abort_unless($request->user()->can('addendum', $consultation), 403, 'Solo el autor de la consulta o el médico titular firman la nota.');

        return $this->issue($request, 'consultation_note', $consultation, $consultation->patient_id);
    }

    public function narrative(IssueNarrativeDocumentRequest $request, Consultation $consultation, string $type): JsonResponse
    {
        // H12 (2026-11-28): informe, referencia y constancia sobre la consulta: su autor o el médico titular.
        abort_unless($request->user()->can('addendum', $consultation), 403, 'Solo el autor de la consulta o el médico titular firman documentos sobre ella.');

        return $this->issue($request, DocumentTypes::NARRATIVE_SLUGS[$type], $consultation, $consultation->patient_id);
    }

    public function radiology(IssueSignedDocumentRequest $request, Patient $patient, RadiologyReport $report): JsonResponse
    {
        abort_unless((int) $report->patient_id === (int) $patient->id, 404);

        return $this->issue($request, 'radiology_report', $report, $patient->id);
    }

    public function biosignal(IssueBiosignalReportRequest $request, Patient $patient, BiosignalStudy $biosignal): JsonResponse
    {
        abort_unless((int) $biosignal->patient_id === (int) $patient->id, 404);

        return $this->issue($request, 'biosignal_report', $biosignal, $patient->id);
    }

    /** Documentos firmados de una consulta, informe radiológico o estudio de bioseñales (para el médico). */
    public function bySource(Request $request, string $kind, int $id): JsonResponse
    {
        $user = $request->user();
        abort_unless(ComplianceRollout::enabledFor($user) && ! $user->hasRole('Paciente'), 403);
        $source = (self::SOURCES[$kind])::query()->findOrFail($id);
        abort_unless(Patient::visibleTo($user)->whereKey($source->patient_id)->exists(), 404);

        $docs = IssuedDocument::where('source_type', $source::class)->where('source_id', $source->getKey())->latest('id')->get();

        return response()->json(['documents' => $docs->map(fn (IssuedDocument $d) => $this->present($d))->all()]);
    }

    private function issue(IssueSignedDocumentRequest $request, string $type, Model $source, int $patientId): JsonResponse
    {
        $user = $request->user();
        abort_unless(Patient::visibleTo($user)->whereKey($patientId)->exists(), 404);
        $open = app(UnlockVault::class)->current($user, $request);
        if (! $open) {
            return response()->json(['message' => 'Desbloquea tu e.firma para firmar.', 'locked' => true], 423);
        }

        $dto = IssueSignedDocumentDTO::fromRequest($request, $type);
        $doc = app(IssueDocumentAction::class)->execute($user, DocumentTypes::snapshotter($dto->type), $source, $dto->input, $open);

        return response()->json(['documents' => [$this->present($doc)]]);
    }

    private function present(IssuedDocument $d): array
    {
        return [
            'uuid' => $d->uuid,
            'type' => $d->type,
            'label' => DocumentTypes::label($d->type),
            'folio' => $d->folio_display,
            'status' => $d->status,
            'issued_at' => $d->issued_at?->toIso8601String(),
            'cancellation_reason' => $d->cancellation_reason,
            'patient_visible' => $d->patient_visible,
            'pdf_url' => route('issued-documents.pdf', $d),
            'verify_url' => $d->verificationUrl(),
        ];
    }
}

<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Actions\GenerateRadiologyReportAction;
use App\Domain\Clinical\Actions\SignRadiologyReportAction;
use App\Domain\Clinical\DTOs\GenerateRadiologyReportDTO;
use App\Domain\Clinical\DTOs\UpdateRadiologyReportDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\GenerateRadiologyReportRequest;
use App\Http\Requests\Clinical\UpdateRadiologyReportRequest;
use App\Models\Patient;
use App\Models\RadiologyReport;
use App\Models\RadiologyReportAmendment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RadiologyReportController extends Controller
{
    public function index(Patient $patient): JsonResponse
    {
        $reports = $patient->radiologyReports()->with(['signedBy', 'reviewedBy'])->latest()->get();

        return response()->json(['success' => true, 'reports' => $reports]);
    }

    public function generate(GenerateRadiologyReportRequest $request, Patient $patient): JsonResponse
    {
        $dto = GenerateRadiologyReportDTO::fromRequest($request);

        try {
            $report = app(GenerateRadiologyReportAction::class)->execute($dto);
        } catch (\App\Domain\Clinical\Exceptions\RadiologyGenerationException $e) {
            // B5 (2026-11-29): «el modelo está despertando» y la oposición del paciente son textos para el usuario; el
            // resto puede traer el texto de error del proveedor (dirección, proyecto): genérico y detalle al registro.
            $paraUsuario = $e->warming || $e->getMessage() === \App\Ai\Privacy\PatientAiGuard::MESSAGE;
            if (! $paraUsuario) {
                \App\Support\SafeClientError::log('Radiología IA: no se generó el reporte', $e, ['patient_id' => $patient->id]);
            }

            return response()->json([
                'success' => false,
                'warming' => $e->warming,
                'message' => $paraUsuario ? $e->getMessage() : 'No se pudo generar el reporte IA; intenta de nuevo en un momento.',
            ], 503);
        }

        return response()->json(['success' => true, 'report' => $report->load(['signedBy', 'reviewedBy'])]);
    }

    /**
     * F2 Imagen de la Mujer: informe combinado (p. ej. masto + US) con
     * síntesis Opus 5.5 sobre los reportes de percepción del episodio.
     */
    public function combo(\App\Http\Requests\Clinical\SynthesizeRadiologyComboRequest $request, Patient $patient): JsonResponse
    {
        try {
            $report = app(\App\Domain\Clinical\Actions\SynthesizeRadiologyComboAction::class)->execute(
                $patient,
                $request->user(),
                $request->input('report_ids', []) ?? [],
                $request->input('clinical_info'),
            );
        } catch (\InvalidArgumentException $e) {
            // Los de la Action son textos para el usuario («Se necesitan al menos 2 reportes…»).
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            // B5 (2026-11-29): aquí caen el proveedor y la base de datos (QueryException): genérico y detalle al registro.
            \App\Support\SafeClientError::log('Radiología IA: no se generó el informe combinado', $e, ['patient_id' => $patient->id]);

            return response()->json([
                'success' => false,
                'message' => \App\Support\SafeClientError::message($e, 'La síntesis IA no está disponible en este momento; intenta de nuevo.'),
            ], 503);
        }

        return response()->json(['success' => true, 'report' => $report->load(['signedBy', 'reviewedBy'])]);
    }

    /**
     * Despierta el endpoint MedGemma (scale-to-zero) cuando el médico abre el
     * panel de radiología, para que al generar ya esté caliente. Fire-and-forget.
     */
    public function warmup(): JsonResponse
    {
        dispatch(function () {
            app(\App\Domain\Clinical\Services\MedGemmaRadiologyService::class)->warmup();
        })->afterResponse();

        return response()->json(['success' => true]);
    }

    public function show(Patient $patient, RadiologyReport $report): JsonResponse
    {
        $this->ensureReportOfPatient($patient, $report);
        $report->load(['signedBy', 'reviewedBy', 'amendments.amendedBy']);

        return response()->json(['success' => true, 'report' => $report]);
    }

    public function update(UpdateRadiologyReportRequest $request, Patient $patient, RadiologyReport $report): JsonResponse
    {
        $this->ensureReportOfPatient($patient, $report);
        $dto = UpdateRadiologyReportDTO::fromRequest($request);
        $report->update($dto->toArray());

        return response()->json(['success' => true, 'report' => $report->fresh(['signedBy', 'reviewedBy'])]);
    }

    public function sign(Request $request, Patient $patient, RadiologyReport $report): JsonResponse
    {
        // Firma = aval del médico (NOM-229 7.4.1). Solo un médico con acceso al paciente; nunca asistentes.
        $this->ensureReportOfPatient($patient, $report);
        abort_unless($request->user()->hasAnyRole(['Médico', 'Super Admin']), 403, 'Solo un médico puede firmar el informe.');
        abort_unless($report->canBeEdited(), 422, 'El informe ya está firmado.');
        $report = app(SignRadiologyReportAction::class)->execute($report, $request->user());

        // Procedencia "redactado con IA": el borrador lo generó MedGemma y el médico lo firmó.
        if ($report->generated_by === 'ai') {
            \App\Domain\Clinical\Services\AiProvenanceRecorder::record(
                $report, 'radiology_report', $request->user()->id, $patient->id, (int) $patient->organization_id,
                model: $report->ai_model, provider: 'vertex-medgemma', source: 'radiologia', ip: $request->ip(),
            );
        }

        return response()->json(['success' => true, 'report' => $report->load(['signedBy', 'reviewedBy'])]);
    }

    public function amend(Request $request, Patient $patient, RadiologyReport $report): JsonResponse
    {
        $this->ensureReportOfPatient($patient, $report);
        abort_unless($request->user()->hasAnyRole(['Médico', 'Super Admin']), 403, 'Solo un médico puede hacer adendas al informe.');
        $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'new_findings' => ['nullable', 'string', 'max:10000'],
            'new_impression' => ['nullable', 'string', 'max:5000'],
        ]);

        $amendment = DB::transaction(function () use ($request, $report) {
            $amendment = RadiologyReportAmendment::create([
                'radiology_report_id' => $report->id,
                'amended_by_user_id' => $request->user()->id,
                'reason' => $request->input('reason'),
                'previous_findings' => $report->findings_text,
                'new_findings' => $request->input('new_findings'),
                'previous_impression' => $report->impression_text,
                'new_impression' => $request->input('new_impression'),
            ]);

            $updateData = ['status' => 'amended'];
            if ($request->filled('new_findings')) {
                $updateData['findings_text'] = $request->input('new_findings');
            }
            if ($request->filled('new_impression')) {
                $updateData['impression_text'] = $request->input('new_impression');
            }
            $report->update($updateData);

            return $amendment;
        }, attempts: 3);

        return response()->json([
            'success' => true,
            'report' => $report->fresh(['signedBy', 'reviewedBy', 'amendments.amendedBy']),
            'amendment' => $amendment->load('amendedBy'),
        ]);
    }

    /** El {report} de la URL debe ser del {patient} (al que el middleware ya validó acceso); si no, 404. */
    private function ensureReportOfPatient(Patient $patient, RadiologyReport $report): void
    {
        abort_unless((int) $report->patient_id === (int) $patient->id, 404);
    }
}

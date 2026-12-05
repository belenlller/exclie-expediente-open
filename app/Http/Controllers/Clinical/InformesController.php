<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Domain\Clinical\Services\InformesAseguradoraService;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Http\Requests\Clinical\GenerateInsuranceReportRequest;
use App\Models\Consultation;
use App\Models\ConsultationInsuranceReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class InformesController extends ClinicalBaseController
{
    public function index(Consultation $consultation): JsonResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $consultation->organization_id === $orgId, 404);
        abort_unless(request()->user()->can('readRecord', $consultation), 404); // H14: mismo piso que H8

        $aseguradoras = collect(InformesAseguradoraService::AVAILABLE)->map(fn ($config, $key) => [
            'key' => $key,
            'name' => $config['name'],
            'fields_count' => InformesAseguradoraService::fieldsCount($config),
            'status' => InformesAseguradoraService::statusOf($key),
        ])->values();

        $generated = ConsultationInsuranceReport::where('consultation_id', $consultation->id)
            ->latest()
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'aseguradora_key' => $r->aseguradora_key,
                'aseguradora_name' => $r->aseguradora_name,
                'fields_filled' => $r->fields_filled,
                'fields_total' => $r->fields_total,
                'ai_model' => $r->ai_model,
                'created_at' => $r->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            ]);

        return response()->json([
            'aseguradoras' => $aseguradoras,
            'generated' => $generated,
        ]);
    }

    public function generate(GenerateInsuranceReportRequest $request, Consultation $consultation, InformesAseguradoraService $service): JsonResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $consultation->organization_id === $orgId, 404);
        abort_unless($request->user()->can('view', $consultation), 403);

        $aseguradora = $request->validated('aseguradora');
        $ids = collect($request->validated('consultation_ids') ?? [])->map(fn ($id) => (int) $id)->push($consultation->id)->unique();
        abort_if($ids->count() > InformesAseguradoraService::MAX_CONSULTATIONS, 422, 'Selecciona como máximo '.InformesAseguradoraService::MAX_CONSULTATIONS.' consultas.');

        $evolution = Consultation::query()
            ->whereIn('id', $ids->reject(fn ($id) => $id === $consultation->id))
            ->where('patient_id', $consultation->patient_id)
            ->where('organization_id', $orgId)
            ->get();
        abort_unless($evolution->count() === $ids->count() - 1, 422, 'Alguna consulta seleccionada no pertenece a este paciente.');
        abort_unless($evolution->every(fn ($c) => $request->user()->can('view', $c)), 403);

        $consultation->load('diagnoses')->loadCount('prescriptions');
        $check = InformesAseguradoraService::completeness($consultation);
        if (! $check['diagnostico']) {
            return response()->json([
                'success' => false,
                'error' => 'La consulta principal no tiene diagnóstico (ni codificado ni en Análisis). Captúrelo o elija otra consulta como principal.',
            ], 422);
        }

        if (! app(\App\Ai\Privacy\PatientAiGuard::class)->allows($consultation->patient)) {
            return response()->json(['success' => false, 'error' => \App\Ai\Privacy\PatientAiGuard::MESSAGE], 403);
        }

        try {
            $dossier = $service->buildDossier(
                $consultation,
                $evolution,
                $request->validated('onset_date'),
                $request->validated('code_preference') ?? 'auto',
            );
            $result = $service->fillWithOpus($dossier, $aseguradora);
            $pdfPath = $service->generatePDF($result['pdf_values'], $aseguradora, $consultation->id);

            $usage = $service->getLastUsage();
            if ($usage) {
                app(AiUsageTracker::class)->trackGeminiUsage(
                    user: $request->user(),
                    usageData: $usage,
                    feature: AiFeature::INFORME_ASEGURADORA,
                    modelString: $service->getLastModel() ?? config('services.gemini.model'),
                    context: "informe:{$aseguradora},consulta:{$consultation->id}",
                    responseTimeMs: (int) ($usage['responseMs'] ?? 0),
                );
            }

            $patientName = $consultation->patient
                ? str_replace(' ', '_', trim("{$consultation->patient->first_name}_{$consultation->patient->paternal_last_name}"))
                : 'paciente';

            $report = ConsultationInsuranceReport::create([
                'consultation_id' => $consultation->id,
                'user_id' => $request->user()->id,
                'aseguradora_key' => $aseguradora,
                'aseguradora_name' => InformesAseguradoraService::AVAILABLE[$aseguradora]['name'],
                'pdf_path' => str_replace(storage_path('app/'), '', $pdfPath),
                'pdf_filename' => "informe_{$aseguradora}_{$patientName}.pdf",
                'fields_total' => count($result['campos']),
                'fields_filled' => count(array_filter($result['campos'], fn ($v) => $v !== '' && $v !== 'Off')),
                'ai_model' => $service->getLastModel(),
                'input_tokens' => $usage['promptTokenCount'] ?? 0,
                'output_tokens' => $usage['candidatesTokenCount'] ?? 0,
                'meta' => [
                    'principal_consultation_id' => $consultation->id,
                    'evolution_consultation_ids' => $evolution->pluck('id')->values()->all(),
                    'onset_date' => $request->validated('onset_date'),
                    'code_preference' => $request->validated('code_preference') ?? 'auto',
                    'principal_completeness' => $check,
                    'diagnosticos' => $result['diagnosticos'],
                    'fecha_inicio_padecimiento' => $result['fecha_inicio_padecimiento'],
                    'faltantes' => $result['faltantes'],
                    'advertencias' => $result['advertencias'],
                ],
            ]);

            return response()->json([
                'success' => true,
                'report_id' => $report->id,
                'download_url' => route('clinical.consultations.informes.download', $report->id),
                'aseguradora' => $report->aseguradora_name,
                'fields_filled' => $report->fields_filled,
                'fields_total' => $report->fields_total,
                'ai_model' => $report->ai_model,
                'diagnosticos' => $result['diagnosticos'],
                'fecha_inicio_padecimiento' => $result['fecha_inicio_padecimiento'],
                'faltantes' => $result['faltantes'],
                'advertencias' => $result['advertencias'],
            ]);
        } catch (\Throwable $e) {
            // B5 (2026-11-29): mensaje para el usuario o genérico; el detalle, al registro sin SQL con valores.
            \App\Support\SafeClientError::log('InformesController: generation failed', $e, [
                'aseguradora' => $aseguradora,
                'consultation_id' => $consultation->id,
            ]);

            return response()->json([
                'success' => false,
                'error' => 'No se pudo generar el informe: '.\App\Support\SafeClientError::message($e, 'intenta de nuevo más tarde.'),
            ], 422);
        }
    }

    public function download(ConsultationInsuranceReport $report): mixed
    {
        $orgId = $this->currentOrganizationId();
        $consultation = $report->consultation;
        abort_unless($consultation && (int) $consultation->organization_id === $orgId, 404);
        // H8 (2026-11-28): paciente visible para quien descarga, además del establecimiento.
        abort_unless(request()->user()->can('readRecord', $consultation), 404);

        $fullPath = storage_path('app/'.$report->pdf_path);
        abort_unless(file_exists($fullPath), 404, 'PDF no encontrado');

        PatientAccessLogger::log((int) $report->consultation->patient_id, 'download_insurance_report', request());

        return response()->download($fullPath, $report->pdf_filename, ['Content-Type' => 'application/pdf']);
    }

    public function destroy(ConsultationInsuranceReport $report): JsonResponse
    {
        $orgId = $this->currentOrganizationId();
        $consultation = $report->consultation;
        abort_unless($consultation && (int) $consultation->organization_id === $orgId, 404);
        // H5 (2026-11-28): borra el informe quien lo generó o quien puede editar la consulta (autor o médico titular).
        $user = request()->user();
        abort_unless((int) $report->user_id === (int) $user->id || $user->can('update', $consultation), 403,
            'Solo quien generó el informe, quien escribió la consulta o su médico titular puede borrarlo.');

        $fullPath = storage_path('app/'.$report->pdf_path);
        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }

        $report->delete();

        return response()->json(['success' => true]);
    }
}

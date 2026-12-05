<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Domain\Clinical\Actions\StoreClinicalResultAction;
use App\Domain\Clinical\Actions\UpdateClinicalResultAction;
use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\LabResultAiService;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Http\Requests\Clinical\StoreClinicalResultRequest;
use App\Http\Requests\Clinical\UpdateClinicalResultRequest;
use App\Models\ClinicalResult;
use App\Models\Patient;
use App\Models\StoredFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ClinicalResultController extends ClinicalBaseController
{
    public function index(): Response
    {
        $orgId = $this->currentOrganizationId();

        $results = ClinicalResult::query()
            ->where('organization_id', $orgId)
            ->with([
                'patient:id,first_name,paternal_last_name,maternal_last_name',
                'file:id,original_name,mime_type,path,disk',
            ])
            ->orderByDesc('observed_at')
            ->get([
                'id',
                'patient_id',
                'title',
                'result_text',
                'observed_at',
                'file_id',
                'created_at',
                'updated_at',
            ]);

        $patients = Patient::query()
            ->where('organization_id', $orgId)
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'paternal_last_name', 'maternal_last_name']);

        return Inertia::render('Clinical/Results/Index', [
            'results' => $results,
            'patients' => $patients,
        ]);
    }

    public function store(StoreClinicalResultRequest $request, StoreClinicalResultAction $action): RedirectResponse
    {
        $clinicalResult = $action->execute($request->validated(), $this->currentOrganizationId(), auth()->id(), $request->file('file'));
        ClinicalAuditLogger::log('clinical_result.created', $clinicalResult, $request, ['paciente_id' => (int) $clinicalResult->patient_id]);

        return redirect()->back()
            ->with('success', 'Resultado clínico guardado exitosamente.')
            ->with('clinicalResult', ['id' => $clinicalResult->id, 'patient_id' => $clinicalResult->patient_id]);
    }

    public function update(UpdateClinicalResultRequest $request, ClinicalResult $result, UpdateClinicalResultAction $action): RedirectResponse
    {
        // Autorización en UpdateClinicalResultRequest (ClinicalResultPolicy::update), antes de validar.
        $action->execute($result, $request->validated(), auth()->id(), $request->file('file'));
        ClinicalAuditLogger::log('clinical_result.updated', $result, $request, [
            'paciente_id' => (int) $result->patient_id,
            'campos' => array_values(array_diff(array_keys($result->getChanges()), ['updated_at'])),
        ]);

        return redirect()->back()->with('success', 'Resultado clínico actualizado exitosamente.');
    }

    public function destroy(ClinicalResult $result): RedirectResponse
    {
        // Defecto del 2026-11-29: borraba resultado y archivo sin comparar establecimiento ni paciente.
        $this->authorize('delete', $result);

        if ($result->file_id) {
            $file = StoredFile::find($result->file_id);
            if ($file) {
                Storage::disk($file->disk)->delete($file->path);
                $file->delete();
            }
        }

        $result->delete();
        ClinicalAuditLogger::log('clinical_result.deleted', $result, request(), [
            'paciente_id' => (int) $result->patient_id,
            'con_archivo' => (bool) $result->file_id,
        ]);

        return redirect()->back()
            ->with('success', 'Resultado clínico eliminado exitosamente.');
    }

    public function download(ClinicalResult $result)
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $result->organization_id === $orgId, 404);

        $result->loadMissing(['patient', 'file']);
        $this->ensureUserCanAccessPatient($result->patient);

        $file = $result->file;
        abort_unless($file, 404);

        $disk = $file->disk ?? 'public';
        $path = $file->path;

        if (! $path || ! Storage::disk($disk)->exists($path)) {
            abort(404, 'El archivo no está disponible.');
        }

        PatientAccessLogger::log($result->patient ?? (int) $result->patient_id, 'download_clinical_result', request());

        $downloadName = $file->original_name ?: ($result->title.'.pdf');
        $headers = [];
        if (! empty($file->mime_type)) {
            $headers['Content-Type'] = $file->mime_type;
        }

        return Storage::disk($disk)->response($path, $downloadName, $headers);
    }

    public function summarize(ClinicalResult $result, LabResultAiService $aiService): JsonResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $result->organization_id === $orgId, 404);

        $result->loadMissing(['patient', 'patient.doctors', 'file']);
        $this->ensureUserCanAccessPatient($result->patient);

        $force = request()->boolean('force', false);
        $notesHash = hash('sha256', (string) ($result->result_text ?? ''));

        $isCacheValid = ! $force
            && ! empty($result->ai_summary_text)
            && (int) ($result->ai_summary_file_id ?? 0) === (int) ($result->file_id ?? 0)
            && (string) ($result->ai_summary_result_text_hash ?? '') === $notesHash;

        if ($isCacheValid) {
            return response()->json([
                'success' => true,
                'summary' => $result->ai_summary_text,
                'cached' => true,
                'model' => $result->ai_summary_model ?: config('services.gemini.model'),
                'generated_at' => optional($result->ai_summary_generated_at)->toIso8601String(),
            ]);
        }

        try {
            $summary = $aiService->summarize($result);
            $usedModel = $aiService->getLastUsedModel() ?: config('services.gemini.model');

            if ($usage = $aiService->getLastUsage()) {
                app(AiUsageTracker::class)->trackGeminiUsage(
                    user: request()->user(),
                    usageData: $usage,
                    feature: AiFeature::LAB_SUMMARY,
                    modelString: $usedModel,
                    context: "resultado:{$result->id},paciente:{$result->patient_id}",
                );
            }

            $result->forceFill([
                'ai_summary_text' => $summary,
                'ai_summary_model' => $usedModel,
                'ai_summary_generated_at' => Carbon::now(),
                'ai_summary_generated_by_user_id' => auth()->id(),
                'ai_summary_file_id' => $result->file_id,
                'ai_summary_result_text_hash' => $notesHash,
            ])->save();
            // El resumen lo escribe la IA (Gemini) con el archivo y las notas del resultado: queda quién lo pidió.
            ClinicalAuditLogger::log('clinical_result.ai_summary', $result, request(), [
                'paciente_id' => (int) $result->patient_id,
                'via' => 'resumen_ia',
            ]);

            return response()->json([
                'success' => true,
                'summary' => $summary,
                'cached' => false,
                'model' => $usedModel,
            ]);
        } catch (\Throwable $exception) {
            // B5 (2026-11-29): al cliente, solo los mensajes escritos para el usuario; el detalle, al registro sin SQL con
            // valores (SafeClientError).
            \App\Support\SafeClientError::log('LabResult AI summary failed', $exception, [
                'result_id' => $result->id,
                'user_id' => auth()->id(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'No se pudo generar el resumen con IA. '.\App\Support\SafeClientError::message($exception, 'Intenta de nuevo más tarde.'),
            ], 422);
        }
    }

    private function ensureUserCanAccessPatient(Patient $patient): void
    {
        $userId = $this->getPatientFilterUserId();

        if ($userId === null) {
            return;
        }

        $hasAccess = (int) $patient->created_by_user_id === $userId
            || $patient->doctors()
                ->where('users.id', $userId)
                ->exists();

        abort_unless($hasAccess, 403);
    }
}

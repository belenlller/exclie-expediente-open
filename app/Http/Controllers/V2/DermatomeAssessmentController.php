<?php

namespace App\Http\Controllers\V2;

use App\Domain\Clinical\Actions\Dermatomes\AddMarkAction;
use App\Domain\Clinical\Actions\Dermatomes\CreateDermatomeAssessmentAction;
use App\Domain\Clinical\Actions\Dermatomes\DeleteMarkAction;
use App\Domain\Clinical\Actions\Dermatomes\SignDermatomeAssessmentAction;
use App\Domain\Clinical\Actions\Dermatomes\UpdateDermatomeAssessmentAction;
use App\Domain\Clinical\Actions\Dermatomes\UpdateMarkAction;
use App\Domain\Clinical\DTOs\Dermatomes\CreateDermatomeAssessmentDTO;
use App\Domain\Clinical\DTOs\Dermatomes\DermatomeMarkDTO;
use App\Domain\Clinical\Services\DermatomeAiService;
use App\Domain\Clinical\Services\DermatomeSnapshotRenderer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\StoreDermatomeAssessmentRequest;
use App\Http\Requests\Clinical\StoreDermatomeMarkRequest;
use App\Http\Requests\Clinical\UpdateDermatomeAssessmentRequest;
use App\Http\Requests\Clinical\UpdateDermatomeMarkRequest;
use App\Models\Consultation;
use App\Models\DermatomeAssessment;
use App\Models\DermatomeAssessmentMark;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class DermatomeAssessmentController extends Controller
{
    /**
     * Todas las evaluaciones del PACIENTE (más recientes primero).
     * Cada evolución o nuevo hallazgo es una evaluación independiente, así que
     * el expediente acumula el historial completo del mapa corporal.
     */
    public function indexByPatient(Patient $patient): JsonResponse
    {
        $this->authorize('viewAny', [DermatomeAssessment::class, $patient]);

        $assessments = DermatomeAssessment::query()
            ->where('patient_id', $patient->id)
            ->with(['marks.dermatome', 'doctor:id,name', 'signedBy:id,name', 'consultation:id,consulted_at,reason'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $assessments]);
    }

    /**
     * Crear una evaluación en el expediente del paciente.
     * `consultation_id` es opcional: el médico elige a qué consulta anclarla.
     */
    public function storeForPatient(StoreDermatomeAssessmentRequest $request, Patient $patient, CreateDermatomeAssessmentAction $action): JsonResponse
    {
        $this->authorize('create', [DermatomeAssessment::class, $patient]);

        $user = $request->user();

        $consultationId = $request->input('consultation_id');
        if ($consultationId) {
            // La consulta debe ser del mismo paciente: evita anclar el mapa de
            // un paciente al expediente de otro.
            $pertenece = Consultation::where('id', $consultationId)
                ->where('patient_id', $patient->id)
                ->exists();

            if (! $pertenece) {
                return response()->json([
                    'message' => 'La consulta seleccionada no pertenece a este paciente.',
                ], 422);
            }
        }

        $dto = CreateDermatomeAssessmentDTO::fromRequest(
            $request,
            patientId: $patient->id,
            doctorId: $user->id,
            organizationId: $patient->organization_id ?? $user->current_organization_id,
            figure: $this->guessFigureFromPatient($patient),
            consultationId: $consultationId,
        );

        $assessment = $action->execute($dto);

        return response()->json([
            'data' => $assessment->load(['marks.dermatome', 'doctor:id,name', 'consultation:id,consulted_at,reason']),
        ], 201);
    }

    /**
     * Index all assessments for a consultation (cronological).
     */
    public function index(Consultation $consultation): JsonResponse
    {
        abort_unless($consultation->patient !== null, 404);
        $this->authorize('viewAny', [DermatomeAssessment::class, $consultation->patient]);

        $assessments = $consultation->dermatomeAssessments()
            ->with(['marks.dermatome', 'doctor:id,name', 'signedBy:id,name'])
            ->orderBy('created_at')
            ->get();

        return response()->json(['data' => $assessments]);
    }

    /**
     * Create new assessment associated with a consultation.
     * Auto-detects figure from patient.gender if not provided.
     */
    public function store(StoreDermatomeAssessmentRequest $request, Consultation $consultation, CreateDermatomeAssessmentAction $action): JsonResponse
    {
        abort_unless($consultation->patient !== null, 404);
        $this->authorize('create', [DermatomeAssessment::class, $consultation->patient]);

        $user = $request->user();
        $figure = $request->input('figure') ?: $this->guessFigure($consultation);

        $dto = CreateDermatomeAssessmentDTO::fromRequest(
            $request,
            patientId: $consultation->patient_id,
            doctorId: $user->id,
            organizationId: $consultation->organization_id ?? $user->current_organization_id,
            figure: $figure,
            consultationId: $consultation->id,
        );

        $assessment = $action->execute($dto);

        return response()->json(['data' => $assessment->load('marks.dermatome')], 201);
    }

    /**
     * Update non-immutable assessment metadata + pencil layers + snapshot.
     */
    public function update(UpdateDermatomeAssessmentRequest $request, DermatomeAssessment $assessment, UpdateDermatomeAssessmentAction $action): JsonResponse
    {
        $this->authorize('update', $assessment);

        $assessment = $action->execute($assessment, $request->validated());
        return response()->json(['data' => $assessment->load('marks.dermatome')]);
    }

    /**
     * Sign and freeze the assessment (immutable post-firma, NOM-004).
     *
     * Optional snapshot fields:
     *   - snapshot_data_url: data:image/png;base64,… composite SVG+pencil
     *   - snapshot_width / snapshot_height: dimensions in px
     *   - pencil_layers: { strokes: [...] } JSON for re-render
     */
    public function sign(Request $request, DermatomeAssessment $assessment, SignDermatomeAssessmentAction $action, DermatomeSnapshotRenderer $renderer): JsonResponse
    {
        $this->authorize('sign', $assessment);

        // El snapshot lo compone el SERVIDOR: el cliente ya no manda imagen ni
        // dimensiones. Eso también cierra el desajuste que dejaba
        // snapshot_width/height siempre en NULL (el controller enviaba
        // 'snapshot_width' y la Action leía 'width').
        $snapshot = null;
        $meta = [];

        try {
            $render = $renderer->render($assessment);
            if ($render !== null) {
                $snapshot = $render['png'];
                $meta = ['width' => $render['width'], 'height' => $render['height']];
            }
        } catch (\Throwable $e) {
            Log::warning('Dermatomas: no se pudo componer el snapshot', [
                'assessment_id' => $assessment->id, 'error' => $e->getMessage(),
            ]);
        }

        // Si el snapshot falla la firma procede igual: el registro inmutable son
        // las marcas y la nota, no la imagen.
        $assessment = $action->execute($assessment, $request->user(), $snapshot, $meta);

        return response()->json(['data' => $assessment->load('marks.dermatome', 'consultationImage')]);
    }

    /**
     * Soft-delete (only if not signed).
     */
    public function destroy(DermatomeAssessment $assessment): JsonResponse
    {
        $this->authorize('delete', $assessment);

        if ($assessment->immutable) {
            return response()->json(['message' => 'Assessment firmado no puede ser eliminado.'], 422);
        }
        $assessment->delete();
        return response()->json(null, 204);
    }

    /* ---- MARKS ---- */

    public function storeMark(StoreDermatomeMarkRequest $request, DermatomeAssessment $assessment, AddMarkAction $action): JsonResponse
    {
        $this->authorize('update', $assessment);

        $dto = DermatomeMarkDTO::fromRequest($request);
        $mark = $action->execute($assessment, $dto);
        return response()->json(['data' => $mark->load('dermatome')], 201);
    }

    public function updateMark(UpdateDermatomeMarkRequest $request, DermatomeAssessmentMark $mark, UpdateMarkAction $action): JsonResponse
    {
        $this->authorize('update', $this->assessmentDe($mark));

        $mark = $action->execute($mark, $request->validated());
        return response()->json(['data' => $mark->load('dermatome')]);
    }

    public function destroyMark(DermatomeAssessmentMark $mark, DeleteMarkAction $action): JsonResponse
    {
        $this->authorize('update', $this->assessmentDe($mark));

        $action->execute($mark);
        return response()->json(null, 204);
    }

    /**
     * Best-effort guess of figure from patient gender. Falls back to 'male'
     * if gender is null/unknown — médico puede cambiar manualmente.
     */
    /**
     * Resumen IA de la evaluación. Se cachea en `ai_summary` para no volver a
     * gastar tokens (mismo criterio que la evaluación IA de bioseñales).
     * Funciona sobre evaluaciones firmadas: el resumen es contenido derivado y
     * no altera el registro clínico (ver guard en el modelo).
     */
    public function aiSummary(DermatomeAssessment $assessment, DermatomeAiService $service): JsonResponse
    {
        $this->authorize('aiSummary', $assessment);

        if ($assessment->ai_summary) {
            return response()->json([
                'success' => true,
                'cached' => true,
                'summary' => $assessment->ai_summary['summary'],
                'model' => $assessment->ai_summary['model'] ?? 'Gemini',
                'generated_at' => $assessment->ai_summary['generated_at'] ?? null,
            ]);
        }

        try {
            $texto = $service->summarize($assessment);
        } catch (\Throwable $e) {
            // B5 (2026-11-29): mensaje para el usuario o genérico; el detalle, al registro sin SQL con valores.
            \App\Support\SafeClientError::log('Dermatome AI summary failed', $e, ['assessment_id' => $assessment->id]);

            return response()->json([
                'success' => false,
                'error' => \App\Support\SafeClientError::message($e, 'No se pudo generar el resumen con IA; intenta de nuevo más tarde.'),
            ], 422);
        }

        $datos = [
            'summary' => $texto,
            'model' => $service->getLastUsedModel() ?? 'Gemini',
            'generated_at' => now()->toIso8601String(),
        ];

        $assessment->update(['ai_summary' => $datos]);

        return response()->json([
            'success' => true,
            'cached' => false,
            ...$datos,
        ]);
    }

    /**
     * Las marcas no tienen policy propia: se autorizan contra su evaluación
     * padre. Una sola regla, imposible que las dos diverjan con el tiempo.
     */
    private function assessmentDe(DermatomeAssessmentMark $mark): DermatomeAssessment
    {
        $assessment = $mark->assessment;
        abort_if($assessment === null, 404);

        return $assessment;
    }

    private function guessFigure(Consultation $consultation): string
    {
        return $consultation->patient
            ? $this->guessFigureFromPatient($consultation->patient)
            : 'male';
    }

    /**
     * El modelo Patient usa la columna `sex` (no `gender`): leer `gender`
     * devolvía siempre null y por eso la figura caía SIEMPRE en 'male'.
     */
    private function guessFigureFromPatient(Patient $patient): string
    {
        $sexo = strtolower((string) $patient->sex);

        return in_array($sexo, ['f', 'female', 'femenino'], true) ? 'female' : 'male';
    }
}

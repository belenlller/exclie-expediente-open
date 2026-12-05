<?php

declare(strict_types=1);

namespace App\Http\Controllers\V2\AiProxy;

use App\Domain\AiProxy\DTOs\AiRequestDTO;
use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Exceptions\AiProviderException;
use App\Domain\AiProxy\Exceptions\InsufficientCreditsException;
use App\Domain\AiProxy\Services\AiProxyService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AiDiagnosticoController extends Controller
{
    public function __construct(
        private readonly AiProxyService $proxyService,
    ) {}

    /**
     * POST /api/v2/ai/diagnostico
     *
     * Genera una sugerencia diagnóstica basada en síntomas y datos del paciente.
     */
    public function generate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sintomas' => 'required|string|max:10000',
            'antecedentes' => 'nullable|string|max:5000',
            'estudios' => 'nullable|string|max:5000',
            'paciente_id' => 'nullable|integer',
            'modelo' => 'nullable|string|exists:ai_models,slug',
        ]);

        $user = $request->user();

        // Si el request identifica al paciente, tiene que ser visible para el usuario con la misma barrera que las
        // consultas (ConsultationAccessGuard); si no, 403 sin decir si existe (revisión de acceso a la IA, 2026-11-28).
        // Después, la oposición del paciente al uso de IA.
        if (isset($validated['paciente_id'])) {
            if (! app(\App\Domain\Clinical\Services\ConsultationAccessGuard::class)->patientIsVisible($user, (int) $validated['paciente_id'])) {
                return response()->json([
                    'success' => false,
                    'message' => \App\Domain\Clinical\Services\ConsultationAccessGuard::PATIENT_NOT_VISIBLE,
                ], 403);
            }

            $patient = \App\Models\Patient::withoutGlobalScope(\App\Models\Scopes\DoctorPatientScope::class)
                ->find((int) $validated['paciente_id']);
            if ($patient && ! app(\App\Ai\Privacy\PatientAiGuard::class)->allows($patient)) {
                return response()->json(['success' => false, 'message' => \App\Ai\Privacy\PatientAiGuard::MESSAGE], 403);
            }
        }

        $feature = AiFeature::DIAGNOSTICO;
        $modelSlug = $validated['modelo'] ?? $feature->defaultModelSlug();

        $aiRequest = AiRequestDTO::simple(
            modelSlug: $modelSlug,
            userMessage: $this->buildUserMessage($validated),
            feature: $feature,
            systemPrompt: $this->buildSystemPrompt(),
            featureContext: isset($validated['paciente_id'])
                ? "paciente:{$validated['paciente_id']}"
                : null,
        );

        try {
            $response = $this->proxyService->complete($user, $aiRequest);

            return response()->json([
                'success' => true,
                'data' => [
                    'sugerencia' => $response->content,
                    'modelo_usado' => $response->modelUsed,
                    'tokens_usados' => $response->usage->totalTokens,
                    'tiempo_ms' => $response->responseTimeMs,
                    'disclaimer' => 'Esta es una sugerencia generada por IA. '
                        .'El diagnóstico final es responsabilidad del médico tratante.',
                ],
            ]);
        } catch (InsufficientCreditsException $e) {
            return response()->json([
                'success' => false,
                'error' => 'insufficient_credits',
                'message' => $e->getMessage(),
            ], 402);
        } catch (AiProviderException) {
            return response()->json([
                'success' => false,
                'error' => 'ai_provider_error',
                'message' => 'Error al procesar la consulta. Intente de nuevo.',
            ], 503);
        }
    }

    private function buildSystemPrompt(): string
    {
        return <<<'PROMPT'
        Eres un asistente clínico para médicos en México. Tu rol es proporcionar
        SUGERENCIAS diagnósticas basadas en la información clínica presentada.

        Reglas estrictas:
        - NUNCA emitas un diagnóstico definitivo. Siempre son sugerencias.
        - Incluye diagnósticos diferenciales ordenados por probabilidad.
        - Sugiere estudios complementarios si los datos son insuficientes.
        - Usa terminología médica con códigos CIE-11 cuando sea posible.
        - Menciona banderas rojas (red flags) si las detectas.
        - Responde en español médico profesional.
        - Incluye siempre el disclaimer: "Sugerencia de IA — requiere validación clínica".

        Formato de respuesta:
        1. Impresión diagnóstica principal (con código CIE-11)
        2. Diagnósticos diferenciales (máximo 5, ordenados por probabilidad)
        3. Estudios sugeridos (si aplica)
        4. Banderas rojas detectadas (si aplica)
        5. Notas adicionales
        PROMPT;
    }

    private function buildUserMessage(array $data): string
    {
        $parts = ["SÍNTOMAS Y MOTIVO DE CONSULTA:\n{$data['sintomas']}"];

        if (! empty($data['antecedentes'])) {
            $parts[] = "ANTECEDENTES RELEVANTES:\n{$data['antecedentes']}";
        }

        if (! empty($data['estudios'])) {
            $parts[] = "ESTUDIOS Y LABORATORIOS:\n{$data['estudios']}";
        }

        return implode("\n\n", $parts);
    }
}

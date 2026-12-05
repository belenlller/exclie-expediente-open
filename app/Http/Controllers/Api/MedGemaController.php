<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Domain\Clinical\Services\MedGemaService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * MedGemaController - Controlador del Asistente Clínico AI
 *
 * Maneja las peticiones de análisis médico desde el frontend,
 * procesando los datos de consulta y devolviendo la respuesta
 * estructurada de Gemini 1.5 Pro.
 */
class MedGemaController extends Controller
{
    private MedGemaService $medGemaService;

    public function __construct(MedGemaService $medGemaService)
    {
        $this->medGemaService = $medGemaService;
    }

    /**
     * Analiza una consulta médica usando MedGema AI
     *
     * POST /api/medgema/analyze
     */
    public function analyze(Request $request): JsonResponse
    {
        try {
            // Verificar que el servicio está configurado
            if (! MedGemaService::isConfigured()) {
                return response()->json([
                    'success' => false,
                    'error' => 'El servicio MedGema no está configurado. Contacte al administrador.',
                ], 503);
            }

            // Validar los datos de entrada
            $validated = $request->validate([
                'age' => 'nullable|integer|min:0|max:150',
                'gender' => 'nullable|string|in:Masculino,Femenino,Otro',
                'reason' => 'nullable|string|max:1000',
                'vitals' => 'nullable|array',
                'vitals.heart_rate' => 'nullable|numeric|min:0|max:300',
                'vitals.bp_systolic' => 'nullable|numeric|min:0|max:300',
                'vitals.bp_diastolic' => 'nullable|numeric|min:0|max:200',
                'vitals.respiratory_rate' => 'nullable|numeric|min:0|max:100',
                'vitals.temperature' => 'nullable|numeric|min:30|max:45',
                'vitals.oxygen_saturation' => 'nullable|numeric|min:0|max:100',
                'vitals.glucose' => 'nullable|numeric|min:0|max:1000',
                'vitals.weight' => 'nullable|numeric|min:0|max:500',
                'vitals.height' => 'nullable|numeric|min:0|max:3',
                'vitals.bmi' => 'nullable|numeric|min:0|max:100',
                'physical_exam' => 'nullable|string|max:5000',
                'subjective' => 'nullable|string|max:5000',
                'medical_history' => 'nullable|string|max:5000',
                'current_medications' => 'nullable|string|max:2000',
                'allergies' => 'nullable|string|max:1000',
            ]);

            Log::info('MedGemaController: Solicitud de análisis recibida', [
                'user_id' => auth()->id(),
                'has_vitals' => isset($validated['vitals']),
            ]);

            // Realizar el análisis
            $result = $this->medGemaService->analyze($validated);

            if ($result['success'] && ($usage = $this->medGemaService->getLastUsage())) {
                app(AiUsageTracker::class)->trackGeminiUsage(
                    user: $request->user(),
                    usageData: $usage,
                    feature: AiFeature::DIAGNOSTICO,
                    modelString: $this->medGemaService->getLastUsedModel() ?? config('services.gemini.model', 'gemini-2.5-flash'),
                );
            }

            // B5 (2026-11-29): el error del servicio lleva el texto de la excepción del proveedor; no sale al cliente.
            if (! $result['success']) {
                return response()->json([
                    'success' => false,
                    'error' => 'No se pudo completar el análisis; intenta de nuevo más tarde.',
                ], 500);
            }

            return response()->json([
                'success' => true,
                'analysis' => $result['analysis'],
                'model' => $result['model'],
                'timestamp' => $result['timestamp'],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'error' => 'Datos de entrada inválidos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            \App\Support\SafeClientError::log('MedGemaController: Error inesperado', $e, ['user_id' => auth()->id()]);

            return response()->json([
                'success' => false,
                'error' => \App\Support\SafeClientError::message($e, \App\Support\SafeClientError::GENERIC),
            ], 500);
        }
    }

    /**
     * Verifica el estado de configuración de MedGema
     *
     * GET /api/medgema/status
     */
    public function status(): JsonResponse
    {
        try {
            $isConfigured = MedGemaService::isConfigured();
            $modelInfo = $isConfigured ? $this->medGemaService->getModelInfo() : null;

            return response()->json([
                'configured' => $isConfigured,
                'model_info' => $modelInfo,
            ]);

        } catch (\Exception $e) {
            \App\Support\SafeClientError::log('MedGemaController: estado no disponible', $e);

            return response()->json([
                'configured' => false,
                'error' => \App\Support\SafeClientError::GENERIC,
            ], 500);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use Exception;
use Gemini\Data\Content;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * MedGemaService - Asistente Clínico con IA
 *
 * Servicio que integra Gemini 1.5 Pro para análisis médico
 * de consultas, proporcionando diagnósticos diferenciales y
 * recomendaciones basadas en evidencia.
 */
class MedGemaService
{
    private ?\Gemini\Client $client = null;

    private string $model;

    private float $temperature;

    private ?string $lastUsedModel = null;

    private ?array $lastUsage = null;

    /**
     * System Instruction para MedGema
     * Define el comportamiento y personalidad del asistente médico
     */
    private const SYSTEM_INSTRUCTION = <<<'PROMPT'
Actúa como MedGema, un asistente clínico experto basado en evidencia.

TU OBJETIVO: Analizar los datos de la consulta y ofrecer diagnósticos diferenciales y recomendaciones.

REGLAS CRÍTICAS:
1. Basa tus respuestas ÚNICAMENTE en los datos proporcionados y en conocimientos médicos estándar.
2. Si los signos vitales muestran una emergencia (ej. crisis hipertensiva, taquicardia severa, hipoxemia), ALERTA primero en rojo con ⚠️ EMERGENCIA.
3. Estructura tu respuesta en:
   - **Análisis de Signos Vitales**
   - **Posibles Diagnósticos** (con probabilidades estimadas)
   - **Estudios Sugeridos**
   - **Plan Recomendado**
   - **Observaciones Importantes**
4. Usa terminología médica precisa (CIE-10 o SNOMED cuando aplique).
5. NO inventes datos del paciente. Si falta información clave, indícalo claramente.
6. Mantén un tono profesional, objetivo y ético.
7. Recuerda que eres un asistente, NO reemplazas el juicio clínico del médico.

PARÁMETROS DE REFERENCIA:
- Presión Arterial Normal: < 120/80 mmHg
- FC Normal Adulto: 60-100 lpm
- FR Normal: 12-20 rpm
- Temp Normal: 36.5-37.5°C
- SatO2 Normal: ≥ 95%
- Glucosa Normal Ayuno: 70-100 mg/dL
PROMPT;

    public function __construct()
    {
        try {
            \App\Ai\Vertex\VertexGemini::assertUsable();
        } catch (RuntimeException $e) {
            throw new Exception($e->getMessage(), 0, $e);
        }

        $this->model = config('services.gemini.medgema_model', 'gemini-3.8-flash');
        $this->temperature = 0.2; // Baja para reducir alucinaciones
    }

    /**
     * Cliente Gemini sobre Vertex AI (PHI dentro del contrato de Google
     * Cloud, config/ai_phi.php). Perezoso: el token OAuth se pide al usarse.
     */
    private function client(): \Gemini\Client
    {
        return $this->client ??= \App\Ai\Vertex\VertexGemini::geminiPhpClient();
    }

    /**
     * Analiza una consulta médica usando Gemini 1.5 Pro
     *
     * @param  array  $data  Datos de la consulta
     * @return array Respuesta estructurada del análisis
     */
    public function analyze(array $data): array
    {
        try {
            Log::info('MedGema: Iniciando análisis de consulta', [
                'patient_age' => $data['age'] ?? 'unknown',
                'has_vitals' => isset($data['vitals']),
            ]);

            // Construir el prompt del usuario
            $userPrompt = $this->buildUserPrompt($data);

            // Configurar la generación con parámetros óptimos
            $generationConfig = [
                'temperature' => $this->temperature,
                'topK' => 40,
                'topP' => 0.95,
                'maxOutputTokens' => 2048,
            ];

            // Realizar la llamada a Gemini
            $systemContent = Content::parse(part: self::SYSTEM_INSTRUCTION);
            $result = $this->generateWithFallback($systemContent, $userPrompt);
            $this->captureUsage($result);

            $responseText = $result->text();

            Log::info('MedGema: Análisis completado exitosamente');

            return [
                'success' => true,
                'analysis' => $responseText,
                'model' => $this->lastUsedModel ?: $this->model,
                'timestamp' => now()->toIso8601String(),
            ];

        } catch (Exception $e) {
            Log::error('MedGema: Error en análisis', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'error' => 'Error al procesar el análisis: '.$e->getMessage(),
                'analysis' => null,
            ];
        }
    }

    /**
     * Construye el prompt del usuario con los datos de la consulta
     */
    private function buildUserPrompt(array $data): string
    {
        $vitals = $data['vitals'] ?? [];

        $age = $data['age'] ?? 'No especificada';
        $gender = $data['gender'] ?? 'No especificado';
        $reason = $data['reason'] ?? 'No especificado';
        $physicalExam = $data['physical_exam'] ?? 'No registrada';
        $subjective = $data['subjective'] ?? 'No registrada';
        $medicalHistory = $data['medical_history'] ?? 'No disponibles';
        $medications = $data['current_medications'] ?? 'No especificados';
        $allergies = $data['allergies'] ?? 'No especificadas';

        $heartRate = $vitals['heart_rate'] ?? 'No registrada';
        $bpSys = $vitals['bp_systolic'] ?? '?';
        $bpDia = $vitals['bp_diastolic'] ?? '?';
        $respRate = $vitals['respiratory_rate'] ?? 'No registrada';
        $temp = $vitals['temperature'] ?? 'No registrada';
        $o2sat = $vitals['oxygen_saturation'] ?? 'No registrada';
        $glucose = $vitals['glucose'] ?? 'No registrada';
        $weight = $vitals['weight'] ?? 'No registrado';
        $height = $vitals['height'] ?? 'No registrada';
        $bmi = $vitals['bmi'] ?? 'No calculado';

        return <<<PROMPT
Analiza este paciente y proporciona tu evaluación clínica:

**DATOS DEMOGRÁFICOS:**
- Edad: {$age} años
- Sexo: {$gender}

**MOTIVO DE CONSULTA:**
{$reason}

**SIGNOS VITALES:**
- Frecuencia Cardíaca: {$heartRate} lpm
- Presión Arterial: {$bpSys}/{$bpDia} mmHg
- Frecuencia Respiratoria: {$respRate} rpm
- Temperatura: {$temp} °C
- Saturación O2: {$o2sat} %
- Glucosa: {$glucose} mg/dL
- Peso: {$weight} kg
- Talla: {$height} m
- IMC: {$bmi}

**EXPLORACIÓN FÍSICA:**
{$physicalExam}

**ENFERMEDAD ACTUAL:**
{$subjective}

**ANTECEDENTES RELEVANTES:**
{$medicalHistory}

**MEDICAMENTOS ACTUALES:**
{$medications}

**ALERGIAS:**
{$allergies}

Por favor, proporciona tu análisis clínico siguiendo la estructura definida.
PROMPT;
    }

    /**
     * Verifica si la configuración de Gemini está completa
     */
    public static function isConfigured(): bool
    {
        return \App\Ai\Vertex\VertexGemini::enabled() || \App\Ai\Vertex\VertexGemini::directFallbackAllowed();
    }

    /**
     * Obtiene información del modelo configurado
     */
    public function getModelInfo(): array
    {
        return [
            'model' => $this->model,
            'last_used_model' => $this->lastUsedModel,
            'temperature' => $this->temperature,
            'configured' => self::isConfigured(),
        ];
    }

    public function getLastUsedModel(): ?string
    {
        return $this->lastUsedModel;
    }

    public function getLastUsage(): ?array
    {
        return $this->lastUsage;
    }

    private function captureUsage($response): void
    {
        try {
            $meta = $response->usageMetadata ?? null;
            if ($meta) {
                $this->lastUsage = [
                    'promptTokenCount' => $meta->promptTokenCount ?? 0,
                    'candidatesTokenCount' => $meta->candidatesTokenCount ?? 0,
                ];
            }
        } catch (\Throwable) {
            $this->lastUsage = null;
        }
    }

    private function generateWithFallback(Content $systemContent, string $prompt): mixed
    {
        $candidates = $this->buildModelCandidates();
        $attempts = count($candidates);
        $lastException = null;

        foreach ($candidates as $index => $candidate) {
            try {
                $response = $this->client()->generativeModel(\App\Ai\Vertex\VertexGemini::model($candidate))
                    ->withSystemInstruction($systemContent)
                    ->generateContent($prompt);

                $this->lastUsedModel = $candidate;

                if ($candidate !== $this->model) {
                    Log::warning('Gemini model fallback applied (MedGemaService)', [
                        'configured_model' => $this->model,
                        'used_model' => $candidate,
                    ]);
                }

                return $response;
            } catch (Throwable $exception) {
                $lastException = $exception;
                $isLastAttempt = ($index + 1) >= $attempts;

                if ($isLastAttempt || ! $this->isModelCompatibilityError($exception)) {
                    throw $exception;
                }

                Log::warning('Gemini model unavailable, trying fallback (MedGemaService)', [
                    'model' => $candidate,
                    'next_model' => $candidates[$index + 1] ?? null,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        if ($lastException instanceof Throwable) {
            throw $lastException;
        }

        throw new RuntimeException('No fue posible inicializar un modelo Gemini compatible.');
    }

    private function buildModelCandidates(): array
    {
        $configured = $this->normalizeModelName($this->model);
        // Solo modelos ESTABLES + aliases -latest (siempre apuntan al GA
        // vigente). Los -preview los apaga Google sin aviso.
        $fallbacks = [
            'gemini-3.8-flash',
            'gemini-3.5-flash',
            // gemini-2.5-pro y gemini-2.5-flash salieron: retiro oficial en Vertex AI el 20-oct-2026 («Model versions and
            // lifecycle») y en la Gemini API el 1-dic-2026 («Deprecations»), consultado el 2026-11-25.
            'gemini-pro-latest',
            'gemini-flash-latest',
        ];

        return array_values(array_unique(array_filter(array_merge(
            [$configured],
            $fallbacks
        ))));
    }

    private function normalizeModelName(?string $model): string
    {
        $value = trim((string) $model);
        if ($value === '') {
            return 'gemini-3.8-flash';
        }

        return preg_replace('#^models/#', '', $value) ?: 'gemini-3.8-flash';
    }

    private function isModelCompatibilityError(Throwable $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'not found for api version')
            || str_contains($message, 'not supported for generatecontent')
            || str_contains($message, 'call listmodels');
    }
}

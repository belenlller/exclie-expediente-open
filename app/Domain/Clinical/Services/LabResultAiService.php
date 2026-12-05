<?php

namespace App\Domain\Clinical\Services;

use App\Models\ClinicalResult;
use App\Models\StoredFile;
use Gemini\Data\Blob;
use Gemini\Data\Content;
use Gemini\Data\Part;
use Gemini\Enums\MimeType;
use Gemini\Enums\Role;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class LabResultAiService
{
    private ?\Gemini\Client $client = null;

    private string $model;

    private ?string $lastUsedModel = null;

    private ?array $lastUsage = null;

    private const SYSTEM_PROMPT = <<<'PROMPT'
Actúa como un asistente médico especializado en interpretación de estudios clínicos.
Analiza el archivo proporcionado (PDF, imagen de laboratorio, composición corporal InBody, radiografía, u otro estudio) y responde en español con secciones Markdown:
1. **Resumen Clínico**: 2-3 frases con el objetivo del estudio y tipo de documento analizado.
2. **Hallazgos Clave**: tabla de valores, métricas o hallazgos relevantes (nombre, valor, referencia si aplica, interpretación).
3. **Alertas Críticas**: resalta cualquier hallazgo que requiera acción inmediata.
4. **Sugerencias**: recomendaciones para el médico y recordatorios para el paciente.

Reglas:
- Si el archivo es una imagen (foto de laboratorio, InBody, estudio de imagen), extrae todos los valores y métricas visibles.
- Si no hay datos suficientes, dilo explícitamente.
- No inventes información, apóyate sólo en el archivo o el texto proporcionado.
- Mantén un tono profesional y conciso.
PROMPT;

    public function __construct()
    {
        \App\Ai\Vertex\VertexGemini::assertUsable();
        $this->model = config('services.gemini.model', 'gemini-3.8-flash');
    }

    /**
     * Cliente Gemini sobre Vertex AI (PHI dentro del contrato de Google
     * Cloud, config/ai_phi.php). Perezoso: el token OAuth se pide al usarse.
     */
    private function client(): \Gemini\Client
    {
        return $this->client ??= \App\Ai\Vertex\VertexGemini::geminiPhpClient();
    }

    public function summarize(ClinicalResult $result): string
    {
        $result->loadMissing(['patient', 'file']);

        if (! $result->patient) {
            throw new RuntimeException('El resultado no tiene un paciente asociado.');
        }

        \App\Ai\Privacy\PatientAiGuard::check($result->patient);

        $messageParts = [];
        $messageParts[] = new Part(text: $this->buildContextPrompt($result));

        if (! empty($result->result_text)) {
            $messageParts[] = new Part(text: "Notas internas capturadas por el médico:\n".$result->result_text);
        }

        if ($result->file) {
            $messageParts[] = new Part(inlineData: $this->buildBlobFromFile($result->file));
        }

        $content = new Content(parts: $messageParts, role: Role::USER);

        $response = $this->generateWithFallback($content);
        $this->captureUsage($response);

        $text = trim($response->text() ?? '');

        if ($text === '') {
            throw new RuntimeException('La IA no regresó contenido.');
        }

        return $text;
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
        } catch (Throwable) {
            $this->lastUsage = null;
        }
    }

    private function buildContextPrompt(ClinicalResult $result): string
    {
        $patient = $result->patient;
        $age = $patient->age ?? 'N/D';
        $sex = $patient->sex ?? 'N/D';
        $observed = optional($result->observed_at)->format('d/m/Y H:i');

        return <<<TEXT
Paciente: {$patient->full_name} (Edad: {$age}, Sexo: {$sex})
Estudio: {$result->title}
Fecha/hora de toma: {$observed}
Contexto: genera un resumen clínico para el médico tratante.
TEXT;
    }

    private function buildBlobFromFile(StoredFile $file): Blob
    {
        $disk = $file->disk ?? 'public';
        $path = $file->path;

        if (! $path || ! Storage::disk($disk)->exists($path)) {
            throw new RuntimeException('El archivo del estudio no está disponible.');
        }

        $bytes = Storage::disk($disk)->get($path);

        if (! $bytes) {
            throw new RuntimeException('No se pudo leer el archivo del estudio.');
        }

        $size = $file->size_bytes ?? strlen($bytes);
        $maxBytes = 10 * 1024 * 1024; // 10 MB

        if ($size > $maxBytes) {
            throw new RuntimeException('El archivo del estudio es muy grande para generar un resumen automático.');
        }

        $mime = $file->mime_type ?? 'application/pdf';

        $mimeMap = [
            'application/pdf' => MimeType::APPLICATION_PDF,
            'image/png'       => MimeType::IMAGE_PNG,
            'image/jpeg'      => MimeType::IMAGE_JPEG,
            'image/jpg'       => MimeType::IMAGE_JPEG,
            'image/webp'      => MimeType::IMAGE_WEBP,
            'image/heic'      => MimeType::IMAGE_HEIC,
            'image/heif'      => MimeType::IMAGE_HEIF,
        ];

        $geminiMime = $mimeMap[$mime] ?? null;

        if (! $geminiMime) {
            throw new RuntimeException("Tipo de archivo no soportado para resumen IA: {$mime}");
        }

        return new Blob(
            mimeType: $geminiMime,
            data: base64_encode($bytes)
        );
    }

    private function generateWithFallback(Content $content): mixed
    {
        $candidates = $this->buildModelCandidates();
        $attempts = count($candidates);
        $lastException = null;

        foreach ($candidates as $index => $candidate) {
            try {
                $response = $this->client()
                    ->generativeModel(\App\Ai\Vertex\VertexGemini::model($candidate))
                    ->withSystemInstruction(Content::parse(self::SYSTEM_PROMPT))
                    ->generateContent($content);

                $this->lastUsedModel = $candidate;

                if ($candidate !== $this->model) {
                    Log::warning('Gemini model fallback applied (LabResultAiService)', [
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

                Log::warning('Gemini model unavailable, trying fallback (LabResultAiService)', [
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
        // Solo modelos ESTABLES (los -preview los apaga Google sin aviso;
        // caso gemini-3-pro-image-preview, shutdown 2026-06-25). El alias
        // gemini-flash-latest apunta siempre al GA vigente: último eslabón
        // que no puede morir.
        $fallbacks = [
            'gemini-3.8-flash',
            'gemini-3.5-flash',
            'gemini-3.1-flash-lite',
            // gemini-2.5-flash salió: retiro oficial en Vertex AI el 20-oct-2026 («Model versions and
            // lifecycle») y en la Gemini API el 1-dic-2026 («Deprecations»), consultado el 2026-11-25.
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

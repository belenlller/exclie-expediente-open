<?php

namespace App\Domain\Clinical\Services;

use App\Models\DermatomeAssessment;
use Gemini\Data\Content;
use Gemini\Enums\Role;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Resumen IA de una evaluación de dermatomas.
 *
 * A diferencia de LabResultAiService (que manda archivos), aquí los datos ya
 * están estructurados: marcas por dermatoma con lado, nivel e tipo de dolor.
 * Se envía ese resumen en texto — más barato y sin riesgo de alucinar sobre
 * una imagen.
 */
class DermatomeAiService
{
    private ?\Gemini\Client $client = null;

    private string $model;

    private ?string $lastUsedModel = null;

    private const SYSTEM_PROMPT = <<<'PROMPT'
Actúa como un asistente clínico especializado en exploración neurológica y mapas de dolor por dermatomas.
Recibirás las marcas que un médico registró sobre un mapa corporal. Responde en español, en Markdown, con estas secciones:

1. **Distribución** — qué dermatomas están afectados, en qué lado, y qué raíz o nivel medular sugieren en conjunto.
2. **Patrón** — si las marcas siguen un patrón radicular (una raíz), multirradicular, troncular, o no metamérico. Menciónalo explícitamente.
3. **Correlación sugerida** — qué estructuras conviene correlacionar clínicamente. NO afirmes un diagnóstico.
4. **En palabras simples** — 2 o 3 frases que el PACIENTE pueda entender, sin tecnicismos, explicando qué zona del cuerpo se exploró y qué se encontró. Es su derecho entender su propio expediente.

Reglas estrictas:
- Apóyate ÚNICAMENTE en las marcas proporcionadas. No inventes hallazgos, estudios ni antecedentes.
- Si las marcas son escasas o no forman un patrón reconocible, dilo con claridad en lugar de forzar una interpretación.
- No emitas diagnóstico definitivo ni indicaciones de tratamiento: eres apoyo, no sustituto del juicio del médico tratante.
- Tono profesional y conciso en las secciones 1-3; cálido y llano en la sección 4.
PROMPT;

    public function __construct()
    {
        // Sin `throw` aquí: el contenedor resuelve este servicio por inyección de
        // método ANTES de entrar al try/catch del controller, así que lanzar en el
        // constructor convertía una falta de configuración en un 500 en lugar del
        // 422 con mensaje que el frontend sabe mostrar.
        $this->model = config('services.gemini.model', 'gemini-3.8-flash');
    }

    public function isConfigured(): bool
    {
        return \App\Ai\Vertex\VertexGemini::enabled() || \App\Ai\Vertex\VertexGemini::directFallbackAllowed();
    }

    /**
     * Cliente Gemini sobre Vertex AI (PHI dentro del contrato de Google
     * Cloud, config/ai_phi.php). Perezoso: el token OAuth se pide al usarse.
     */
    private function client(): \Gemini\Client
    {
        return $this->client ??= \App\Ai\Vertex\VertexGemini::geminiPhpClient();
    }

    public function summarize(DermatomeAssessment $assessment): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('El servicio de IA no está configurado (Vertex AI).');
        }

        $assessment->loadMissing(['marks.dermatome', 'patient']);
        \App\Ai\Privacy\PatientAiGuard::check($assessment->patient);

        if ($assessment->marks->isEmpty()) {
            throw new RuntimeException('La evaluación no tiene marcas registradas para interpretar.');
        }

        $content = new Content(
            parts: [new \Gemini\Data\Part(text: $this->buildPrompt($assessment))],
            role: Role::USER,
        );

        $response = $this->generateWithFallback($content);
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

    private function buildPrompt(DermatomeAssessment $assessment): string
    {
        $p = $assessment->patient;
        $edad = $p?->birth_date ? $p->birth_date->age : null;

        $lineas = [];
        $lineas[] = '## Contexto';
        $lineas[] = 'Paciente: '.($p?->sex === 'F' ? 'femenino' : 'masculino')
            .($edad !== null ? ", {$edad} años" : '');
        $lineas[] = 'Figura explorada: '.($assessment->figure ?? 'no especificada');
        $lineas[] = 'Motivo del registro: '.($assessment->event_label ?: 'no especificado');
        if ($assessment->notes) {
            $lineas[] = 'Notas del médico: '.$assessment->notes;
        }

        $lineas[] = '';
        $lineas[] = '## Marcas registradas';
        foreach ($assessment->marks as $m) {
            $partes = [];
            $partes[] = 'Dermatoma '.($m->dermatome->code ?? '?');
            if ($m->dermatome?->description) {
                $partes[] = '('.$m->dermatome->description.')';
            }
            if ($m->side) {
                $partes[] = 'lado: '.$m->side;
            }
            if ($m->pain_level !== null) {
                $partes[] = 'intensidad: '.$m->pain_level.'/10';
            }
            if ($m->pain_type) {
                $partes[] = 'tipo: '.$m->pain_type;
            }
            if ($m->notes) {
                $partes[] = 'nota: '.$m->notes;
            }
            $lineas[] = '- '.implode(' · ', $partes);
        }

        return implode("\n", $lineas);
    }

    private function generateWithFallback(Content $content): mixed
    {
        $candidatos = array_values(array_unique([
            $this->model,
            config('services.gemini.fallback_model', 'gemini-3.1-pro'),
        ]));

        $ultimaExcepcion = null;

        foreach ($candidatos as $i => $candidato) {
            try {
                $response = $this->client()
                    ->generativeModel(\App\Ai\Vertex\VertexGemini::model($candidato))
                    ->withSystemInstruction(Content::parse(self::SYSTEM_PROMPT))
                    ->generateContent($content);

                $this->lastUsedModel = $candidato;

                if ($candidato !== $this->model) {
                    Log::warning('Gemini model fallback applied (DermatomeAiService)', [
                        'configured_model' => $this->model,
                        'used_model' => $candidato,
                    ]);
                }

                return $response;
            } catch (Throwable $e) {
                $ultimaExcepcion = $e;

                if (($i + 1) >= count($candidatos)) {
                    throw $e;
                }

                Log::warning('Gemini model unavailable, trying fallback (DermatomeAiService)', [
                    'model' => $candidato,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        throw $ultimaExcepcion ?? new RuntimeException('No fue posible inicializar un modelo Gemini compatible.');
    }
}

<?php

namespace App\Domain\Clinical\Services;

use App\Ai\Vertex\VertexAnthropic;
use App\Models\Patient;
use App\Models\RadiologyReport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Capa de SÍNTESIS del plan "Imagen de la Mujer" (F2): toma los reportes de
 * percepción por estudio (MedGemma: masto + US del episodio) y los integra
 * con el contexto gine del expediente en UN informe correlacionado, con
 * conclusión BI-RADS unificada, redactado por Claude Opus 5.5 vía Vertex.
 *
 * El resultado SIEMPRE nace borrador y requiere firma del médico (NOM-004).
 */
class RadiologyComboSynthesisService
{
    public const MODEL = 'claude-opus-5-5';

    public const PROMPT_VERSION = 'combo-breast-v1';

    /**
     * @param  Collection<int, RadiologyReport>  $reports
     * @return array{technique: string, findings: string, comparison: string, impression: string, usage: array, raw: string}
     */
    public function synthesize(Patient $patient, Collection $reports, ?string $clinicalInfo): array
    {
        if (! VertexAnthropic::available(self::MODEL)) {
            throw new RuntimeException('Claude Opus 5.5 no está disponible en Vertex en este momento.');
        }

        $prompt = $this->buildPrompt($patient, $reports, $clinicalInfo);

        $response = Http::withToken(VertexAnthropic::accessToken())
            ->timeout(180)
            ->post(VertexAnthropic::baseUrl().'/'.self::MODEL.':rawPredict', [
                'anthropic_version' => 'vertex-2023-10-16',
                // Opus 5.5 piensa por default y max_tokens tapa pensamiento +
                // respuesta: darle aire para no truncar el informe.
                'max_tokens' => 8192,
                'system' => 'Eres un radiólogo certificado experto en imagen mamaria y ginecológica. Redactas informes integrados en español clínico mexicano, con léxico BI-RADS del ACR. Nunca inventas hallazgos ni mediciones que no estén en los reportes fuente.',
                'messages' => [
                    ['role' => 'user', 'content' => $prompt],
                ],
            ]);

        if (! $response->successful()) {
            // Sin el cuerpo, ni recortado: puede repetir los hallazgos enviados (seguimiento 2 de la revisión de
            // seguridad, 2026-11-25).
            Log::error('RadiologyComboSynthesis: Vertex falló', \App\Support\ProviderErrorSummary::fromResponse($response));
            throw new RuntimeException('La síntesis IA falló (HTTP '.$response->status().').');
        }

        $data = $response->json();
        $text = collect($data['content'] ?? [])
            ->where('type', 'text')
            ->pluck('text')
            ->implode("\n");

        if (trim($text) === '') {
            throw new RuntimeException('La síntesis IA regresó vacía.');
        }

        return [
            ...$this->parseSections($text),
            'usage' => [
                'input_tokens' => $data['usage']['input_tokens'] ?? 0,
                'output_tokens' => $data['usage']['output_tokens'] ?? 0,
            ],
            'raw' => $text,
        ];
    }

    private function buildPrompt(Patient $patient, Collection $reports, ?string $clinicalInfo): string
    {
        $age = $patient->age ?? 'desconocida';
        $sex = $patient->sex === 'F' ? 'femenino' : ($patient->sex === 'M' ? 'masculino' : 'no especificado');

        // Contexto gine del expediente: el diferenciador del híbrido. Solo
        // tipos relevantes para mama/gine; texto plano, sin PHI innecesario.
        $antecedents = $patient->antecedents()
            ->whereIn('antecedent_type', ['GINECOLOGICO', 'HEREDOFAMILIAR', 'PATOLOGICO', 'QUIRURGICO'])
            ->where('is_denied', false)
            ->get()
            ->map(fn ($a) => "- [{$a->antecedent_type}] {$a->description}")
            ->implode("\n");

        $studies = $reports->map(function (RadiologyReport $r, $i) {
            $n = $i + 1;

            return <<<STUDY
            === ESTUDIO {$n}: {$r->modality} — {$r->body_part} (fecha: {$r->created_at?->format('Y-m-d')}) ===
            TÉCNICA: {$r->technique_text}
            HALLAZGOS: {$r->findings_text}
            IMPRESIÓN: {$r->impression_text}
            STUDY;
        })->implode("\n\n");

        $clinical = $clinicalInfo ?: 'No proporcionada';
        $antecedentsBlock = $antecedents !== '' ? $antecedents : 'Sin antecedentes relevantes registrados.';

        return <<<PROMPT
        Integra los siguientes reportes de percepción (generados por IA especializada, uno por estudio) en UN SOLO informe radiológico correlacionado del mismo episodio de la paciente.

        PACIENTE: {$age} años, sexo {$sex}.
        INFORMACIÓN CLÍNICA: {$clinical}

        ANTECEDENTES DEL EXPEDIENTE:
        {$antecedentsBlock}

        {$studies}

        INSTRUCCIONES:
        1. Correlaciona los hallazgos entre modalidades (qué confirma, qué complementa, qué discrepa).
        2. Si hay estudios de mama, concluye con UNA categoría BI-RADS unificada del episodio (la más alta que los hallazgos justifiquen) y la recomendación de seguimiento correspondiente.
        3. Integra los antecedentes SOLO donde cambien la interpretación o la recomendación (p. ej. heredofamiliar de cáncer de mama).
        4. No inventes hallazgos, mediciones ni comparaciones con estudios que no te di.

        Responde SOLO con estas cuatro secciones, con estos encabezados exactos:

        TÉCNICA:
        [Modalidades y regiones del episodio.]

        HALLAZGOS:
        [Hallazgos integrados, organizados por modalidad y lateralidad.]

        CORRELACIÓN:
        [Correlación entre modalidades y con los antecedentes relevantes.]

        IMPRESIÓN:
        [Conclusión integrada; BI-RADS unificado y recomendación si aplica mama. Cierra indicando que este informe es un borrador de apoyo generado por IA y requiere validación y firma del médico responsable.]
        PROMPT;
    }

    /**
     * @return array{technique: string, findings: string, comparison: string, impression: string}
     */
    private function parseSections(string $text): array
    {
        $grab = function (string $section, array $nextSections) use ($text): string {
            $next = implode('|', array_map(fn ($s) => preg_quote($s, '/'), $nextSections));
            $pattern = $next !== ''
                ? "/{$section}:\s*(.*?)(?=(?:{$next}):)/su"
                : "/{$section}:\s*(.*)$/su";

            return preg_match($pattern, $text, $m) ? trim($m[1]) : '';
        };

        $technique = $grab('TÉCNICA', ['HALLAZGOS', 'CORRELACIÓN', 'IMPRESIÓN']);
        $findings = $grab('HALLAZGOS', ['CORRELACIÓN', 'IMPRESIÓN']);
        $comparison = $grab('CORRELACIÓN', ['IMPRESIÓN']);
        $impression = $grab('IMPRESIÓN', []);

        // Si el modelo no respetó el formato, no perder el contenido.
        if ($findings === '' && $impression === '') {
            $findings = trim($text);
            $impression = 'Ver hallazgos integrados. Borrador IA: requiere validación y firma del médico.';
        }

        return [
            'technique' => $technique,
            'findings' => $findings,
            'comparison' => $comparison,
            'impression' => $impression,
        ];
    }
}

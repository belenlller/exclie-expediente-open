<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Models\InsuranceFieldMap;
use App\Models\InsuranceTemplate;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AutoMapInsuranceFields extends Command
{
    protected $signature = 'insurance:auto-map {template? : Slug de un template específico}';

    protected $description = 'Mapea campos PDF de aseguradoras a conceptos clínicos con Gemini IA';

    private const CLINICAL_FIELDS = <<<TXT
- patient.full_name, patient.first_name, patient.last_name, patient.paternal_last_name, patient.maternal_last_name, patient.birth_date, patient.age, patient.sex, patient.curp, patient.phone, patient.email, patient.address, patient.blood_type
- doctor.full_name, doctor.specialty, doctor.license, doctor.phone, doctor.email, doctor.address, doctor.rfc
- consultation.date, consultation.chief_complaint, consultation.symptoms, consultation.physical_exam, consultation.diagnosis_code, consultation.diagnosis_description, consultation.treatment, consultation.prognosis, consultation.notes
- vitals.weight, vitals.height, vitals.bmi, vitals.blood_pressure, vitals.heart_rate, vitals.respiratory_rate, vitals.temperature, vitals.spo2, vitals.glucose
- insurance.policy_number, insurance.certificate, insurance.company
- history.pathological, history.non_pathological, history.hereditary, history.allergies, history.medications, history.surgical, history.obstetric
- hospital.name, hospital.admission_date, hospital.discharge_date, hospital.stay_type
- other.date_today, other.signature_doctor, other.signature_patient, other.observations
- _skip (para campos decorativos)
TXT;

    public function handle(AiUsageTracker $tracker): int
    {
        $slug = $this->argument('template');

        $query = InsuranceTemplate::query()->where('is_active', true);
        if ($slug) {
            $query->where('slug', $slug);
        }

        $templates = $query->get();

        if ($templates->isEmpty()) {
            $this->warn('No se encontraron templates activos'.($slug ? " con slug {$slug}" : '').'.');
            return self::SUCCESS;
        }

        $totalMapped = 0;
        $totalUnmapped = 0;
        $processedTemplates = 0;
        $errors = 0;

        // Usuario para tracking (primer user; el tracker es fail-safe)
        $trackingUser = User::query()->orderBy('id')->first();

        foreach ($templates as $template) {
            $fields = $template->fieldMaps()->whereNull('clinical_field')->get();

            if ($fields->isEmpty()) {
                $this->line("[{$template->slug}] sin campos pendientes — skip");
                continue;
            }

            $this->info("[{$template->slug}] procesando {$fields->count()} campos...");

            try {
                $mappings = $this->callGemini($template, $fields, $tracker, $trackingUser);

                if (empty($mappings)) {
                    $this->warn('  Gemini devolvió 0 mapeos.');
                    $errors++;
                    continue;
                }

                $mapped = 0;
                $byField = [];
                foreach ($mappings as $m) {
                    if (! is_array($m) || empty($m['pdf_field'])) {
                        continue;
                    }
                    $byField[$m['pdf_field']] = $m;
                }

                foreach ($fields as $field) {
                    $m = $byField[$field->pdf_field_name] ?? null;
                    if (! $m) {
                        continue;
                    }
                    $clinical = $m['clinical_field'] ?? null;
                    if (! $clinical || $clinical === '') {
                        continue;
                    }
                    $field->update([
                        'clinical_field' => $clinical,
                        'format_rule' => $m['format_rule'] ?? null,
                        'transform' => $m['transform'] ?? null,
                    ]);
                    $mapped++;
                }

                $template->recalculateCounts();
                $totalMapped += $mapped;
                $totalUnmapped += ($fields->count() - $mapped);
                $processedTemplates++;

                $this->info("  Mapeados: {$mapped} / {$fields->count()}");
            } catch (\Throwable $e) {
                $errors++;
                Log::error('insurance:auto-map error', [
                    'template' => $template->slug,
                    'error' => $e->getMessage(),
                ]);
                $this->error("  Error: {$e->getMessage()}");
            }
        }

        $this->newLine();
        $this->info('=== Resumen ===');
        $this->line("Templates procesados: {$processedTemplates}");
        $this->line("Campos mapeados: {$totalMapped}");
        $this->line("Campos sin mapear: {$totalUnmapped}");
        $this->line("Errores: {$errors}");

        return self::SUCCESS;
    }

    /**
     * @param  \Illuminate\Support\Collection<int,InsuranceFieldMap>  $fields
     * @return array<int,array<string,mixed>>
     */
    private function callGemini(
        InsuranceTemplate $template,
        $fields,
        AiUsageTracker $tracker,
        ?User $trackingUser,
    ): array {
        $apiKey = config('services.gemini.api_key');
        if (! $apiKey) {
            throw new \RuntimeException('Gemini API key no configurada.');
        }

        $model = config('services.gemini.informes_model', 'gemini-3.8-flash');

        $lines = [];
        foreach ($fields as $i => $f) {
            $idx = $i + 1;
            $name = $f->pdf_field_name;
            $tooltip = $f->tooltip ? " | tooltip: {$f->tooltip}" : '';
            $type = $f->field_type ? " | tipo: {$f->field_type}" : '';
            $lines[] = "{$idx}. {$name}{$type}{$tooltip}";
        }
        $fieldsList = implode("\n", $lines);

        $prompt = "Eres un experto en formularios médicos de aseguradoras mexicanas. "
            ."Analiza estos campos de un formulario PDF de {$template->name} y mapea cada uno al concepto clínico correspondiente.\n\n"
            ."Campos del PDF:\n{$fieldsList}\n\n"
            ."Conceptos clínicos disponibles:\n".self::CLINICAL_FIELDS."\n\n"
            ."Formatos comunes (format_rule): \"M/F\", \"dd/mm/yyyy\", \"UPPERCASE\", texto libre\n"
            ."Transformaciones disponibles (transform): sex_letter, sex_full, date_dmy, date_dmy_slash, date_day, date_month, date_year, uppercase, age_from_birthdate, checkbox_yes, bp_systolic, bp_diastolic\n\n"
            ."Responde SOLO en JSON (array de objetos):\n"
            .'[{"pdf_field": "...", "clinical_field": "...", "format_rule": "...", "transform": "..."}]';

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

        $payload = [
            'contents' => [[
                'parts' => [['text' => $prompt]],
            ]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'temperature' => 0.1,
                'maxOutputTokens' => 16384,
            ],
        ];

        $startTime = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: '.$apiKey],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 180,
        ]);
        $responseBody = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        $elapsedMs = (int) ((microtime(true) - $startTime) * 1000);

        if ($httpCode !== 200) {
            throw new \RuntimeException("Gemini HTTP {$httpCode}: ".substr($responseBody ?? $curlError, 0, 300));
        }

        $result = json_decode($responseBody, true);
        $usage = $result['usageMetadata'] ?? [];

        // Tracking fail-safe — nunca bloquea
        if ($trackingUser) {
            try {
                $tracker->trackGeminiUsage(
                    user: $trackingUser,
                    usageData: $usage,
                    feature: AiFeature::INFORME_ASEGURADORA,
                    modelString: $model,
                    context: "auto-map:{$template->slug}",
                    responseTimeMs: $elapsedMs,
                );
            } catch (\Throwable $e) {
                Log::warning('auto-map: tracking falló (no bloquea)', ['error' => $e->getMessage()]);
            }
        }

        $text = $result['candidates'][0]['content']['parts'][0]['text'] ?? '';
        $clean = preg_replace('/```(?:json)?\s*/i', '', trim($text));
        $clean = trim(preg_replace('/```\s*$/', '', $clean));
        $parsed = json_decode($clean, true);

        if (! is_array($parsed)) {
            Log::warning('auto-map: respuesta no parseable', [
                'template' => $template->slug,
                'response' => substr($text, 0, 500),
            ]);
            return [];
        }

        if (isset($parsed['mappings']) && is_array($parsed['mappings'])) {
            return $parsed['mappings'];
        }

        return $parsed;
    }
}

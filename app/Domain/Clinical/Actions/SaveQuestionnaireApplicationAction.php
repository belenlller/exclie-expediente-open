<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\Services\Scoring\QuestionnaireScorer;
use App\Models\Consultation;
use App\Models\QuestionnaireApplication;
use App\Models\QuestionnaireInstrument;

/**
 * Persiste (o actualiza) la aplicación de un cuestionario ligada a una Consultation.
 *
 * El payload llega en consultation.specialty_data (copia inmutable en la consulta, NOM-004).
 * El PUNTAJE BRUTO se calcula aquí en el servidor — fuente de verdad — vía QuestionnaireScorer.
 * Frontera de licencia: solo brutos.
 */
final class SaveQuestionnaireApplicationAction
{
    public function __construct(
        private readonly QuestionnaireScorer $scorer,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  contenido de specialty_data
     */
    public function execute(Consultation $consultation, array $payload): ?QuestionnaireApplication
    {
        $code = $payload['instrument_code'] ?? null;
        if (! is_string($code) || $code === '') {
            return null;
        }

        $instrument = QuestionnaireInstrument::with('subdomains.items')
            ->where('code', $code)
            ->first();

        if (! $instrument) {
            return null;
        }

        $startItems = $this->intMap($payload['start_items'] ?? []);
        $responses = $this->normalizeResponses($payload['responses'] ?? []);

        $spec = [
            'basal_pre_start_value' => (int) $instrument->basal_pre_start_value,
            'ceiling_consecutive_zeros' => (int) $instrument->ceiling_consecutive_zeros,
            'subdomains' => $instrument->subdomains->map(fn ($sd) => [
                'code' => $sd->code,
                'kind' => $sd->kind,
                'domain_code' => $sd->domain_code,
                'items' => $sd->items->map(fn ($it) => [
                    'number' => (int) $it->number,
                    'scale' => $it->scale,
                ])->all(),
            ])->all(),
        ];

        $rawScores = $this->scorer->scoreInstrument($spec, $startItems, $responses);

        // Etiquetas para una vista de resultados data-driven (display only).
        $labels = [];
        foreach ($instrument->subdomains as $sd) {
            $labels[$sd->code] = [
                'name' => $sd->name,
                'label' => $sd->label,
                'domain_code' => $sd->domain_code,
                'domain_name' => $sd->domain_name,
                'is_problem_behavior' => (bool) $sd->is_problem_behavior,
            ];
        }
        $rawScores['_labels'] = $labels;

        return QuestionnaireApplication::updateOrCreate(
            ['consultation_id' => $consultation->id],
            [
                'questionnaire_instrument_id' => $instrument->id,
                'patient_id' => $consultation->patient_id,
                'organization_id' => $consultation->organization_id,
                'created_by_user_id' => $consultation->created_by_user_id,
                'informant_name' => $payload['informant_name'] ?? null,
                'informant_relationship' => $payload['informant_relationship'] ?? null,
                'subject_age_years' => $payload['subject_age_years'] ?? null,
                'start_items' => $startItems,
                'responses' => $responses,
                'raw_scores' => $rawScores,
                'recommendations' => $payload['recommendations'] ?? null,
                'notes' => $payload['notes'] ?? null,
            ]
        );
    }

    /**
     * @param  array<string|int, mixed>  $map
     * @return array<string, int>
     */
    private function intMap(array $map): array
    {
        $out = [];
        foreach ($map as $code => $value) {
            if (is_numeric($value)) {
                $out[(string) $code] = (int) $value;
            }
        }

        return $out;
    }

    /**
     * Normaliza {code: {item_number: value}} a enteros, descartando vacíos.
     *
     * @param  array<string, mixed>  $responses
     * @return array<string, array<int, int>>
     */
    private function normalizeResponses(array $responses): array
    {
        $out = [];
        foreach ($responses as $code => $items) {
            if (! is_array($items)) {
                continue;
            }
            $clean = [];
            foreach ($items as $number => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                if (is_numeric($value)) {
                    $clean[(int) $number] = (int) $value;
                }
            }
            if ($clean !== []) {
                $out[(string) $code] = $clean;
            }
        }

        return $out;
    }
}

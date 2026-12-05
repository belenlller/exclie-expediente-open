<?php

namespace Database\Seeders;

use App\Models\QuestionnaireInstrument;
use App\Models\QuestionnaireItem;
use App\Models\QuestionnaireSubdomain;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Carga un instrumento ficticio de demostración desde el seed declarativo
 * database/seeders/data/cuestionario_demo_adaptativo.json al catálogo del motor de cuestionarios.
 *
 * Idempotente: re-correrlo deja el catálogo igual (29 reactivos, 5 subdominios). Sirve para probar el motor
 * (captura, punto de inicio, techo y puntaje bruto); no es ni reproduce ningún instrumento publicado. Para usar
 * un instrumento real, cárguelo con un JSON del mismo formato y con la licencia de su titular.
 */
class QuestionnaireDemoInstrumentSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/data/cuestionario_demo_adaptativo.json');

        if (! file_exists($path)) {
            $this->command?->warn("Seed JSON no encontrado: {$path}");

            return;
        }

        $payload = json_decode((string) file_get_contents($path), true);
        $ins = $payload['instrument'] ?? null;

        if (! is_array($ins) || empty($ins['code'])) {
            $this->command?->error('JSON de instrumento inválido o sin code.');

            return;
        }

        DB::transaction(function () use ($ins) {
            $instrument = QuestionnaireInstrument::updateOrCreate(
                ['code' => $ins['code']],
                [
                    'name' => $ins['name'] ?? $ins['code'],
                    'short_name' => $ins['short_name'] ?? null,
                    'version' => $ins['version'] ?? null,
                    'form' => $ins['form'] ?? null,
                    'language' => $ins['language'] ?? 'es-MX',
                    'source' => $ins['source'] ?? null,
                    'license_boundary' => $ins['license_boundary'] ?? 'raw_scores_only',
                    'basal_pre_start_value' => $ins['scoring']['basal_pre_start_value'] ?? 2,
                    'basal_pre_start_pending_validation' => $ins['scoring']['basal_pre_start_pending_validation'] ?? true,
                    'ceiling_consecutive_zeros' => $ins['scoring']['ceiling_consecutive_zeros'] ?? 5,
                    'metadata' => [
                        'license_note' => $ins['license_note'] ?? null,
                        'scales' => $ins['scoring']['scales'] ?? null,
                        'basal_pre_start_note' => $ins['scoring']['basal_pre_start_note'] ?? null,
                        'ceiling_note' => $ins['scoring']['ceiling_note'] ?? null,
                        'raw_formula' => $ins['scoring']['raw_formula'] ?? null,
                    ],
                    'is_active' => true,
                ]
            );

            $sort = 0;

            // --- Subdominios adaptativos ---
            foreach (($ins['domains'] ?? []) as $domain) {
                foreach (($domain['subdomains'] ?? []) as $sd) {
                    $sort++;
                    $subdomain = QuestionnaireSubdomain::updateOrCreate(
                        ['instrument_id' => $instrument->id, 'code' => $sd['code']],
                        [
                            'domain_code' => $domain['code'],
                            'domain_name' => $domain['name'],
                            'name' => $sd['name'],
                            'label' => $sd['label'] ?? null,
                            'kind' => 'adaptive',
                            'item_count' => $sd['item_count'] ?? count($sd['items'] ?? []),
                            'sort_order' => $sort,
                            'start_points' => $sd['start_points'] ?? null,
                            'is_problem_behavior' => false,
                            'separate_index' => false,
                            'reverse_meaning' => false,
                            'excluded_from_abc' => false,
                            'scale_default' => 'standard',
                        ]
                    );

                    $this->syncItems($subdomain, $sd['items'] ?? []);
                }
            }

            // --- Conducta problemática (índice separado) ---
            $pb = $ins['problem_behavior'] ?? null;
            if (is_array($pb)) {
                foreach (($pb['sections'] ?? []) as $section) {
                    $sort++;
                    $subdomain = QuestionnaireSubdomain::updateOrCreate(
                        ['instrument_id' => $instrument->id, 'code' => 'PB_'.$section['code']],
                        [
                            'domain_code' => 'PB',
                            'domain_name' => 'Problemas de Conducta',
                            'name' => $section['name'],
                            'label' => null,
                            'kind' => 'problem_behavior',
                            'item_count' => $section['item_count'] ?? count($section['items'] ?? []),
                            'sort_order' => $sort,
                            'start_points' => $pb['start_points'] ?? null,
                            'is_problem_behavior' => true,
                            'separate_index' => (bool) ($pb['separate_index'] ?? true),
                            'reverse_meaning' => (bool) ($pb['reverse_meaning'] ?? true),
                            'excluded_from_abc' => (bool) ($pb['excluded_from_abc'] ?? true),
                            'scale_default' => 'problem',
                        ]
                    );

                    $this->syncItems($subdomain, $section['items'] ?? []);
                }
            }
        }, attempts: 3);

        $this->command?->info(sprintf(
            'Cuestionario de demostración cargado: %d subdominios, %d ítems.',
            QuestionnaireSubdomain::where('instrument_id', QuestionnaireInstrument::where('code', $ins['code'])->value('id'))->count(),
            QuestionnaireItem::whereIn('subdomain_id', QuestionnaireSubdomain::where('instrument_id', QuestionnaireInstrument::where('code', $ins['code'])->value('id'))->pluck('id'))->count()
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(QuestionnaireSubdomain $subdomain, array $items): void
    {
        $sort = 0;
        foreach ($items as $item) {
            $sort++;
            QuestionnaireItem::updateOrCreate(
                ['subdomain_id' => $subdomain->id, 'number' => $item['number']],
                [
                    'text' => $item['text'],
                    'scale' => $item['scale'] ?? 'standard',
                    'help' => $item['help'] ?? null,
                    'sort_order' => $sort,
                ]
            );
        }
    }
}

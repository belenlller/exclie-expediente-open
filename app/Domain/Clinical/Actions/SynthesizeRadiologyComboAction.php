<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Domain\Clinical\Services\RadiologyComboSynthesisService;
use App\Models\Patient;
use App\Models\RadiologyReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * F2 "Imagen de la Mujer": combina 2+ reportes del mismo paciente (p. ej.
 * mastografía + US mamario del episodio) en un informe integrado vía la capa
 * de síntesis Opus 5. El resultado es un RadiologyReport nuevo en borrador.
 */
class SynthesizeRadiologyComboAction
{
    public function __construct(
        private RadiologyComboSynthesisService $synthesis,
        private AiUsageTracker $tracker,
    ) {}

    /**
     * @param  int[]  $reportIds  Si viene vacío: auto-selecciona el último MG y el último US del paciente.
     */
    public function execute(Patient $patient, User $user, array $reportIds, ?string $clinicalInfo): RadiologyReport
    {
        $reports = $this->resolveReports($patient, $reportIds);

        $start = hrtime(true);
        $result = $this->synthesis->synthesize($patient, $reports, $clinicalInfo);
        $elapsedMs = (int) ((hrtime(true) - $start) / 1_000_000);

        $combo = DB::transaction(function () use ($patient, $user, $reports, $clinicalInfo, $result) {
            return RadiologyReport::create([
                'organization_id' => $patient->organization_id,
                'patient_id' => $patient->id,
                // Linaje: el combo cuelga del upload del primer estudio; los
                // reportes fuente van citados en ai_raw_response.
                'radiology_upload_id' => $reports->first()->radiology_upload_id,
                'generated_by' => 'ai',
                'ai_model' => 'hybrid: medgemma + '.RadiologyComboSynthesisService::MODEL,
                'ai_prompt_version' => RadiologyComboSynthesisService::PROMPT_VERSION,
                'status' => 'draft',
                'modality' => $reports->pluck('modality')->unique()->implode('+'),
                'body_part' => $reports->pluck('body_part')->unique()->implode(', '),
                'clinical_info' => $clinicalInfo,
                'technique_text' => $result['technique'],
                'findings_text' => $result['findings'],
                'comparison_text' => $result['comparison'],
                'impression_text' => $result['impression'],
                'ai_raw_response' => json_encode([
                    'source_report_ids' => $reports->pluck('id')->all(),
                    'usage' => $result['usage'],
                    'raw' => mb_substr($result['raw'], 0, 20000),
                ], JSON_UNESCAPED_UNICODE),
            ]);
        }, attempts: 3);

        // Cobro por tokens reales al precio de claude-opus-5-5 en ai_models.
        $this->tracker->trackGeminiUsage($user, [
            'promptTokenCount' => $result['usage']['input_tokens'],
            'candidatesTokenCount' => $result['usage']['output_tokens'],
        ], AiFeature::INTERPRETACION_IMAGEN, RadiologyComboSynthesisService::MODEL, 'radiologia:combo:'.$combo->id, $elapsedMs);

        return $combo;
    }

    /**
     * @return \Illuminate\Support\Collection<int, RadiologyReport>
     */
    private function resolveReports(Patient $patient, array $reportIds): \Illuminate\Support\Collection
    {
        $query = RadiologyReport::query()
            ->where('patient_id', $patient->id)
            ->where('organization_id', $patient->organization_id)
            // No re-combinar combos: solo reportes de percepción por estudio.
            ->where('ai_prompt_version', '!=', RadiologyComboSynthesisService::PROMPT_VERSION);

        if ($reportIds !== []) {
            $reports = $query->whereIn('id', $reportIds)->orderBy('created_at')->get();

            if ($reports->count() !== count(array_unique($reportIds))) {
                throw new InvalidArgumentException('Uno o más reportes no existen o no pertenecen al paciente.');
            }
        } else {
            // Auto-selección del combo mama: último MG + último US.
            $reports = collect(['MG', 'US'])
                ->map(fn ($mod) => (clone $query)->where('modality', $mod)->orderByDesc('created_at')->orderByDesc('id')->first())
                ->filter()
                ->values();
        }

        if ($reports->count() < 2) {
            throw new InvalidArgumentException('Se necesitan al menos 2 reportes del paciente (p. ej. mastografía y ultrasonido) para el informe combinado.');
        }

        return $reports;
    }
}

<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Actions\SynthesizeRadiologyComboAction;
use App\Domain\Clinical\Services\RadiologyComboSynthesisService;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAntecedent;
use App\Models\RadiologyReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use ReflectionMethod;
use Tests\TestCase;

/**
 * F2 "Imagen de la Mujer": síntesis Opus 5 de combo masto+US.
 * (La llamada a Vertex se prueba con smoke real en prod; aquí el contrato
 * del parser, del prompt y de la selección de reportes fuente.)
 */
class RadiologyComboSynthesisTest extends TestCase
{
    use RefreshDatabase;

    private function makeReport(Patient $patient, User $user, string $modality, array $extra = []): RadiologyReport
    {
        $report = RadiologyReport::create(array_merge([
            'organization_id' => $patient->organization_id,
            'patient_id' => $patient->id,
            'generated_by' => 'ai',
            'ai_model' => 'medgemma-1.5-4b',
            'ai_prompt_version' => strtolower($modality).'-test-v1',
            'status' => 'draft',
            'modality' => $modality,
            'body_part' => 'mama',
            'technique_text' => "Técnica {$modality}",
            'findings_text' => "Hallazgos {$modality}",
            'impression_text' => "Impresión {$modality}",
        ], array_diff_key($extra, ['created_at' => true])));

        // created_at no es fillable: forzarlo cuando el test lo necesita.
        if (isset($extra['created_at'])) {
            $report->forceFill(['created_at' => $extra['created_at']])->saveQuietly();
        }

        return $report;
    }

    private function setupPatient(): array
    {
        $suffix = uniqid();
        $org = Organization::create(['name' => 'Org Combo '.$suffix, 'slug' => 'org-combo-'.$suffix, 'status' => 'active']);
        $user = User::factory()->create(['current_organization_id' => $org->id]);
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'sex' => 'F']);

        return [$org, $user, $patient];
    }

    public function test_parse_sections_extracts_all_four(): void
    {
        $service = new RadiologyComboSynthesisService;
        $m = new ReflectionMethod($service, 'parseSections');
        $m->setAccessible(true);

        $text = "TÉCNICA:\nMastografía y US.\n\nHALLAZGOS:\nNódulo en mama derecha.\n\nCORRELACIÓN:\nEl US confirma el nódulo.\n\nIMPRESIÓN:\nBI-RADS 3. Control en 6 meses.";
        $r = $m->invoke($service, $text);

        $this->assertSame('Mastografía y US.', $r['technique']);
        $this->assertSame('Nódulo en mama derecha.', $r['findings']);
        $this->assertSame('El US confirma el nódulo.', $r['comparison']);
        $this->assertStringContainsString('BI-RADS 3', $r['impression']);
    }

    public function test_parse_sections_survives_malformed_output(): void
    {
        $service = new RadiologyComboSynthesisService;
        $m = new ReflectionMethod($service, 'parseSections');
        $m->setAccessible(true);

        $r = $m->invoke($service, 'Texto libre sin secciones.');
        $this->assertSame('Texto libre sin secciones.', $r['findings']);
        $this->assertNotEmpty($r['impression']);
    }

    public function test_prompt_includes_gine_context_and_birads_rule(): void
    {
        [, $user, $patient] = $this->setupPatient();

        PatientAntecedent::create([
            'organization_id' => $patient->organization_id,
            'patient_id' => $patient->id,
            'antecedent_type' => 'HEREDOFAMILIAR',
            'description' => 'Madre con cáncer de mama a los 48 años',
            'is_denied' => false,
        ]);

        $reports = collect([
            $this->makeReport($patient, $user, 'MG'),
            $this->makeReport($patient, $user, 'US'),
        ]);

        $service = new RadiologyComboSynthesisService;
        $m = new ReflectionMethod($service, 'buildPrompt');
        $m->setAccessible(true);
        $prompt = $m->invoke($service, $patient, $reports, 'tamizaje anual');

        $this->assertStringContainsString('Madre con cáncer de mama', $prompt);
        $this->assertStringContainsString('BI-RADS unificada', $prompt);
        $this->assertStringContainsString('ESTUDIO 1: MG', $prompt);
        $this->assertStringContainsString('ESTUDIO 2: US', $prompt);
        $this->assertStringContainsString('No inventes hallazgos', $prompt);
    }

    public function test_resolve_reports_autoselects_latest_mg_and_us(): void
    {
        [, $user, $patient] = $this->setupPatient();

        $this->makeReport($patient, $user, 'MG', ['created_at' => now()->subDays(9)]);
        $mgNew = $this->makeReport($patient, $user, 'MG', ['created_at' => now()->subDay()]);
        $us = $this->makeReport($patient, $user, 'US', ['created_at' => now()]);
        // Un combo previo NO debe ser fuente
        $this->makeReport($patient, $user, 'MG+US', [
            'ai_prompt_version' => RadiologyComboSynthesisService::PROMPT_VERSION,
        ]);

        $action = app(SynthesizeRadiologyComboAction::class);
        $m = new ReflectionMethod($action, 'resolveReports');
        $m->setAccessible(true);
        $resolved = $m->invoke($action, $patient, []);

        $this->assertEqualsCanonicalizing([$mgNew->id, $us->id], $resolved->pluck('id')->all());
    }

    public function test_resolve_reports_rejects_foreign_and_insufficient(): void
    {
        [, $user, $patient] = $this->setupPatient();
        [, $otherUser, $otherPatient] = $this->setupPatient();

        $mine = $this->makeReport($patient, $user, 'MG');
        $foreign = $this->makeReport($otherPatient, $otherUser, 'US');

        $action = app(SynthesizeRadiologyComboAction::class);
        $m = new ReflectionMethod($action, 'resolveReports');
        $m->setAccessible(true);

        // Reporte de otro paciente → rechazo
        try {
            $m->invoke($action, $patient, [$mine->id, $foreign->id]);
            $this->fail('Debió rechazar el reporte ajeno.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('no pertenecen', $e->getMessage());
        }

        // Solo 1 reporte → rechazo
        try {
            $m->invoke($action, $patient, [$mine->id]);
            $this->fail('Debió exigir al menos 2 reportes.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('al menos 2', $e->getMessage());
        }
    }
}

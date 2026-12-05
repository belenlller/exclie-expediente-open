<?php

namespace Tests\Feature;

use App\Domain\Clinical\Actions\SaveQuestionnaireApplicationAction;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\QuestionnaireApplication;
use App\Models\User;
use Database\Seeders\QuestionnaireDemoInstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Integra el scorer + la persistencia de la aplicación del cuestionario.
 * El puntaje BRUTO se calcula en el servidor (SaveQuestionnaireApplicationAction → QuestionnaireScorer).
 */
class QuestionnaireApplicationTest extends TestCase
{
    use RefreshDatabase;

    private function makeConsultation(array $payload): Consultation
    {
        $org = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $org->id]);
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'birth_state_id' => null,
            'birth_date' => '2018-01-01',
        ]);

        return Consultation::create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'created_by_user_id' => $user->id,
            'consulted_at' => now(),
            'visit_kind' => 'PRIMERA_VEZ',
            'specialty_code' => 'questionnaires',
            'specialty_data' => $payload,
        ]);
    }

    public function test_guarda_la_aplicacion_y_calcula_el_bruto_en_el_servidor(): void
    {
        $this->seed(QuestionnaireDemoInstrumentSeeder::class);

        // Receptivo: inicio en 3 → basal ítems 1,2 = 2*2 = 4.
        // Administrados 3=2, 4=1, 5=2 (5 es Sí/No, valor 2 válido); ítem 6 sin respuesta → corta.
        // Administrado = 5. Bruto REC = 4 + 5 = 9 (calculado a mano).
        // Conducta A: 2+1 = 3 (índice separado).
        $payload = [
            'instrument_code' => 'demo_adaptativo',
            'informant_name' => 'María',
            'informant_relationship' => 'Madre',
            'subject_age_years' => 6,
            'start_items' => ['REC' => 3],
            'responses' => [
                'REC' => [3 => 2, 4 => 1, 5 => 2],
                'PB_A' => [1 => 2, 2 => 1],
            ],
            'recommendations' => ['REC' => 'Estimulación del lenguaje.', 'global' => 'Seguimiento mensual.'],
        ];

        $consultation = $this->makeConsultation($payload);

        $app = app(SaveQuestionnaireApplicationAction::class)->execute($consultation, $payload);

        $this->assertNotNull($app);
        $this->assertDatabaseHas('questionnaire_applications', [
            'consultation_id' => $consultation->id,
            'informant_name' => 'María',
        ]);

        $raw = $app->fresh()->raw_scores;

        // Bruto del subdominio Receptivo, calculado a mano.
        $this->assertSame(9, $raw['adaptive_subdomains']['REC']['raw']);
        $this->assertSame(4, $raw['adaptive_subdomains']['REC']['basal_points']);
        $this->assertSame(5, $raw['adaptive_subdomains']['REC']['administered_sum']);

        // Conducta problemática: bucket separado, fuera del adaptativo y del ABC.
        $this->assertSame(3, $raw['problem_behavior']['PB_A']['raw']);
        $this->assertArrayNotHasKey('PB', $raw['adaptive_domains']);
        $this->assertNull($raw['abc']);
        $this->assertSame('raw_scores_only', $raw['license_boundary']);
    }

    public function test_yes_no_invalido_es_rechazado(): void
    {
        $this->seed(QuestionnaireDemoInstrumentSeeder::class);

        // Ítem 5 de Receptivo es Sí/No (2/0); el valor 1 debe lanzar excepción.
        $payload = [
            'instrument_code' => 'demo_adaptativo',
            'start_items' => ['REC' => 1],
            'responses' => ['REC' => [1 => 2, 2 => 2, 3 => 2, 4 => 2, 5 => 1]],
        ];
        $consultation = $this->makeConsultation($payload);

        $this->expectException(\InvalidArgumentException::class);
        app(SaveQuestionnaireApplicationAction::class)->execute($consultation, $payload);
    }

    public function test_re_guardar_es_idempotente_por_consultation(): void
    {
        $this->seed(QuestionnaireDemoInstrumentSeeder::class);

        $payload = [
            'instrument_code' => 'demo_adaptativo',
            'start_items' => ['REC' => 1],
            'responses' => ['REC' => [1 => 2, 2 => 2]],
        ];
        $consultation = $this->makeConsultation($payload);

        $action = app(SaveQuestionnaireApplicationAction::class);
        $action->execute($consultation, $payload);
        $action->execute($consultation, $payload);

        $this->assertSame(1, QuestionnaireApplication::where('consultation_id', $consultation->id)->count());
    }
}

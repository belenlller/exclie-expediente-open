<?php

namespace Tests\Feature;

use App\Domain\Clinical\Actions\CreateQuestionnaireInvitationAction;
use App\Domain\Clinical\Actions\LinkInvitationToConsultationAction;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\QuestionnaireInvitation;
use App\Models\User;
use Database\Seeders\QuestionnaireDemoInstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Importación de un magic link enviado a la consulta firmada (captura-y-firma).
 * El registro clínico nace cuando el médico guarda; la invitación queda consumida.
 */
class ImportQuestionnaireInvitationTest extends TestCase
{
    use RefreshDatabase;

    private function scaffold(): array
    {
        $this->seed(QuestionnaireDemoInstrumentSeeder::class);
        $org = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $org->id]);
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'birth_state_id' => null,
            'birth_date' => '2018-01-01',
        ]);

        $invitation = app(CreateQuestionnaireInvitationAction::class)
            ->execute($patient, 'demo_adaptativo', 5, $user);
        $invitation->forceFill([
            'status' => QuestionnaireInvitation::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'responses' => ['REC' => [3 => 2, 4 => 1]],
            'start_items' => ['REC' => 3],
        ])->save();

        $consultation = Consultation::create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'created_by_user_id' => $user->id,
            'consulted_at' => now(),
            'visit_kind' => 'PRIMERA_VEZ',
            'specialty_code' => 'questionnaires',
            'specialty_data' => ['instrument_code' => 'demo_adaptativo'],
        ]);

        return compact('org', 'user', 'patient', 'invitation', 'consultation');
    }

    public function test_liga_invitacion_enviada_a_la_consulta(): void
    {
        ['invitation' => $inv, 'consultation' => $consultation] = $this->scaffold();

        $linked = app(LinkInvitationToConsultationAction::class)->execute($inv->token, $consultation);

        $this->assertNotNull($linked);
        $this->assertSame($consultation->id, $inv->fresh()->consultation_id);
        $this->assertSame(QuestionnaireInvitation::STATUS_SUBMITTED, $inv->fresh()->status);
    }

    public function test_no_liga_invitacion_no_enviada(): void
    {
        ['invitation' => $inv, 'consultation' => $consultation] = $this->scaffold();
        $inv->forceFill(['status' => QuestionnaireInvitation::STATUS_IN_PROGRESS, 'submitted_at' => null])->save();

        $linked = app(LinkInvitationToConsultationAction::class)->execute($inv->token, $consultation);

        $this->assertNull($linked);
        $this->assertNull($inv->fresh()->consultation_id);
    }

    public function test_no_liga_a_traves_de_otra_organizacion(): void
    {
        ['invitation' => $inv] = $this->scaffold();
        $otherOrg = Organization::factory()->create();
        $otherUser = User::factory()->create(['current_organization_id' => $otherOrg->id]);
        $otherPatient = Patient::factory()->create([
            'organization_id' => $otherOrg->id,
            'birth_state_id' => null,
        ]);
        $foreignConsultation = Consultation::create([
            'organization_id' => $otherOrg->id,
            'patient_id' => $otherPatient->id,
            'created_by_user_id' => $otherUser->id,
            'consulted_at' => now(),
            'visit_kind' => 'PRIMERA_VEZ',
        ]);

        $linked = app(LinkInvitationToConsultationAction::class)->execute($inv->token, $foreignConsultation);

        $this->assertNull($linked);
        $this->assertNull($inv->fresh()->consultation_id);
    }
}

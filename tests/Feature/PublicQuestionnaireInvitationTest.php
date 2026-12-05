<?php

namespace Tests\Feature;

use App\Domain\Clinical\Actions\CreateQuestionnaireInvitationAction;
use App\Domain\Clinical\Actions\RecordInvitationOpenAction;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\QuestionnaireInvitation;
use App\Models\User;
use Database\Seeders\QuestionnaireDemoInstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Flujo público del magic link: apertura sin login, conteo de aperturas, caducidad,
 * borrador, envío y frontera de licencia.
 */
class PublicQuestionnaireInvitationTest extends TestCase
{
    use RefreshDatabase;

    private function makeInvitation(array $overrides = []): QuestionnaireInvitation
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

        if ($overrides !== []) {
            $invitation->forceFill($overrides)->save();
        }

        return $invitation->fresh();
    }

    public function test_visitante_anonimo_abre_el_enlace(): void
    {
        $inv = $this->makeInvitation();

        $this->get("/q/{$inv->token}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Public/QuestionnaireFill')
                ->where('token', $inv->token)
                ->has('instrument.subdomains'));

        $this->assertSame(1, $inv->fresh()->opens_count);
        $this->assertSame(QuestionnaireInvitation::STATUS_IN_PROGRESS, $inv->fresh()->status);
    }

    public function test_refresh_misma_sesion_no_quema_intento_pero_sesion_nueva_si(): void
    {
        $inv = $this->makeInvitation();
        $action = app(RecordInvitationOpenAction::class);

        $this->assertSame('ok', $action->execute($inv, 'sess-A', '1.1.1.1'));
        $this->assertSame('ok', $action->execute($inv->fresh(), 'sess-A', '1.1.1.1')); // refresh
        $this->assertSame(1, $inv->fresh()->opens_count);

        $this->assertSame('ok', $action->execute($inv->fresh(), 'sess-B', '2.2.2.2'));
        $this->assertSame(2, $inv->fresh()->opens_count);

        $this->assertSame('ok', $action->execute($inv->fresh(), 'sess-C', '3.3.3.3'));
        $this->assertSame(3, $inv->fresh()->opens_count);

        // 4ª sesión distinta → agotado.
        $this->assertSame('exhausted', $action->execute($inv->fresh(), 'sess-D', '4.4.4.4'));
        $this->assertSame(3, $inv->fresh()->opens_count);
    }

    public function test_enlace_caducado_muestra_pagina_cerrada(): void
    {
        $inv = $this->makeInvitation(['expires_at' => now()->subMinute()]);

        $this->get("/q/{$inv->token}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Public/QuestionnaireThanks')
                ->where('variant', 'closed')
                ->where('reason', 'expired'));
    }

    public function test_guarda_borrador_y_envia(): void
    {
        $inv = $this->makeInvitation();

        $this->postJson("/q/{$inv->token}/draft", [
            'responses' => ['REC' => [3 => 2, 4 => 1]],
            'start_items' => ['REC' => 3],
            'informant_name' => 'María',
            'informant_relationship' => 'Madre',
            'subject_age_years' => 6,
        ])->assertOk()->assertJson(['ok' => true]);

        $fresh = $inv->fresh();
        $this->assertSame(QuestionnaireInvitation::STATUS_IN_PROGRESS, $fresh->status);
        $this->assertSame('María', $fresh->informant_name);

        $this->post("/q/{$inv->token}/submit", [
            'responses' => ['REC' => [3 => 2, 4 => 1]],
            'start_items' => ['REC' => 3],
            'informant_name' => 'María',
            'informant_relationship' => 'Madre',
            'subject_age_years' => 6,
        ])->assertRedirect();

        $fresh = $inv->fresh();
        $this->assertSame(QuestionnaireInvitation::STATUS_SUBMITTED, $fresh->status);
        $this->assertNotNull($fresh->submitted_at);
        $this->assertNotNull($fresh->submitted_ip);
    }

    public function test_frontera_de_licencia_rechaza_recomendaciones(): void
    {
        $inv = $this->makeInvitation();

        $this->postJson("/q/{$inv->token}/draft", [
            'responses' => ['REC' => [3 => 2]],
            'recommendations' => ['REC' => 'no permitido'],
        ])->assertStatus(422);
    }

    public function test_no_se_puede_enviar_a_un_enlace_revocado(): void
    {
        $inv = $this->makeInvitation(['status' => QuestionnaireInvitation::STATUS_REVOKED]);

        $this->postJson("/q/{$inv->token}/draft", [
            'responses' => ['REC' => [3 => 2]],
        ])->assertStatus(410);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\QuestionnaireDemoInstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionnaireCatalogApiTest extends TestCase
{
    use RefreshDatabase;

    private function actingUser(): User
    {
        $org = Organization::factory()->create();

        return User::factory()->create([
            'current_organization_id' => $org->id,
            'email_verified_at' => now(),
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
    }

    public function test_devuelve_el_arbol_completo_del_instrumento(): void
    {
        $this->seed(QuestionnaireDemoInstrumentSeeder::class);

        $instrument = $this->actingAs($this->actingUser())
            ->getJson('/api/questionnaires/demo_adaptativo')
            ->assertOk()
            ->assertJsonPath('instrument.code', 'demo_adaptativo')
            ->json('instrument');

        $this->assertCount(5, $instrument['subdomains']);

        $totalItems = array_sum(array_map(
            fn ($sd) => count($sd['items']),
            $instrument['subdomains']
        ));
        $this->assertSame(29, $totalItems);

        // La frontera de licencia viaja en la metadata de scoring.
        $this->assertSame(5, $instrument['ceiling_consecutive_zeros']);
        $this->assertSame(2, $instrument['basal_pre_start_value']);
    }

    public function test_lista_instrumentos_activos(): void
    {
        $this->seed(QuestionnaireDemoInstrumentSeeder::class);

        $this->actingAs($this->actingUser())
            ->getJson('/api/questionnaires')
            ->assertOk()
            ->assertJsonPath('instruments.0.code', 'demo_adaptativo');
    }

    public function test_requiere_autenticacion(): void
    {
        $this->getJson('/api/questionnaires/demo_adaptativo')->assertUnauthorized();
    }
}

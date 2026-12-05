<?php

namespace Tests\Feature\Compliance;

use App\Domain\Identity\Services\NovedadesService;
use App\Models\User;
use App\Models\UserCustomization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * Novedades del personal: se muestran una vez, se filtran por e.firma y nunca al paciente.
 */
class NovedadesTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        Role::findOrCreate('Paciente', 'web');
    }

    private function titulos(?array $novedades): array
    {
        return array_column($novedades['diapositivas'] ?? [], 'titulo');
    }

    public function test_el_medico_la_ve_pendiente_hasta_marcarla_vista(): void
    {
        $service = app(NovedadesService::class);
        $this->assertTrue($service->paraUsuario($this->doctor)['pendiente']);

        $clave = config('novedades.actual');
        $this->actingAs($this->doctor)->postJson("/v2/novedades/$clave/vista")->assertNoContent();
        $this->actingAs($this->doctor)->postJson("/v2/novedades/$clave/vista")->assertNoContent();

        $this->assertFalse($service->paraUsuario($this->doctor->fresh())['pendiente']);
        $this->assertDatabaseCount('announcement_reads', 1);
        $this->actingAs($this->doctor)->postJson('/v2/novedades/no-existe/vista')->assertNotFound();
    }

    public function test_la_diapositiva_de_e_firma_depende_del_despliegue_gradual(): void
    {
        $this->doctor->forceFill(['created_at' => '2026-03-01 12:00:00'])->save();
        $service = app(NovedadesService::class);
        $sinFirma = $this->titulos($service->paraUsuario($this->doctor));
        $this->assertContains('Próximamente: receta firmada con e.firma', $sinFirma);
        $this->assertNotContains('Receta firmada con tu e.firma del SAT', $sinFirma);

        UserCustomization::create(['user_id' => $this->doctor->id, 'ux_overrides' => ['compliance_2026' => true]]);
        $conFirma = $this->titulos($service->paraUsuario($this->doctor->fresh()));
        $this->assertContains('Receta firmada con tu e.firma del SAT', $conFirma);
        $this->assertNotContains('Próximamente: receta firmada con e.firma', $conFirma);
    }

    public function test_el_paciente_no_recibe_novedades(): void
    {
        $paciente = User::factory()->create();
        $paciente->assignRole('Paciente');

        $this->assertNull(app(NovedadesService::class)->paraUsuario($paciente));
    }
}

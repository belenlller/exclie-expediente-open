<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Services\DermatomeSnapshotRenderer;
use App\Models\Dermatome;
use App\Models\DermatomeAssessment;
use App\Models\DermatomeAssessmentMark;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * El PNG del registro firmado se compone en el SERVIDOR.
 *
 * Antes lo armaba el navegador con Konva y viajaba como data-URL. Hacerlo aquí
 * es lo que permite reproducir el registro dentro de diez años sin depender del
 * navegador que tuviera abierto el médico — que es justo el punto de NOM-004.
 */
class DermatomeSnapshotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);

        // El .env de desarrollo trae bucket de GCS y phpunit.xml no lo anula, así
        // que la Action resolvería 'gcs' y escribiría fuera del disco falso.
        // Anularlo aquí hace la prueba determinista.
        config(['filesystems.disks.gcs.bucket' => null]);

        $this->seed(\Database\Seeders\DermatomesSeeder::class);
    }

    private function medico(Organization $org): User
    {
        $u = User::factory()->create([
            'current_organization_id' => $org->id,
            'password_changed_at' => now(),
            'is_onboarding_complete' => true,
            'is_active' => true,
            'active_specialties' => ['dermatomes'],
        ]);
        $org->users()->attach($u->id, ['role' => 'doctor']);

        return $u;
    }

    private function evaluacionConMarcas(int $cuantas = 3): array
    {
        $org = Organization::factory()->create();
        $medico = $this->medico($org);
        $paciente = Patient::factory()->create(['organization_id' => $org->id]);
        $paciente->doctors()->syncWithoutDetaching([$medico->id => [
            'role' => 'owner',
            'permissions' => json_encode(['view_all_consultations' => true]),
            'granted_by_user_id' => $medico->id,
            'access_granted_at' => now(),
        ]]);

        $a = DermatomeAssessment::create([
            'patient_id' => $paciente->id,
            'doctor_id' => $medico->id,
            'organization_id' => $org->id,
            'figure' => 'male',
            'event_label' => 'Exploración inicial',
            'notes' => 'Patrón radicular izquierdo, correlacionar con RM lumbar.',
            'source_type' => 'native',
            'immutable' => false,
        ]);

        foreach (Dermatome::limit($cuantas)->get() as $i => $d) {
            DermatomeAssessmentMark::create([
                'dermatome_assessment_id' => $a->id,
                'dermatome_id' => $d->id,
                'side' => 'left_anterior',
                'color' => '#f44336',
                'pain_level' => 4 + $i,
                'pain_type' => 'urente',
                'notes' => 'Hallazgo '.($i + 1),
            ]);
        }

        return [$a->refresh(), $medico];
    }

    public function test_el_snapshot_compone_ambas_vistas_con_leyenda(): void
    {
        [$a] = $this->evaluacionConMarcas();

        $render = app(DermatomeSnapshotRenderer::class)->render($a);

        $this->assertNotNull($render, 'No se generó el snapshot (¿faltan las figuras en public/anatomy/figures?).');

        $info = getimagesizefromstring($render['png']);
        $this->assertNotFalse($info);

        // Dos vistas lado a lado + franja de leyenda: más ancho que alto por vista.
        $this->assertGreaterThan(1600, $render['width'], 'El snapshot debería incluir anterior Y posterior.');
        $this->assertGreaterThan(1960, $render['height'], 'Falta la franja con la leyenda y la firma.');
        $this->assertSame($render['width'], $info[0]);
        $this->assertSame($render['height'], $info[1]);
    }

    public function test_firmar_guarda_el_snapshot_y_sus_dimensiones(): void
    {
        Storage::fake('public');
        [$a, $medico] = $this->evaluacionConMarcas();

        $this->actingAs($medico)
            ->postJson(route('v2.dermatome-assessments.sign', ['assessment' => $a->id]))
            ->assertOk();

        $a->refresh();

        $this->assertTrue($a->immutable);
        $this->assertNotNull($a->snapshot_url);
        $this->assertStringContainsString("dermatomes/patients/{$a->patient_id}/", $a->snapshot_url);

        // Regresión directa: el controller enviaba 'snapshot_width' y la Action
        // leía 'width', así que estas dos columnas quedaban SIEMPRE en NULL.
        $this->assertNotNull($a->snapshot_width, 'snapshot_width quedó NULL');
        $this->assertNotNull($a->snapshot_height, 'snapshot_height quedó NULL');

        Storage::disk('public')->assertExists($a->snapshot_url);
    }

    public function test_si_falta_la_figura_la_firma_procede_sin_imagen(): void
    {
        Storage::fake('public');
        [$a, $medico] = $this->evaluacionConMarcas();

        // El enum de `figure` solo admite male|female, así que se simula que el
        // renderizador no encuentra la figura, que es el caso real a cubrir.
        $this->mock(DermatomeSnapshotRenderer::class, fn ($m) => $m->shouldReceive('render')->andReturn(null));

        $this->actingAs($medico)
            ->postJson(route('v2.dermatome-assessments.sign', ['assessment' => $a->id]))
            ->assertOk();

        $a->refresh();
        $this->assertTrue($a->immutable);
        $this->assertNull($a->snapshot_url);
        $this->assertCount(3, $a->marks);
    }
}

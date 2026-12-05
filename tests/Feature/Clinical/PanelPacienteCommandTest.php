<?php

namespace Tests\Feature\Clinical;

use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAnthropometric;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * exclie:panel-paciente — diagnóstico de solo lectura y respaldo idempotente de antropometría
 * desde consultas de Nutrición/Bariatría. Datos ficticios.
 */
class PanelPacienteCommandTest extends TestCase
{
    use RefreshDatabase;

    private Patient $patient;

    private Consultation $consulta;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);

        $org = Organization::create(['name' => 'Clínica Ficticia', 'slug' => 'clinica-ficticia-cmd', 'status' => 'active']);
        $this->patient = Patient::factory()->create(['organization_id' => $org->id]);

        // Consulta de Nutrición cargada sin pasar por SyncNutritionAnthropometryAction (como un script viejo).
        $this->consulta = Consultation::withoutEvents(fn () => Consultation::factory()->create([
            'organization_id' => $org->id,
            'patient_id' => $this->patient->id,
            'consulted_at' => '2026-03-01 10:00:00',
            'specialty_code' => 'nutrition_bariatric',
            'specialty_data' => ['antropometria' => ['peso_kg' => 92.4, 'talla_m' => 1.76, 'cintura_cm' => 101]],
            'weight_kg' => null, 'height_m' => null, 'bmi' => null,
        ]));
    }

    public function test_sin_banderas_es_solo_lectura(): void
    {
        $this->artisan('exclie:panel-paciente', ['patient' => $this->patient->id])
            ->expectsOutputToContain('sin su medición en patient_anthropometrics: 1')
            ->expectsOutputToContain('Solo lectura')
            ->assertSuccessful();

        $this->assertSame(0, PatientAnthropometric::count());
    }

    public function test_backfill_sin_confirm_simula_y_no_escribe(): void
    {
        $this->artisan('exclie:panel-paciente', ['patient' => $this->patient->id, '--backfill' => true])
            ->expectsOutputToContain('SIMULACIÓN')
            ->assertSuccessful();

        $this->assertSame(0, PatientAnthropometric::count());
    }

    public function test_backfill_confirmado_escribe_una_vez_y_no_toca_la_consulta(): void
    {
        $this->artisan('exclie:panel-paciente', ['patient' => $this->patient->id, '--backfill' => true, '--confirm' => true])
            ->expectsOutputToContain('Respaldo escrito: 1')
            ->assertSuccessful();

        $this->artisan('exclie:panel-paciente', ['patient' => $this->patient->id, '--backfill' => true, '--confirm' => true])
            ->expectsOutputToContain('Nada que respaldar')
            ->assertSuccessful();

        $this->assertSame(1, PatientAnthropometric::count());
        $m = PatientAnthropometric::first();
        $this->assertEqualsWithDelta(92.4, $m->weight_kg, 0.001);
        $this->assertEqualsWithDelta(176.0, $m->height_cm, 0.001);
        $this->assertEqualsWithDelta(101.0, $m->waist_cm, 0.001);

        // NOM-004: la consulta cerrada no se edita.
        $this->assertNull($this->consulta->fresh()->weight_kg);
    }
}

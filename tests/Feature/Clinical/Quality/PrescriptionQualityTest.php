<?php

namespace Tests\Feature\Clinical\Quality;

use App\Models\Consultation;
use App\Models\Medication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Receta estructurada y búsqueda de medicamentos con fallback a BD (regla 7); vitales sin
 * valores por defecto (auditoría calidad 2026-10-02).
 */
class PrescriptionQualityTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
    }

    private function medication(array $attrs = []): Medication
    {
        return Medication::withoutSyncingToSearch(fn () => Medication::create($attrs + [
            'organization_id' => $this->org->id, 'name' => 'Amoxil', 'generic_name' => 'Amoxicilina',
            'presentation' => 'Cápsulas', 'concentration' => '500 mg', 'is_active' => true,
            'created_by_user_id' => $this->doctor->id,
        ]));
    }

    public function test_busqueda_de_medicamentos_cae_a_bd_sin_meilisearch(): void
    {
        $this->medication();
        $this->medication(['name' => 'Inactivo', 'generic_name' => 'Amoxicilina', 'is_active' => false]);
        $this->medication(['name' => 'Otro org', 'organization_id' => \App\Models\Organization::create(['name' => 'B', 'slug' => 'b-'.uniqid(), 'status' => 'active'])->id]);

        $res = $this->actingAs($this->doctor)->getJson(route('clinical.medications.search', ['q' => 'amoxi']))->assertOk();

        $this->assertSame(['Amoxil'], collect($res->json('medications'))->pluck('commercial_name')->all());
        $this->assertSame('Amoxicilina', $res->json('medications.0.generic_name'));
    }

    public function test_autocompletado_trae_la_ultima_indicacion_del_medico(): void
    {
        $med = $this->medication();
        $c = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'created_by_user_id' => $this->doctor->id]);
        $c->prescriptions()->create(['medication' => 'Amoxil', 'medication_id' => $med->id, 'dosage' => '1 cápsula', 'frequency' => 'Cada 8 horas', 'duration' => '7 días', 'route' => 'Oral']);

        $res = $this->actingAs($this->doctor)->getJson(route('clinical.medications.search', ['q' => 'Amox']))->assertOk();

        $this->assertSame(['dosage' => '1 cápsula', 'frequency' => 'Cada 8 horas', 'duration' => '7 días', 'route' => 'Oral'], $res->json('medications.0.last_used'));
    }

    public function test_receta_estructurada_se_guarda_como_texto_compatible_con_impresion(): void
    {
        $this->storeConsultation(['prescriptions' => [[
            'medication' => 'Amoxil', 'dosage' => '1 cápsula de 500 mg', 'frequency' => 'Cada 8 horas',
            'duration' => '7 días', 'route' => 'Oral', 'generic_name' => 'Amoxicilina',
        ]]])->assertRedirect()->assertSessionHasNoErrors();

        $rx = Consultation::latest('id')->first()->prescriptions()->first();
        $this->assertSame(['Cada 8 horas', '7 días', 'Oral'], [$rx->frequency, $rx->duration, $rx->route]);
    }

    public function test_consulta_sin_temperatura_queda_sin_temperatura(): void
    {
        $this->storeConsultation()->assertRedirect();

        $this->assertNull(Consultation::latest('id')->first()->temperature_c);
    }
}

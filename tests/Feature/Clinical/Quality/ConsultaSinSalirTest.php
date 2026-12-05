<?php

namespace Tests\Feature\Clinical\Quality;

use App\Domain\Clinical\Services\Specialty\GynObHistoryPrefillService;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\MedicalCatalog;
use App\Models\Patient;
use App\Models\PatientAntecedent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Comentarios de una médica usuaria del 2026-10-20: trabajar sin salir de la consulta (consultas
 * anteriores, antecedentes gineco-obstétricos precargados), "Mis diagnósticos" y PDF descargable.
 */
class ConsultaSinSalirTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        // Las consultas anteriores pasan por ConsultationPolicy::view, como la pantalla de la consulta.
        \Spatie\Permission\Models\Permission::findOrCreate('ver consultas', 'web');
        \Spatie\Permission\Models\Role::findByName('Médico', 'web')->givePermissionTo('ver consultas');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function consultation(array $attrs = []): Consultation
    {
        $this->storeConsultation(['consulted_at' => $attrs['consulted_at'] ?? now()->format('Y-m-d H:i:s')])->assertSessionHasNoErrors();
        $c = Consultation::withoutGlobalScopes()->latest('id')->first();
        $c->forceFill($attrs)->save();

        return $c;
    }

    private function gynAntecedent(array $attrs = []): PatientAntecedent
    {
        return PatientAntecedent::create($attrs + [
            'organization_id' => $this->org->id,
            'patient_id' => $this->patient->id,
            'antecedent_type' => 'GINECOLOGICO',
            'description' => 'G:4 P:3 | Menarca: 14a | Irregular',
            'menarca' => 14, 'gestas' => 4, 'partos' => 3, 'ritmo' => 'Irregular',
            'pap_fecha' => '2025-05-10',
            'notas_ginecologicas' => 'Ectópico: 1',
            'created_by_user_id' => $this->doctor->id,
        ]);
    }

    public function test_la_consulta_ginecologica_nueva_abre_con_los_antecedentes_de_la_paciente(): void
    {
        $this->gynAntecedent();

        $prefill = app(GynObHistoryPrefillService::class)->forPatient($this->patient, $this->org->id);

        $this->assertSame(14, $prefill['gyn']['menarca']);
        $this->assertSame('Irregular', $prefill['gyn']['ritmo']);
        $this->assertSame('2025-05-10', $prefill['gyn']['pap_fecha']);
        $this->assertSame(4, $prefill['ob_history']['gestas']);
        $this->assertArrayNotHasKey('fum', $prefill['gyn'], 'la FUM cambia en cada visita: no se precarga');
        $this->assertStringContainsString('Ectópico: 1', $prefill['resumen']);

        $this->actingAs($this->doctor)
            ->get(route('v2.consultations.create', ['patient_id' => $this->patient->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('gynObPrefill.gyn.menarca', 14));
    }

    public function test_lo_de_la_ultima_consulta_ginecologica_gana_sobre_el_antecedente(): void
    {
        $this->gynAntecedent();
        $this->consultation([
            'specialty_code' => 'gyn',
            'specialty_data' => ['gyn' => ['menarca' => 13, 'mpf' => 'DIU'], 'ob_history' => ['gestas' => 5]],
        ]);

        $prefill = app(GynObHistoryPrefillService::class)->forPatient($this->patient, $this->org->id);

        $this->assertSame(13, $prefill['gyn']['menarca']);
        $this->assertSame('DIU', $prefill['gyn']['mpf']);
        $this->assertSame(5, $prefill['ob_history']['gestas']);
        $this->assertSame(3, $prefill['ob_history']['partos'], 'lo que la consulta no trae sale del antecedente');
    }

    public function test_consultas_anteriores_sin_salir_de_la_actual(): void
    {
        $vieja = $this->consultation(['consulted_at' => '2026-08-19 12:00:00', 'weight_kg' => 67.6, 'bp_systolic' => 110,
            'bp_diastolic' => 70, 'reason' => 'Ciclos irregulares', 'objective' => 'Útero en RVF de 7 cm',
            'specialty_code' => 'gyn', 'specialty_data' => ['gyn' => ['menarca' => 12]]]);
        $actual = $this->consultation(['consulted_at' => '2026-10-20 17:00:00']);

        $list = $this->actingAs($this->doctor)
            ->getJson(route('clinical.patients.consultations.recent', [$this->patient->id, 'exclude' => $actual->id]))
            ->assertOk()
            ->json('consultations');
        $this->assertSame([$vieja->id], array_column($list, 'id'));
        $this->assertEquals(67.6, $list[0]['weight_kg']);
        $this->assertSame('2026-08-19T12:00:00', $list[0]['consulted_at'], 'hora de pared, sin zona');

        $detail = $this->getJson(route('clinical.patients.consultations.quick-view', [$this->patient->id, $vieja->id]))
            ->assertOk()
            ->json('consultation');
        $this->assertSame('Útero en RVF de 7 cm', $detail['notes']['Objetivo (O)']);
        $this->assertContains(['label' => 'Antecedentes ginecológicos › Menarca', 'value' => '12'], $detail['specialty']);
    }

    public function test_consultas_anteriores_respetan_el_acceso_a_la_paciente(): void
    {
        $vieja = $this->consultation();
        $otraPaciente = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $otraPaciente->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);

        // La consulta no es de esa paciente: 404 aunque el médico vea a las dos.
        $this->actingAs($this->doctor)
            ->getJson(route('clinical.patients.consultations.quick-view', [$otraPaciente->id, $vieja->id]))
            ->assertNotFound();

        $ajeno = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $ajeno->assignRole('Médico');
        $ajeno->organizations()->attach($this->org->id);
        // Sin acceso a la paciente ni siquiera la encuentra (scope de visibilidad) o se le niega.
        $status = $this->actingAs($ajeno)->getJson(route('clinical.patients.consultations.recent', $this->patient->id))->status();
        $this->assertContains($status, [403, 404]);
    }

    public function test_mis_diagnosticos_son_los_que_el_medico_ya_uso_del_mas_usado_al_menos(): void
    {
        $poco = MedicalCatalog::create(['code' => 'N95.1', 'description' => 'Estados menopáusicos', 'type' => 'CIE10']);
        $mucho = MedicalCatalog::create(['code' => 'QA42', 'description' => 'Supervisión de embarazo normal', 'type' => 'CIE11']);
        MedicalCatalog::create(['code' => 'J00', 'description' => 'Rinofaringitis aguda', 'type' => 'CIE10']);

        foreach ([$mucho, $mucho, $poco] as $cat) {
            $c = $this->consultation();
            ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => strtolower($cat->type) === 'cie10' ? 'icd10' : 'icd11',
                'code' => $cat->code, 'description' => $cat->description, 'is_primary' => true, 'medical_catalog_id' => $cat->id]);
        }

        $this->actingAs($this->doctor)->getJson(route('clinical.medical-catalogs.mine'))
            ->assertOk()
            ->assertJsonPath('results.0.id', $mucho->id)
            ->assertJsonPath('results.1.id', $poco->id)
            ->assertJsonCount(2, 'results');

        $this->getJson(route('clinical.medical-catalogs.mine', ['q' => 'menop']))
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.code', 'N95.1');
    }

    public function test_la_receta_se_puede_descargar_en_vez_de_abrir_en_el_visor(): void
    {
        $c = $this->consultation();

        $this->actingAs($this->doctor)
            ->get(route('clinical.consultations.print-prescription', [$c->id, 'download' => 1]))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=receta-'.$c->id.'.pdf');

        $this->get(route('clinical.consultations.print-prescription', $c->id))
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename=receta-'.$c->id.'.pdf');
    }
}

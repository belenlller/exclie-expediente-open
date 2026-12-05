<?php

namespace Tests\Feature\Clinical\Quality;

use App\Ai\Tools\PatientContextTool;
use App\Domain\Clinical\Services\Specialty\ObstetricContextService;
use App\Models\Consultation;
use App\Models\UserCustomization;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

/**
 * Tipo de consulta Ginecológica / Obstétrica para quien usa ambas especialidades
 * (petición de una médica usuaria, 2026-10-09): fechado del embarazo, FUM previa en las tres formas
 * de specialty_data y tipo sugerido al abrir Nueva Consulta.
 */
class GynObConsultationTypeTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        $this->doctor->update(['active_specialties' => ['ob', 'gyn'], 'default_specialty_code' => 'ob']);
        UserCustomization::create(['user_id' => $this->doctor->id, 'ux_overrides' => ['consultation_type_selector' => true]]);
        $this->doctor->unsetRelation('customization');
    }

    private function obstetricConsultation(string $code, array $data, string $consultedAt): Consultation
    {
        $this->storeConsultation(['consulted_at' => $consultedAt])->assertSessionHasNoErrors();
        $c = Consultation::withoutGlobalScopes()->latest('id')->first();
        // El código y la forma de datos de FileMaker no se capturan desde el formulario: se fijan directo.
        $c->forceFill(['specialty_code' => $code, 'specialty_data' => $data])->save();

        return $c;
    }

    public function test_fechado_por_naegele_igual_que_filemaker(): void
    {
        $d = ObstetricContextService::dating('2026-03-07', '2026-09-28');

        $this->assertSame('2026-12-12', $d['fpp']);
        $this->assertSame(29, $d['semanas']);
        $this->assertSame(2, $d['dias']);
        $this->assertSame('29 semanas y 2 días', $d['texto']);
        $this->assertSame(3, $d['trimestre']);
        $this->assertNull(ObstetricContextService::dating('2026-10-01', '2026-09-28'));
    }

    public function test_lee_la_fum_en_las_tres_formas_de_datos(): void
    {
        $this->assertSame('2026-08-01', ObstetricContextService::fumFrom(['embarazo' => ['fum' => '2026-08-01']]));
        $this->assertSame('2026-08-02', ObstetricContextService::fumFrom(['fum' => '2026-08-02', 'semanas_embarazo' => '5 Semanas, y 5 dias']));
        $this->assertSame('2026-08-03', ObstetricContextService::fumFrom('{"ago":{"fum":"2026-08-03"}}'));
        $this->assertNull(ObstetricContextService::fumFrom(['fum' => null]));
        $this->assertNull(ObstetricContextService::fumFrom(null));
    }

    public function test_embarazada_abre_como_obstetrica_con_fum_previa(): void
    {
        $fum = now()->subDays(60)->toDateString();
        $this->obstetricConsultation('OBSTET_IMPORTADA', ['fum' => $fum, 'semanas_embarazo' => '8 Semanas, y 4 dias'], now()->subDays(5)->format('Y-m-d H:i:s'));

        $this->actingAs($this->doctor)
            ->get(route('v2.consultations.create', ['patient_id' => $this->patient->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('initialSpecialtyCode', 'ob')
                ->where('lastObstetricFum', $fum));
    }

    public function test_sin_embarazo_en_curso_abre_como_ginecologica(): void
    {
        // Embarazo de hace más de 300 días: ya no está en curso.
        $fum = now()->subDays(420)->toDateString();
        $this->obstetricConsultation('ob', ['embarazo' => ['fum' => $fum]], now()->subDays(300)->format('Y-m-d H:i:s'));

        $this->actingAs($this->doctor)
            ->get(route('v2.consultations.create', ['patient_id' => $this->patient->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('initialSpecialtyCode', 'gyn')
                ->where('lastObstetricFum', $fum));
    }

    public function test_medico_sin_ambas_especialidades_conserva_su_especialidad_por_defecto(): void
    {
        $this->doctor->update(['active_specialties' => ['ob'], 'default_specialty_code' => 'ob']);

        $this->actingAs($this->doctor)
            ->get(route('v2.consultations.create', ['patient_id' => $this->patient->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('initialSpecialtyCode', 'ob'));
    }

    public function test_medico_con_gyn_y_ob_sin_personalizacion_no_usa_el_selector(): void
    {
        UserCustomization::where('user_id', $this->doctor->id)->delete();

        $this->actingAs($this->doctor->fresh())
            ->get(route('v2.consultations.create', ['patient_id' => $this->patient->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('initialSpecialtyCode', 'ob'));
    }

    public function test_consulta_obstetrica_se_guarda_con_su_tipo_y_campos(): void
    {
        $this->storeConsultation([
            'specialty_code' => 'ob',
            'specialty_data' => [
                'embarazo' => ['fum' => '2026-03-07', 'sdg' => 29, 'sdg_dias' => 2, 'fpp' => '2026-12-12', 'gestas' => 2],
                'evolucion' => ['peso_fetal_gr' => 1451, 'placenta' => 'Posterior', 'liquido_amniotico' => 'Normal'],
                'seguimiento' => ['proxima_cita' => '2026-10-15'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $c = Consultation::withoutGlobalScopes()->latest('id')->first();
        $this->assertSame('ob', $c->specialty_code);
        $this->assertSame(1451, $c->specialty_data['evolucion']['peso_fetal_gr']);
        $this->assertSame('2026-12-12', $c->specialty_data['embarazo']['fpp']);
    }

    public function test_el_residente_ve_tipo_de_consulta_y_embarazo_en_curso(): void
    {
        $fum = now()->subDays(100)->toDateString();
        $this->obstetricConsultation('ob', ['embarazo' => ['fum' => $fum]], now()->subDay()->format('Y-m-d H:i:s'));

        $tool = new PatientContextTool($this->patient->fresh(), $this->doctor);

        $profile = json_decode($tool->handle(new Request(['section' => 'perfil'])), true);
        $this->assertSame($fum, $profile['embarazo_en_curso']['fum']);
        $this->assertSame(14, $profile['embarazo_en_curso']['semanas']);
        $this->assertSame(CarbonImmutable::parse($fum)->addDays(280)->toDateString(), $profile['embarazo_en_curso']['fpp']);

        $consultas = json_decode($tool->handle(new Request(['section' => 'consultas'])), true);
        $this->assertSame('obstétrica', $consultas['consultas'][0]['tipo_consulta']);
        $this->assertStringContainsString($fum, $consultas['consultas'][0]['datos_especialidad']);
    }
}

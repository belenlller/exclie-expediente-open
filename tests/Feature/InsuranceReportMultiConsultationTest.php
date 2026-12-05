<?php

namespace Tests\Feature;

use App\Domain\Clinical\Services\InformesAseguradoraService;
use App\Models\Consultation;
use App\Models\ConsultationInsuranceReport;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Informe para aseguradora multi-consulta (2026-10-02): consulta principal + evolución,
 * Opus 5.5 vía Vertex (fingido) y códigos CIE-10/CIE-11 verificados contra el catálogo.
 */
class InsuranceReportMultiConsultationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        Role::findOrCreate('Médico', 'web');
        Permission::findOrCreate('ver consultas', 'web');
        Role::findByName('Médico', 'web')->givePermissionTo('ver consultas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org', 'status' => 'active']);
        $this->doctor = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $this->doctor->assignRole('Médico');
        $this->doctor->organizations()->attach($this->org->id);
        $this->patient = $this->makePatient();

        DB::table('medical_catalogs')->insert([
            ['code' => 'D259', 'description' => 'Leiomioma del útero, sin otra especificación', 'type' => 'CIE10', 'created_at' => now(), 'updated_at' => now()],
            ['code' => '2E86.0', 'description' => 'Leiomioma del útero', 'type' => 'CIE11', 'created_at' => now(), 'updated_at' => now()],
        ]);

        config(['ai.providers.vertex-anthropic.project' => 'test-project']);
        config(['aseguradoras.pendientes' => []]); // estas pruebas ejercitan el motor con Inbursa (formato plano)
        Cache::put('residente.vertex_anthropic_ok', true, 3600);
        Cache::put('residente.vertex_token', 'fake-token', 3600);
        Process::fake(['*' => Process::result('OK')]);
    }

    private function makePatient(): Patient
    {
        $p = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $p->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);

        return $p;
    }

    private function consultation(string $date, array $attrs = [], ?string $dx = 'Leiomioma uterino', ?Patient $patient = null): Consultation
    {
        $c = Consultation::factory()->create($attrs + [
            'organization_id' => $this->org->id, 'patient_id' => ($patient ?? $this->patient)->id,
            'created_by_user_id' => $this->doctor->id, 'consulted_at' => "$date 10:00:00",
            'reason' => "Consulta $date", 'plan' => 'Plan quirúrgico',
        ]);
        if ($dx) {
            $c->diagnoses()->create(['code_system' => 'icd10', 'code' => 'D259', 'description' => $dx, 'is_primary' => true]);
        }

        return $c;
    }

    private function fakeOpus(array $answer): void
    {
        Http::fake(['*aiplatform.googleapis.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => json_encode($answer, JSON_UNESCAPED_UNICODE)]],
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 500],
        ])]);
    }

    private function generate(Consultation $principal, array $payload)
    {
        return $this->actingAs($this->doctor)->postJson(
            route('clinical.consultations.informes.generate', $principal),
            $payload + ['aseguradora' => 'Inbursa'],
        );
    }

    public function test_principal_y_evolucion_llegan_a_opus_y_se_guarda_la_seleccion(): void
    {
        $first = $this->consultation('2026-03-10', ['subjective' => 'Sangrado uterino anormal desde enero']);
        $principal = $this->consultation('2026-09-20', ['physical_exam' => 'Útero aumentado']);
        $this->consultation('2026-10-01', [], null); // visita del trámite, sin Dx: no se elige
        $this->fakeOpus([
            'campos' => ['paciente_nombre_completo' => 'X', 'antecedentes' => 'Leiomioma D25.9', 'campo_inexistente' => 'no'],
            'diagnosticos' => [['descripcion' => 'Leiomioma', 'cie10' => 'D25.9', 'cie11' => '2E86.0', 'principal' => true, 'origen' => 'capturado']],
            'fecha_inicio_padecimiento' => '15/01/2026',
            'faltantes' => ['Número de póliza'],
            'advertencias' => [],
        ]);

        $res = $this->generate($principal, ['consultation_ids' => [$first->id], 'onset_date' => '2026-01-15', 'code_preference' => 'both'])
            ->assertOk()->assertJsonPath('success', true);

        Http::assertSent(function ($request) {
            $text = $request['messages'][0]['content'][1]['text'];

            return str_contains($request->url(), 'claude-opus-5-5:rawPredict')
                && $request['messages'][0]['content'][0]['type'] === 'document'
                && str_contains($text, 'Sangrado uterino anormal desde enero')
                && str_contains($text, '15/01/2026 (CONFIRMADA por el médico)')
                && str_contains($text, 'CIE-10 y CIE-11 juntos');
        });

        $this->assertSame(['Número de póliza'], $res->json('faltantes'));
        $this->assertSame('D25.9', $res->json('diagnosticos.0.cie10'));
        $this->assertSame('2E86.0', $res->json('diagnosticos.0.cie11'));

        $report = ConsultationInsuranceReport::sole();
        $this->assertSame($principal->id, $report->consultation_id);
        $this->assertSame([$first->id], $report->meta['evolution_consultation_ids']);
        $this->assertSame('claude-opus-5-5', $report->ai_model);
        $this->assertSame(2, $report->fields_total, 'Campos que no existen en el formato se descartan');
    }

    public function test_codigos_que_no_existen_en_el_catalogo_se_quitan_del_pdf(): void
    {
        $principal = $this->consultation('2026-09-20');
        $this->fakeOpus([
            'campos' => ['antecedentes' => 'Leiomioma Z99.9 / XX11'],
            'diagnosticos' => [['descripcion' => 'Leiomioma', 'cie10' => 'Z99.9', 'cie11' => 'XX11', 'origen' => 'sugerido']],
        ]);

        $res = $this->generate($principal, [])->assertOk();

        $this->assertSame('', $res->json('diagnosticos.0.cie10'));
        $this->assertSame('Z99.9', $res->json('diagnosticos.0.cie10_descartado'));
        $this->assertStringContainsString('Z99.9', implode(' ', $res->json('advertencias')));

        $this->assertStringNotContainsString('Z99.9', json_encode(app(InformesAseguradoraService::class)->verifyDiagnosisCodes([
            'campos' => ['antecedentes' => 'Leiomioma Z99.9'],
            'diagnosticos' => [['cie10' => 'Z99.9']],
            'advertencias' => [],
        ])['campos']));
    }

    public function test_sin_el_codigo_descartado_no_quedan_parentesis_vacios(): void
    {
        $out = app(InformesAseguradoraService::class)->verifyDiagnosisCodes([
            'campos' => ['dx' => 'Hipertensión esencial (CIE-10 Z99.9). Leiomioma (D25.9)', 'otro' => 'Comorbilidad (Z99.9)'],
            'diagnosticos' => [['cie10' => 'Z99.9']],
            'advertencias' => [],
        ])['campos'];

        $this->assertSame('Hipertensión esencial . Leiomioma (D25.9)', $out['dx']);
        $this->assertSame('Comorbilidad', $out['otro']);
    }

    public function test_la_fecha_del_informe_es_la_de_la_organizacion_no_utc(): void
    {
        // 02/11/2026 21:30 en Chihuahua = 03/11/2026 03:30 UTC.
        Carbon::setTestNow('2026-11-03 03:30:00 UTC');
        $this->actingAs($this->doctor);

        $ctx = app(InformesAseguradoraService::class)->buildConsultationContext($this->consultation('2026-11-02'));

        $this->assertSame('02/11/2026', $ctx['fecha_actual']);
        $this->assertStringEndsWith('02/11/2026', $ctx['lugar_fecha']);
        Carbon::setTestNow();
    }

    public function test_consulta_de_otro_paciente_no_se_puede_mezclar(): void
    {
        $principal = $this->consultation('2026-09-20');
        $foreign = $this->consultation('2026-08-01', [], 'Otro', $this->makePatient());
        Http::fake();

        $this->generate($principal, ['consultation_ids' => [$foreign->id]])->assertStatus(422);
        Http::assertNothingSent();
        $this->assertSame(0, ConsultationInsuranceReport::count());
    }

    public function test_principal_sin_diagnostico_se_bloquea_y_maximo_diez(): void
    {
        $empty = $this->consultation('2026-10-01', ['assessment' => null], null);
        Http::fake();

        $this->generate($empty, [])->assertStatus(422)->assertJsonPath('success', false);

        $ids = collect(range(1, 10))->map(fn ($i) => $this->consultation('2026-01-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT))->id)->all();
        $this->generate($this->consultation('2026-09-20'), ['consultation_ids' => $ids])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_completitud_que_ve_el_dialogo(): void
    {
        $c = $this->consultation('2026-09-20', ['physical_exam' => null, 'objective' => null, 'bp_systolic' => 120]);
        $c->load('diagnoses')->loadCount('prescriptions');

        $check = InformesAseguradoraService::completeness($c);

        $this->assertTrue($check['diagnostico']);
        $this->assertTrue($check['codigo']);
        $this->assertFalse($check['exploracion']);
        $this->assertTrue($check['signos']);
        $this->assertTrue($check['apta_principal']);

        // Consulta importada: Dx solo escrito en Análisis → cuenta, sin código.
        $text = $this->consultation('2026-09-21', ['assessment' => 'Embarazo de 30 semanas'], null);
        $text->load('diagnoses')->loadCount('prescriptions');
        $t = InformesAseguradoraService::completeness($text);
        $this->assertTrue($t['diagnostico']);
        $this->assertTrue($t['dx_texto']);
        $this->assertFalse($t['codigo']);
    }

    public function test_casillas_se_marcan_con_su_valor_real_no_con_yes(): void
    {
        $service = app(InformesAseguradoraService::class);
        $axa = $service->fieldSpecs(InformesAseguradoraService::AVAILABLE['AXA'])[1];
        $zurich = $service->fieldSpecs(InformesAseguradoraService::AVAILABLE['Zurich'])[1];

        $axaOut = $service->toPdfValues(['S1' => 'Yes', 'ANP' => 'Off', 'Código ICD' => 'D25.9'], $axa);
        $this->assertSame('/S', $axaOut['S1']);
        $this->assertArrayNotHasKey('ANP', $axaOut, 'Las no marcadas no se tocan');
        $this->assertSame('D25.9', $axaOut['Código ICD']);

        $this->assertSame('/1', $service->toPdfValues(['Group104' => '1'], $zurich)['Group104']);
        $this->assertSame([], $service->toPdfValues(['Group104' => 'opción inventada'], $zurich));

        $inbursa = $service->fieldSpecs(InformesAseguradoraService::AVAILABLE['Inbursa'])[1];
        $this->assertArrayHasKey('paciente_nombre_completo', $inbursa);
    }
}

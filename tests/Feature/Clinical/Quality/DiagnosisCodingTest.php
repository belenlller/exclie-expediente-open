<?php

namespace Tests\Feature\Clinical\Quality;

use App\Domain\Clinical\Services\DiagnosisCodingService;
use App\Models\MedicalCatalog;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Codificación CIE al escribir el Dx, Dx personal con equivalencia CIE y orden del buscador
 * (auditoría calidad 2026-10-02). Vertex siempre fingido: sin red.
 */
class DiagnosisCodingTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();

        DB::table('medical_catalogs')->insert([
            ['code' => 'N800', 'description' => 'Endometriosis del útero', 'type' => 'CIE10', 'organization_id' => null, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'GA10.0', 'description' => 'Adenomiosis', 'type' => 'CIE11', 'organization_id' => null, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'J069', 'description' => 'Infección aguda de las vías respiratorias superiores', 'type' => 'CIE10', 'organization_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
        Cache::forget('informes.catalog_loaded.CIE10');
        Cache::forget('informes.catalog_loaded.CIE11');
    }

    private function vertexOn(): void
    {
        config(['ai.providers.vertex-anthropic.project' => 'test-project']);
        Cache::put('residente.vertex_anthropic_ok', true, 3600);
        Cache::put('residente.vertex_token', 'fake-token', 3600);
    }

    private function claudeAnswer(array $codes): array
    {
        return ['content' => [['type' => 'text', 'text' => json_encode(['codigos' => $codes])]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 10]];
    }

    public function test_sugiere_solo_codigos_que_existen_en_el_catalogo_con_descripcion_oficial(): void
    {
        $this->vertexOn();
        Http::fake(['*aiplatform.googleapis.com/*' => Http::response($this->claudeAnswer([
            ['sistema' => 'CIE10', 'codigo' => 'N80.0'],
            ['sistema' => 'CIE-11', 'codigo' => 'GA10.0'],
            ['sistema' => 'CIE10', 'codigo' => 'Z99.99'], // inventado: se descarta
        ]))]);

        $s = app(DiagnosisCodingService::class)->suggestFromText('Endometriosis pélvica, se descarta embarazo');

        $this->assertSame(['N80.0', 'GA10.0'], array_column($s, 'display_code'));
        $this->assertSame('Endometriosis del útero', $s[0]['description']);
        $this->assertSame('icd10', $s[0]['code_system']);
        $this->assertSame('N800', $s[0]['code']);
        $this->assertSame(MedicalCatalog::where('code', 'N800')->value('id'), $s[0]['id']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'claude-haiku-4-5@20251001:rawPredict'));
    }

    public function test_si_haiku_no_existe_en_vertex_usa_opus(): void
    {
        $this->vertexOn();
        Http::fake([
            '*claude-haiku-4-5*' => Http::response(['error' => ['message' => 'not found']], 404),
            '*claude-opus-5-5*' => Http::response($this->claudeAnswer([['sistema' => 'CIE10', 'codigo' => 'J06.9']])),
        ]);

        $s = app(DiagnosisCodingService::class)->suggestFromText('IVRS de probable origen viral');

        $this->assertSame(['J06.9'], array_column($s, 'display_code'));
        $this->assertSame('claude-opus-5-5', Cache::get('dx_coding.vertex_model'));
    }

    public function test_sin_vertex_no_sugiere_nada_ni_llama_a_la_red(): void
    {
        config(['ai.providers.vertex-anthropic.project' => null]);
        Http::fake();

        $this->assertSame([], app(DiagnosisCodingService::class)->suggestFromText('Endometriosis'));
        Http::assertNothingSent();
    }

    public function test_endpoint_de_sugerencias(): void
    {
        $this->vertexOn();
        Http::fake(['*aiplatform.googleapis.com/*' => Http::response($this->claudeAnswer([['sistema' => 'CIE10', 'codigo' => 'N80.0']]))]);

        $this->actingAs($this->doctor)
            ->postJson(route('clinical.medical-catalogs.suggest-codes'), ['text' => 'Endometriosis'])
            ->assertOk()
            ->assertJsonPath('suggestions.0.display_code', 'N80.0')
            ->assertJsonPath('suggestions.0.type', 'CIE10');
    }

    public function test_falla_de_vertex_devuelve_vacio_sin_error(): void
    {
        $this->vertexOn();
        Cache::put('dx_coding.vertex_model', 'claude-haiku-4-5@20251001', 3600);
        Http::fake(['*' => Http::response('boom', 500)]);

        $this->actingAs($this->doctor)
            ->postJson(route('clinical.medical-catalogs.suggest-codes'), ['text' => 'Endometriosis'])
            ->assertOk()->assertJsonPath('suggestions', []);
    }

    public function test_verifica_codigos_como_el_informe_de_aseguradora(): void
    {
        $svc = app(DiagnosisCodingService::class);
        $this->assertSame('N80.0', $svc->verifyCode('CIE10', 'n80.0')['code']);
        $this->assertSame('valid', $svc->verifyCode('CIE10', 'N800')['status']);
        $this->assertSame('invalid', $svc->verifyCode('CIE10', 'X00.0')['status']);
        $this->assertSame('empty', $svc->verifyCode('CIE11', '')['status']);
        $this->assertSame('D25.9', DiagnosisCodingService::displayCode('icd10', 'd259'));
    }

    public function test_categoria_de_tres_caracteres_con_relleno_x(): void
    {
        // El catálogo mexicano guarda I10 (hipertensión esencial) como I10X; Opus escribe I10.
        DB::table('medical_catalogs')->insert(['code' => 'I10X', 'description' => 'HIPERTENSIÓN ESENCIAL (PRIMARIA)', 'type' => 'CIE10', 'organization_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        $svc = app(DiagnosisCodingService::class);

        $this->assertSame('valid', $svc->verifyCode('CIE10', 'I10')['status']);
        $this->assertSame('I10', $svc->verifyCode('CIE10', 'I10')['code']);
        $this->assertSame('valid', $svc->verifyCode('CIE10', 'I10.X')['status']);
        $this->assertSame('I10', DiagnosisCodingService::displayCode('icd10', 'I10X'));
        $this->assertSame('N80.0', DiagnosisCodingService::displayCode('icd10', 'N800'));
        $this->assertSame('invalid', $svc->verifyCode('CIE10', 'J06')['status'], 'J06 no existe: solo J069');
    }

    public function test_dx_personal_con_equivalencia_cie_valida_e_invalida(): void
    {
        $this->actingAs($this->doctor)->postJson(route('clinical.medical-catalogs.store'), [
            'description' => 'Endometriosis profunda', 'mapped_cie10_code' => 'n800', 'mapped_cie11_code' => 'GA10.0',
        ])->assertCreated()
            ->assertJsonPath('catalog.mapped_cie10_code', 'N80.0')
            ->assertJsonPath('catalog.mapped_cie11_code', 'GA10.0');

        $this->actingAs($this->doctor)->postJson(route('clinical.medical-catalogs.store'), [
            'description' => 'Otro', 'mapped_cie10_code' => 'Q99.99',
        ])->assertUnprocessable()->assertJsonValidationErrors('mapped_cie10_code');
    }

    public function test_editar_equivalencia_de_dx_personal_solo_de_mi_organizacion(): void
    {
        $mine = MedicalCatalog::create(['code' => 'PERS-1', 'description' => 'Mi dx', 'type' => 'PERSONAL', 'organization_id' => $this->org->id]);
        $other = MedicalCatalog::create(['code' => 'PERS-2', 'description' => 'Ajeno', 'type' => 'PERSONAL', 'organization_id' => Organization::create(['name' => 'B', 'slug' => 'b-'.uniqid(), 'status' => 'active'])->id]);

        $this->actingAs($this->doctor)->putJson(route('clinical.medical-catalogs.update', $mine), ['mapped_cie10_code' => 'J06.9'])
            ->assertOk()->assertJsonPath('catalog.mapped_cie10_code', 'J06.9')->assertJsonPath('catalog.description', 'Mi dx');

        // Sin claves de equivalencia: no se borra la existente
        $this->actingAs($this->doctor)->putJson(route('clinical.medical-catalogs.update', $mine), ['description' => 'Mi dx v2'])
            ->assertOk()->assertJsonPath('catalog.mapped_cie10_code', 'J06.9');

        $this->actingAs($this->doctor)->putJson(route('clinical.medical-catalogs.update', $other), ['mapped_cie10_code' => 'J06.9'])->assertNotFound();
    }

    public function test_buscador_pone_cie_primero_y_personales_al_final(): void
    {
        MedicalCatalog::create(['code' => 'PERS-3', 'description' => 'Endometriosis (mi forma)', 'type' => 'PERSONAL', 'organization_id' => $this->org->id, 'mapped_cie10_code' => 'N80.0']);

        $res = $this->actingAs($this->doctor)->getJson(route('clinical.medical-catalogs.search', ['q' => 'Endometriosis']))->assertOk();

        $types = collect($res->json('results'))->pluck('type')->all();
        $this->assertSame('PERSONAL', end($types));
        $this->assertSame('CIE10', $types[0]);
        $this->assertSame('N80.0', collect($res->json('results'))->firstWhere('type', 'PERSONAL')['mapped_cie10_code']);
    }
}

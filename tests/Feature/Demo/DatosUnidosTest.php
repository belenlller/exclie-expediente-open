<?php

declare(strict_types=1);

namespace Tests\Feature\Demo;

use App\Domain\Demo\Soluciones\DatosUnidos\Cohort;
use App\Domain\Demo\Soluciones\DatosUnidos\SolucionDatosUnidos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pestaña «¿Cuántos pacientes tengo de verdad?»: enseña la corrida grabada y recalcula en PHP lo mismo que Python. */
final class DatosUnidosTest extends TestCase
{
    use ConSitioDemoJapon, RefreshDatabase;

    private const RUTA = '/demo-soluciones/datos-unidos/es';

    private function corrida(): array
    {
        return json_decode((string) file_get_contents(resource_path(SolucionDatosUnidos::CORRIDA)), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_php_recalcula_lo_mismo_que_python_en_todos_los_criterios(): void
    {
        $corrida = $this->corrida();
        $casos = json_decode((string) file_get_contents(base_path('tests/fixtures/demo/datos-unidos-comprobaciones.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(108, $casos);
        foreach ($casos as $caso) {
            foreach (['people', 'by_number'] as $filas) {
                $embudo = Cohort::funnel($corrida[$filas], $caso['criteria']);
                unset($embudo['sample']);
                $this->assertEquals($caso[$filas], $embudo, json_encode($caso['criteria']).' '.$filas);
            }
        }
    }

    public function test_la_corrida_grabada_no_une_de_mas_ni_identifica_en_lo_que_se_recalcula(): void
    {
        $c = $this->corrida();
        $this->assertSame([0, 0, 0], [$c['score']['unions']['wrong'], $c['score']['studies']['wrong'], $c['score']['cohort']['confirmed_wrong']]);
        $filas = json_encode([$c['people'], $c['by_number'], $c['default']], JSON_UNESCAPED_UNICODE);
        $this->assertDoesNotMatchRegularExpression('/[ぁ-ヿ一-龥]|\d{4}-\d{2}-\d{2}|090|B-2\d|0010\d/u', $filas);
    }

    public function test_las_dos_vistas_en_tres_idiomas(): void
    {
        $this->encenderSitioDemo();
        $c = $this->corrida();
        foreach (['ja', 'en', 'es'] as $idioma) {
            $this->get("/demo-soluciones/datos-unidos/{$idioma}")->assertOk()->assertSee('data-prueba="typed">'.$c['score']['number_alone']['typed']['someone_else'].'<', false)
                ->assertSee('data-prueba="worklist">0<', false)->assertSee($c['story']['typed']['holder']['name']);
            $html = $this->get("/demo-soluciones/datos-unidos/{$idioma}?view=embudo")->assertOk()->assertSee('data-prueba="confirmados">'.$c['default']['people']['confirmed'].'<', false)->getContent();
            $this->assertDoesNotMatchRegularExpression('#<script|https?://|demo_soluci|Warning|Notice#', $html);
            $this->assertStringNotContainsString($c['story']['typed']['holder']['name'], $html);
        }
    }

    public function test_cambiar_los_criterios_recalcula(): void
    {
        $this->encenderSitioDemo();
        foreach ([['tumour' => 'any', 'before' => 90, 'after' => 365, 'outcome' => 'any'], ['tumour' => 'liver', 'before' => 30, 'after' => 90, 'outcome' => 'known']] as $criterios) {
            $esperado = Cohort::funnel($this->corrida()['people'], $criterios);
            $this->get(self::RUTA.'?view=embudo&'.http_build_query($criterios))->assertOk()->assertSee('data-prueba="confirmados">'.$esperado['confirmed'].'<', false)
                ->assertSee('data-prueba="ct_after">'.$esperado['steps'][3]['left'].'<', false);
        }
    }

    public function test_no_se_ensenan_casos_de_un_grupo_de_menos_de_diez(): void
    {
        $this->encenderSitioDemo();
        $this->assertSame(10, Cohort::SAMPLE_FROM);
        $gente = $this->corrida()['people'];
        $vistos = [];
        foreach (Cohort::OPTIONS['tumour'] as $tumor) {
            foreach (Cohort::OPTIONS['before'] as $antes) {
                foreach (Cohort::OPTIONS['after'] as $despues) {
                    foreach (Cohort::OPTIONS['outcome'] as $desenlace) {
                        $f = Cohort::funnel($gente, ['tumour' => $tumor, 'before' => $antes, 'after' => $despues, 'outcome' => $desenlace]);
                        $this->assertCount($f['confirmed'] >= 10 ? 5 : 0, $f['sample']);
                        $vistos[$f['confirmed']] = true;
                    }
                }
            }
        }
        $this->assertTrue(isset($vistos[10]) && array_filter(array_keys($vistos), fn (int $n): bool => $n >= 2 && $n < 10) !== [], 'la corrida cubre el borde');

        $aviso = ['ja' => '確認済みの患者が10人未満', 'es' => 'Hay menos de 10 pacientes confirmados', 'en' => 'Fewer than 10 confirmed patients'];
        foreach ($aviso as $idioma => $texto) {
            $ruta = "/demo-soluciones/datos-unidos/{$idioma}?view=embudo";
            $this->get($ruta)->assertOk()->assertSee('class="caso-fila"', false)->assertDontSee($texto);
            $this->get($ruta.'&tumour=liver&before=30&after=90&outcome=known')->assertOk()->assertDontSee('class="caso-fila"', false)->assertSee($texto);
        }
    }

    public function test_lo_que_no_es_una_opcion_no_se_usa_ni_se_repite(): void
    {
        $this->encenderSitioDemo();
        foreach (['tumour=piel', 'before=61', 'after[]=90', 'outcome=%3Cscript%3E', 'view=otra', 'view[]=embudo', 'before=30.0'] as $q) {
            $this->get(self::RUTA.'?'.$q)->assertStatus(422)->assertSee('Algún valor estaba fuera de rango')->assertDontSee('<script', false)->assertDontSee('piel');
        }
    }
}

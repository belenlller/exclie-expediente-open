<?php

declare(strict_types=1);

namespace Tests\Feature\Demo;

use App\Domain\Demo\Soluciones\IaSinEsperas\ReglaDeEncaje;
use App\Domain\Demo\Soluciones\IaSinEsperas\SolucionIaSinEsperas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Pestaña «IA sin esperas» del sitio demo de Japón: enseña una corrida grabada y recalcula la regla de encaje, sin llamar a ninguna IA. */
final class SolucionIaSinEsperasTest extends TestCase
{
    use ConSitioDemoJapon, RefreshDatabase;

    private const RUTA = '/demo-soluciones/ia-sin-esperas/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->encenderSitioDemo();
        Http::preventStrayRequests();
    }

    public function test_la_regla_en_php_da_lo_mismo_que_la_de_python_en_todos_los_pares(): void
    {
        $g = SolucionIaSinEsperas::grabacion()['fit'];
        $regla = new ReglaDeEncaje;
        $comparados = 0;
        foreach ($g['people'] as $p => $persona) {
            foreach ($g['jobs'] as $v => $vacante) {
                $r = $regla->comparar($vacante['requirements'], $persona['evidence']);
                $this->assertSame($g['python_verdicts'][$p][$v], ['group' => $r['group'], 'rows' => array_map(fn ($f) => [$f['verdict'], $f['why'], $f['skill']], $r['rows'])], "{$p}/{$v}");
                $comparados += count($r['rows']);
            }
        }
        $this->assertSame($g['totals']['verdicts'], $comparados);
        $this->assertSame(array_keys($g['people']), SolucionIaSinEsperas::PERSONAS);
        $this->assertSame(array_keys($g['jobs']), SolucionIaSinEsperas::VACANTES);
    }

    public function test_todos_los_casos_abren_en_los_tres_idiomas_sin_scripts_ni_textos_sin_traducir(): void
    {
        foreach (['espera' => SolucionIaSinEsperas::CASOS_ESPERA, 'encaje' => SolucionIaSinEsperas::CASOS_ENCAJE] as $vista => $casos) {
            foreach ($casos as $caso) {
                foreach (['ja', 'en', 'es'] as $idioma) {
                    $html = $this->get(self::RUTA."{$idioma}?vista={$vista}&caso={$caso}")->assertOk()->getContent();
                    $this->assertDoesNotMatchRegularExpression('#<script|https?://|demo_soluci|\son[a-z]+="#', $html, "{$vista}/{$caso}/{$idioma}");
                }
            }
        }
    }

    public function test_la_espera_ensena_las_medidas_grabadas(): void
    {
        $g = SolucionIaSinEsperas::grabacion()['waiting'];
        foreach (['ja', 'en', 'es'] as $idioma) {
            $brazos = $g['race'][$idioma]['arms'];
            $this->assertLessThan($brazos['cold_whole']['first']['median'], $brazos['prepared_parts']['first']['median']);
            $this->get(self::RUTA.$idioma)->assertSee('--dura: '.$brazos['prepared_parts']['first']['median'].'s', false)->assertSee(number_format($brazos['cold_whole']['first']['median'], 2));
        }
        $this->get(self::RUTA.'es?caso=falta')->assertSee('data-prueba="not_found"', false);
        $this->get(self::RUTA.'es?caso=cambio')->assertSee('data-prueba="outdated"', false)->assertSee('data-prueba="cited"', false);
        $this->get(self::RUTA.'es?caso=dos')->assertSee('MH-1041')->assertSee('MH-2077');
    }

    public function test_el_encaje_recalcula_con_lo_que_elige_el_visitante(): void
    {
        $ruta = self::RUTA.'es?vista=encaje&caso=persona&persona=P1&vacante=V1';
        $this->get($ruta)->assertSee('data-prueba="php-met-shown"', false)->assertSee('P1-V1-all_required')->assertSee('PHP（Laravel）でサーバー側を担当');
        $this->get($ruta.'&anios=9')->assertSee('data-prueba="php-not_met-less_than_asked"', false)->assertSee('P1-V1-missing');
        $this->get($ruta.'&anios=0')->assertSee('data-prueba="php-met-shown"', false);
        $this->get(self::RUTA.'es?vista=encaje&caso=vacante&vacante=V7')->assertSee('P3-V7-all_required')->assertSee('P5-V7-ask_first');
        $this->get(self::RUTA.'es?vista=encaje&caso=contradiccion')->assertSee('data-prueba="react-to_confirm-contradiction"', false)->assertSee('five years of React experience')->assertSee('about one year');
    }

    public function test_los_datos_que_no_cuentan_no_llegaron_ni_a_la_grabacion(): void
    {
        $json = (string) file_get_contents(resource_path('demo-japon/ia-sin-esperas.json'));
        foreach (['1988', '38歳', '1984', '42 años', 'mexicana', 'casado', 'Canadian', 'non-binary', '45歳', '未婚', 'Brazilian', 'female', 'peruana', 'soltero', 'photo_p', 'foto_p', 'sk-ant'] as $valor) {
            $this->assertStringNotContainsString($valor, $json);
        }
        foreach (SolucionIaSinEsperas::grabacion()['fit']['people'] as $p => $persona) {
            $this->assertSame(['age', 'marital_status', 'name', 'nationality', 'photo', 'sex'], $persona['removed'], $p);
        }
    }

    public function test_lo_que_no_es_valido_no_se_usa_ni_se_repite(): void
    {
        foreach (['vista=otra', 'caso=nada', 'persona=P7', 'vacante=V9', 'persona[]=P1', 'anios=16', 'anios=-1', 'anios=2.5', 'anios=1e1', 'anios[]=3', 'vista=encaje&persona=%22%3E%3Cscript%3E'] as $q) {
            $this->get(self::RUTA.'es?'.$q)->assertStatus(422)->assertDontSee('<script', false);
        }
        // Un caso de la otra vista es válido pero no aplica: sale el primero de esta.
        $this->get(self::RUTA.'es?vista=encaje&caso=carrera')->assertOk()->assertSee('P1-V1-');
    }
}

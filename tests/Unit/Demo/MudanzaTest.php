<?php

declare(strict_types=1);

namespace Tests\Unit\Demo;

use App\Domain\Demo\Soluciones\Mudanza\CargaReanudable;
use App\Domain\Demo\Soluciones\Mudanza\ComprobacionDeEstudios;
use App\Domain\Demo\Soluciones\Mudanza\CorridaGrabada;
use App\Domain\Demo\Soluciones\Mudanza\HojaDeCapacidad;
use Tests\TestCase;

/** Lo que la pestaña «mudanza» recalcula en PHP tiene que dar lo mismo que la pieza en Python, que escribió la corrida grabada. */
final class MudanzaTest extends TestCase
{
    public function test_cortada_en_cualquier_renglon_termina_con_la_huella_que_grabo_python(): void
    {
        $corrida = new CorridaGrabada;
        $renglones = $corrida->renglones();
        $total = count($renglones);
        $this->assertCount($total, array_unique(array_column($renglones, 2)), 'dos renglones con la misma huella esconderían un doble');
        $carga = new CargaReanudable($renglones);
        for ($corte = 0; $corte <= $total; $corte++) {
            $r = $carga->correr($corte);
            $this->assertSame([$corrida->todo()['load']['fingerprint'], $total, 0], [$r['huella'], $r['final'], $r['dobles']], "corte {$corte}");
            $this->assertSame([$corte, $total], [$r['guardados'] + $r['deshechos'], $r['guardados'] + $r['al_seguir']]);
        }
        $this->assertSame([$total, 0], [$r['guardados'], $r['al_seguir']]);
    }

    public function test_un_grupo_a_medias_se_deshace_entero(): void
    {
        $r = (new CargaReanudable([['t', 'loaded', 'a', 1], ['t', 'loaded', 'b', 1], ['t', 'loaded', 'c', 2], ['t', 'loaded', 'd', 2]]))->correr(3);
        $this->assertSame(['antes', 'antes', 'deshecho', 'despues'], $r['estados']);
    }

    public function test_sin_la_libreta_se_duplica_lo_que_ya_estaba(): void
    {
        $corrida = new CorridaGrabada;
        $r = (new CargaReanudable($corrida->renglones()))->correr(200, false);
        $this->assertGreaterThan(0, $r['guardados']);
        $this->assertSame($r['guardados'], $r['dobles']);
        $this->assertNotSame($corrida->todo()['load']['fingerprint'], $r['huella']);
    }

    public function test_el_corte_grabado_cae_entre_dos_transacciones(): void
    {
        $corrida = new CorridaGrabada;
        $guardados = $corrida->todo()['load']['cut']['saved'];
        $this->assertSame([$guardados, 0], [($r = (new CargaReanudable($corrida->renglones()))->correr($guardados))['guardados'], $r['deshechos']]);
    }

    public function test_cada_dano_lo_descubre_quien_debe(): void
    {
        $c = new ComprobacionDeEstudios((new CorridaGrabada)->todo()['studies']);
        $bien = fn (?string $dano): array => array_column(($r = $c->comprobar($dano))['pruebas'], 'bien') + ['malos' => count($r['malos']), 'cuadra' => $r['cuadra']];
        $this->assertSame([true, true, true, 'malos' => 0, 'cuadra' => true], $bien(null));
        $this->assertSame([false, false, false, 'malos' => 1, 'cuadra' => false], $bien('falta'));
        $this->assertSame([true, true, false, 'malos' => 2, 'cuadra' => false], $bien('cruzados'));
        $this->assertSame([true, true, false, 'malos' => 1, 'cuadra' => false], $bien('fecha'));
    }

    public function test_la_hoja_de_capacidad_da_lo_mismo_que_la_de_python(): void
    {
        ['speed' => $velocidad, 'assumptions' => $supuestos, 'sizes' => $t, 'sheet' => $python] = (new CorridaGrabada)->todo()['capacity'];
        $this->assertEqualsWithDelta(array_values($python), array_values((new HojaDeCapacidad($velocidad, $supuestos))->calcular($t['image_count'], $t['image_mb'], $t['database_mb'])), 0.0011);

        // El mismo caso que tests/test_convert.py de la pieza.
        $hoja = new HojaDeCapacidad(['seconds_per_image' => 1, 'seconds_per_mb' => 1], ['years' => 1, 'years_of_history' => 10, 'yearly_growth' => 0, 'copies' => 2, 'free_share' => .5, 'hours_per_night' => 5]);
        $this->assertEquals(['hoy_gb' => 40, 'despues_gb' => 44, 'comprar_gb' => 176, 'horas' => 11, 'noches' => 3], $hoja->calcular(3600, 10, 4000));
    }

    public function test_la_corrida_grabada_salio_bien_y_no_trae_rutas_ni_claves(): void
    {
        $g = (new CorridaGrabada)->todo();
        $this->assertTrue($g['check']['ok'] && $g['rehearsal']['ok'] && $g['rehearsal']['origin_untouched'] && $g['switch']['origin_untouched']);
        $this->assertSame('old', $g['switch']['back']);
        $this->assertGreaterThanOrEqual(50, $g['random_cuts']['times']);
        $this->assertSame($g['random_cuts']['times'], $g['random_cuts']['same']);
        $this->assertSame([false], array_values(array_unique(array_column($g['tampered'], 'ok'))));
        $this->assertDoesNotMatchRegularExpression('#/Users|/Volumes|password|127\.0\.0\.1#', (string) file_get_contents(resource_path('demo-soluciones/mudanza.json')));
    }
}

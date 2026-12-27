<?php

declare(strict_types=1);

namespace Tests\Feature\Demo;

use App\Domain\Demo\Soluciones\Avisos\SolucionAvisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pestaña «avisos»: enseña la corrida grabada sin cambiarla y valida lo que elige el visitante. Lo común lo cubre SolucionesDeMuestraTest. */
final class SolucionAvisosTest extends TestCase
{
    use ConSitioDemoJapon, RefreshDatabase;

    private const RUTA = '/demo-soluciones/avisos/es';

    public function test_ninguna_lectura_critica_de_la_corrida_quedo_sin_aviso(): void
    {
        $d = app(SolucionAvisos::class)->datos([], 'es');
        $this->assertSame(0, $d['criticas_sin_aviso']);
        $this->assertGreaterThan(0, $d['criticas']);
        $this->assertGreaterThan($d['enviados'] * 3, $d['sonarian']);
        foreach ($d['cambios'] as $c) {
            $this->assertTrue($c['fate'] !== 'alert' || isset($d['avisos'][$c['alert']]));
        }
    }

    public function test_el_control_cambia_entre_con_filtro_y_sin_filtro(): void
    {
        $this->encenderSitioDemo();
        $d = app(SolucionAvisos::class)->datos([], 'es');
        $con = $this->get(self::RUTA)->assertOk()->getContent();
        $sin = $this->get(self::RUTA.'?sin_filtro=1')->assertOk()->getContent();
        $this->assertSame([$d['enviados'], 0], [substr_count($con, 'class="marca '), substr_count($con, 'class="campana"')]);
        $this->assertSame([0, $d['sonarian']], [substr_count($sin, 'class="marca '), substr_count($sin, 'class="campana"')]);
    }

    public function test_cada_aviso_se_abre_en_los_tres_idiomas_y_cuenta_su_historia(): void
    {
        $this->encenderSitioDemo();
        foreach (app(SolucionAvisos::class)->datos([], 'es')['avisos'] as $id => $a) {
            foreach (['ja', 'en', 'es'] as $idioma) {
                $this->get("/demo-soluciones/avisos/{$idioma}?aviso={$id}")->assertOk()->assertSee($a['text'][$idioma])->assertSee('data-prueba="paso-acude"', false);
            }
        }
        $this->get(self::RUTA)->assertSee('Nadie contestó. Sube a jefa de turno.');
        $this->get(self::RUTA.'?aviso=A08')->assertSee('La mensajería no responde.')->assertSee('Al teléfono no llegó')->assertSee('A los 45 s.');
        $this->get(self::RUTA.'?aviso=A07')->assertSee('la IA no contestó a tiempo');
    }

    public function test_lo_que_no_es_valido_no_se_usa_ni_se_repite(): void
    {
        $this->encenderSitioDemo();
        foreach (['aviso=A99', 'aviso[]=A01', 'aviso=%3Cscript%3E', 'sin_filtro=2', 'sin_filtro[]=1'] as $q) {
            $this->get(self::RUTA.'?'.$q)->assertStatus(422)->assertDontSee('<script', false)->assertDontSee('A99')->assertSee('Nadie contestó.');
        }
    }
}

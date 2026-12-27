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
        $this->get(self::RUTA.'?aviso=A11')->assertSee('La mensajería no responde.')->assertSee('Al teléfono no llegó')->assertSee('A los 45 s.');
        $this->get(self::RUTA.'?aviso=A09')->assertSee('la IA no contestó a tiempo');
    }

    public function test_la_pagina_explica_cuando_avisa_con_los_valores_de_las_reglas_grabadas(): void
    {
        $this->encenderSitioDemo();
        $r = app(SolucionAvisos::class)->datos([], 'es')['reglas'];
        $this->assertSame([120, 3, 600, 300], [$r['sustained_seconds'], $r['repeats']['times'], $r['repeats']['within_seconds'], $r['sensor_off_seconds']]);
        foreach (['es' => 'tras 2 minutos fuera de rango o 3 salidas en 10 minutos. Un sensor suelto avisa a los 5 minutos.', 'en' => 'after 2 minutes out of range, or 3 times in 10 minutes. A loose sensor alerts after 5 minutes.',
            'ja' => '範囲外が2分間続くか、10分間に3回繰り返した場合に通知します。センサー外れは5分後に通知します。'] as $idioma => $texto) {
            $this->get("/demo-soluciones/avisos/{$idioma}")->assertOk()->assertSee($texto);
        }
    }

    public function test_dos_avisos_seguidos_de_una_cama_no_quedan_encimados(): void
    {
        $this->encenderSitioDemo();
        $seguidos = app(SolucionAvisos::class)->datos([], 'es')['seguidos'];
        $this->assertSame(['A02', 'A08', 'A10'], array_keys(array_filter($seguidos)));
        $html = (string) $this->get(self::RUTA)->assertOk()->getContent();
        $this->assertSame([8, 3], [substr_count($html, 'margin-left: -15px'), substr_count($html, 'margin-left: 13px')]);
    }

    /** Contestar por un signo no calla a los demás de la cama: cada cambio sostenido de la noche tiene su propio aviso. */
    public function test_ningun_cambio_de_otro_signo_quedo_tapado_por_un_aviso_ya_atendido(): void
    {
        $d = app(SolucionAvisos::class)->datos([], 'es');
        $tapados = array_filter($d['cambios'], fn (array $c): bool => $c['fate'] === 'covered' && $d['avisos'][$c['alert']]['p'] !== $c['p'] && $d['avisos'][$c['alert']]['ack'] !== null);
        $this->assertSame([], $tapados);
        $this->assertSame([['04', 'rr'], ['02', 'rr'], ['08', 'rr']], array_values(array_map(fn (array $a): array => [$a['bed'], $a['p']], array_filter($d['avisos'], fn (array $a): bool => $a['p'] === 'rr' && $a['level'] === 'warning'))));
    }

    public function test_lo_que_no_es_valido_no_se_usa_ni_se_repite(): void
    {
        $this->encenderSitioDemo();
        foreach (['aviso=A99', 'aviso[]=A01', 'aviso=%3Cscript%3E', 'sin_filtro=2', 'sin_filtro[]=1'] as $q) {
            $this->get(self::RUTA.'?'.$q)->assertStatus(422)->assertDontSee('<script', false)->assertDontSee('A99')->assertSee('Nadie contestó.');
        }
    }
}

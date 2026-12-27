<?php

declare(strict_types=1);

namespace Tests\Feature\Demo;

use App\Domain\Demo\Soluciones\LlenarBien\Rewards;
use App\Domain\Demo\Soluciones\LlenarBien\SolucionLlenarBien;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pestaña «llenar bien»: dos pantallas que corren en el navegador del visitante y una propuesta de incentivos que se recalcula aquí. */
final class SolucionLlenarBienTest extends TestCase
{
    use ConSitioDemoJapon, RefreshDatabase;

    private const RUTA = '/demo-soluciones/llenar-bien/es';

    public function test_las_dos_vistas_en_tres_idiomas_con_las_cifras_de_la_medicion(): void
    {
        $this->encenderSitioDemo();
        $t = SolucionLlenarBien::medicion()['totals'];
        foreach (['es' => "{$t['usual']} de {$t['planted']}", 'en' => "{$t['usual']} of {$t['planted']}", 'ja' => "{$t['planted']}件中{$t['usual']}件"] as $idioma => $cifra) {
            $this->get("/demo-soluciones/llenar-bien/{$idioma}")->assertOk()->assertSee('data-prueba="pasan-usual">'.$cifra.'<', false)->assertSee('<div data-stage', false)->assertDontSee('id="regla"', false);
            $html = $this->get("/demo-soluciones/llenar-bien/{$idioma}?vista=ganan")->assertOk()->assertSee('id="regla"', false)->assertDontSee('<div data-stage', false)->getContent();
            $this->assertDoesNotMatchRegularExpression('#https?://|demo_soluci|Warning|Notice#', $html);
            $this->assertSame(1, substr_count($html, '<script'));
        }
        // Dice lo que no se sabe.
        $this->get(self::RUTA)->assertSee('No participaron personas')->assertSee('Todavía no se ha probado con personas');
        $this->get(self::RUTA.'?vista=ganan')->assertSee('Propuesta sin probar');
    }

    public function test_el_script_existe_no_guarda_y_solo_pide_su_propia_pagina(): void
    {
        $this->encenderSitioDemo();
        preg_match('#src="/(demo-japon/llenar-bien/ui\.js)\?v=([0-9a-f]{10})"#', $this->get(self::RUTA)->getContent(), $m);
        $this->assertFileExists(public_path($m[1]));
        $js = file_get_contents(public_path($m[1])).file_get_contents(public_path('demo-japon/llenar-bien/core.js'));
        $this->assertSame(substr(hash('sha256', $js), 0, 10), $m[2]);
        $this->assertDoesNotMatchRegularExpression('/localStorage|sessionStorage|indexedDB|document\.cookie|sendBeacon|XMLHttpRequest|WebSocket|innerHTML|insertAdjacentHTML|\beval\b|https?:/', $js);
        $this->assertSame(1, substr_count($js, 'fetch('));
        // Una carpeta con el nombre de la ruta taparía la página en nginx.
        $this->assertDirectoryDoesNotExist(public_path('demo-soluciones'));
    }

    public function test_la_propuesta_se_recalcula_y_quitar_una_regla_ensena_para_que_sirve(): void
    {
        $this->encenderSitioDemo();
        $url = self::RUTA.'?vista=ganan';
        $this->get($url)->assertSee('140 registros')->assertSee('46 puntos de 60 registros')->assertSee('No participa: no aparece');
        $this->get($url.'&llenados=400')->assertSee('400 registros')->assertSee('46 puntos de 60 registros');
        $this->get($url.'&bien=20')->assertSee('58 puntos de 60 registros')->assertSee('la regla no le quita nada');
        foreach (['checked' => '140 puntos', 'voluntary' => '64 puntos de 80 registros', 'no_penalty' => '-4 puntos', 'team' => '1.º 19 puntos', 'own_errors' => '16 puntos'] as $regla => $seVe) {
            $this->get("{$url}&quitar={$regla}")->assertOk()->assertSee($seVe)->assertSee('Sin la regla');
        }
        $this->assertSame(5, count(Rewards::RULES));
    }

    public function test_lo_que_no_es_valido_no_se_usa_ni_se_repite(): void
    {
        $this->encenderSitioDemo();
        foreach (['vista=otra', 'vista[]=ganan', 'vista=ganan&quitar=todo', 'vista=ganan&quitar[]=team', 'vista=ganan&llenados=19', 'vista=ganan&llenados=401', 'vista=ganan&llenados=1e2', 'vista=ganan&bien=21', 'vista=ganan&bien=-1', 'vista=ganan&bien[]=3', 'vista=ganan&bien=%3Cscript%3Ealert(1)'] as $q) {
            $html = $this->get(self::RUTA.'?'.$q)->assertStatus(422)->assertSee('Algún valor estaba fuera de rango')->assertDontSee('alert(1)', false)->getContent();
            $this->assertSame(1, substr_count($html, '<script'), $q);
        }
    }
}

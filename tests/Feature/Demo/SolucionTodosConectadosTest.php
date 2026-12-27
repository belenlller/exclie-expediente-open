<?php

declare(strict_types=1);

namespace Tests\Feature\Demo;

use App\Domain\Demo\Services\SitioDemoJapon;
use App\Domain\Demo\Soluciones\TodosConectados\SolucionTodosConectados;
use App\Domain\Demo\Soluciones\TodosConectados\State;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** «Todos conectados»: cada estado que puede elegir el visitante está grabado, y la página dice lo que se midió. */
final class SolucionTodosConectadosTest extends TestCase
{
    use ConSitioDemoJapon, RefreshDatabase;

    private const RUTA = '/demo-soluciones/todos-conectados/';

    private const PROHIBIDO = '/準拠|対応|認証|適合|改ざん|株式会社|弊社|あなた|cumple|certifica|inalterable|compl(y|ies|iant)|certified|tamper|gratis|\bfree\b|無料|primeros|\bfirst to\b|世界初|日本初|—/iu';

    protected function setUp(): void
    {
        parent::setUp();
        $this->encenderSitioDemo();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /** @return list<array<string, string>> */
    private function estados(): array
    {
        $estados = [];
        foreach ([[], ['nueva' => '1']] as $base) {
            $estados[] = $base;
            foreach (State::OPTIONS['apagada'] as $x) {
                array_push($estados, $base + ['apagada' => $x], $base + ['apagada' => $x, 'vuelve' => '1']);
            }
        }

        return [...$estados, ['archivo' => 'mal']];
    }

    private function texto(string $html): string
    {
        return html_entity_decode(strip_tags((string) preg_replace('#<style.*?</style>#s', '', $html)));
    }

    public function test_cada_estado_sale_en_tres_idiomas_con_las_cifras_de_la_grabacion(): void
    {
        $corrida = SolucionTodosConectados::corrida();
        foreach ($this->estados() as $estado) {
            $s = State::of($corrida, $estado);
            foreach (SitioDemoJapon::IDIOMAS as $idioma) {
                $ruta = self::RUTA.$idioma.($estado ? '?'.http_build_query($estado) : '');
                $html = (string) $this->get($ruta)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('#<script|https?://|demo_solucion|(?<![\w-]):[a-z_]{4,}\b(?=[^;{}]*</p>)#', $html, $ruta);
                $this->assertDoesNotMatchRegularExpression(self::PROHIBIDO, $this->texto((string) preg_replace('#<div id="franja-demo".*?</div>#s', '', $html)), $ruta);
                $this->assertStringContainsString('data-prueba="'.$s['moment'].'"', $html, $ruta);
                $cifras = $s['moment'] === 'apagada'
                    ? ['siguieron' => $s['photo']['others_delivered'], 'en_espera' => $s['waiting'], 'en_casa' => $s['photo']['companies'][$s['off']]['own_waiting']]
                    : ['entregados' => $s['photo']['score']['expected'], 'perdidos' => 0, 'repetidos' => 0];
                foreach ($cifras as $clave => $n) {
                    $this->assertStringContainsString("<dd data-prueba=\"{$clave}\">{$n}</dd>", $html, $ruta);
                }
            }
        }
    }

    public function test_la_grabacion_es_de_una_corrida_completa_y_sin_perdidas(): void
    {
        $c = SolucionTodosConectados::corrida();
        $this->assertSame([60, 240, 0, 0], [$c['cuts']['rounds'], $c['cuts']['kills'], $c['cuts']['lost'], $c['cuts']['repeated']]);
        $this->assertSame([0, 0], [$c['frozen']['lost'], $c['frozen']['repeated']]);
        $this->assertStringContainsString('other_contract', $c['other_contract']['reason']);
        $this->assertNotContains(false, array_column($c['new_company']['check'], 'ok'));
        $this->assertContains(false, array_column($c['new_company']['wrong'], 'ok'));
        $this->get('/demo-soluciones/es')->assertSee(number_format($c['cuts']['expected']).' entregas esperadas hubo 0 perdidas y 0 repetidas');
    }

    public function test_un_valor_fuera_de_la_lista_no_se_usa_ni_se_repite_en_la_pagina(): void
    {
        foreach (['apagada=z', 'apagada=%3Cscript%3E', 'apagada[]=a', 'nueva=2', 'vuelve=si', 'archivo=..%2F..%2Fpasswd'] as $mal) {
            $this->get(self::RUTA.'es?'.$mal)->assertStatus(422)->assertSee('data-prueba="todas"', false)->assertDontSee('passwd')->assertDontSee('<script', false);
        }
        // Volver sin haber apagado nada no es un estado: sale el inicio.
        $this->get(self::RUTA.'es?vuelve=1')->assertOk()->assertSee('data-prueba="todas"', false);
    }

    public function test_dice_lo_que_falta_y_no_promete_de_mas(): void
    {
        $this->get(self::RUTA.'es')->assertSee('no tiene costo de licencia')->assertSee('horas de la gente')->assertSee('consentimiento')->assertSee('contratos')->assertSee('revisión de seguridad')
            ->assertSee('No hemos comprobado que funcionen juntos')->assertSee('No es un estándar nacional');
        $this->get(self::RUTA.'ja')->assertSee('ライセンス費用はかかりません')->assertSee('一緒に使えるかどうかは確認していません')->assertSee('国の標準規格ではなく');
        $this->get(self::RUTA.'en')->assertSee('no licence cost')->assertSee('We have not checked that they work together')->assertSee('not a national standard');
    }
}

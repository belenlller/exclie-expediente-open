<?php

declare(strict_types=1);

namespace Tests\Feature\Demo;

use App\Domain\Demo\Services\SitioDemoJapon;
use App\Domain\Demo\Soluciones\CatalogoDeSoluciones;
use App\Domain\Demo\Soluciones\Cobros\SolucionCobros;
use App\Domain\Demo\Soluciones\Cobros\TablaDeDecision;
use App\Domain\Demo\Soluciones\TarjetasDelIndice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Soluciones de ejemplo de la edición de Japón: solo existen con la marca encendida, no guardan nada y validan lo que elige el visitante. */
final class SolucionesDeMuestraTest extends TestCase
{
    use ConSitioDemoJapon, RefreshDatabase;

    private const CONCILIACION = '/demo-soluciones/conciliacion/es';

    /** @return list<string> */
    private function rutas(): array
    {
        $rutas = [];
        foreach (SitioDemoJapon::IDIOMAS as $idioma) {
            $rutas[] = "/demo-soluciones/{$idioma}";
            foreach (app(CatalogoDeSoluciones::class)->claves() as $clave) {
                $rutas[] = "/demo-soluciones/{$clave}/{$idioma}";
            }
        }

        return ['/demo-soluciones', '/demo-soluciones/conciliacion', ...$rutas];
    }

    public function test_con_el_sitio_demo_apagado_todas_dan_404(): void
    {
        foreach ([...$this->rutas(), self::CONCILIACION.'?tasa=999', '/demo-soluciones/no-existe'] as $ruta) {
            $this->get($ruta)->assertNotFound()->assertHeaderMissing('X-RateLimit-Limit')->assertDontSee('demo_soluci')->assertDontSee('franja-demo');
        }
    }

    public function test_paginas_en_tres_idiomas_sin_scripts_ni_recursos_de_fuera(): void
    {
        $this->encenderSitioDemo();
        Http::preventStrayRequests();
        foreach ($this->rutas() as $ruta) {
            $html = $this->get($ruta)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'id="franja-demo"'), $ruta);
            // La única con script es «llenar bien»: un archivo propio, de este sitio y con versión. Nunca en línea.
            $html = preg_replace('#<script type="module" src="/demo-japon/llenar-bien/ui\.js\?v=[0-9a-f]{10}"></script>#', '', $html, -1, $scripts);
            $this->assertSame(str_contains($ruta, '/llenar-bien/') ? 1 : 0, $scripts, $ruta);
            $this->assertDoesNotMatchRegularExpression('#<script|https?://|demo_soluci|(?<![\w-]):[a-z_]{4,}\b(?=[^;{}]*</p>)#', $html, $ruta);
        }
        $this->get('/demo-soluciones/ja')->assertSee('課題別の解決例')->assertSee('すべて架空のもの')->assertSee('日本国内での承認・認証は取得しておりません');
        $this->get('/demo-soluciones/fr')->assertNotFound();
        $this->get('/demo-soluciones/no-existe')->assertNotFound();
        $this->post('/demo-soluciones/conciliacion')->assertStatus(405);
    }

    public function test_la_conciliacion_recalcula_con_lo_que_elige_el_visitante(): void
    {
        $this->encenderSitioDemo();
        $this->get(self::CONCILIACION)->assertSee('Registrado ¥45,540 = recibido ¥29,590 + no recibido en caja ¥15,950')->assertSee('No se encontraron diferencias.');
        $this->get(self::CONCILIACION.'?alterado=1&importe_alterado=3000')->assertSee('No cuadra')->assertSee('Cobro N-06: las formas de pago no suman el total del cobro (diferencia -¥960).')
            ->assertSee('/demo-soluciones/conciliacion/ja?alterado=1&amp;importe_alterado=3000', false);
        $this->get(self::CONCILIACION.'?cierre=1')->assertSee('los totales cambiaron después del cierre (Caja, Banco (tarjeta y transferencia)).');
        $this->get(self::CONCILIACION.'?tasa=0')->assertSee('Registrado ¥41,400');
        $this->get(self::CONCILIACION.'?tasa=&parcial=')->assertOk()->assertSee('Registrado ¥45,540');
    }

    public function test_lo_que_no_es_valido_no_se_usa_ni_se_repite(): void
    {
        $this->encenderSitioDemo();
        foreach (['tasa=21', 'tasa=-1', 'tasa=1e1', 'tasa=5.5', 'tasa[]=5', 'pago_parcial=11001', 'importe_alterado=100000', 'alterado=si', 'cierre[]=1', 'alterado=1&tasa=%22%3E%3Cscript%3E'] as $q) {
            $this->get(self::CONCILIACION.'?'.$q)->assertStatus(422)->assertSee('Algún valor estaba fuera de rango')->assertSee('Registrado ¥45,540')->assertDontSee('<script', false);
        }
        $this->get(self::CONCILIACION.'?otra=%3Cscript%3E&idioma=ja&solucion=avisos')->assertOk()->assertDontSee('script')->assertSee('Registrado ¥45,540');
    }

    public function test_la_mudanza_se_corta_y_sigue_donde_diga_el_visitante(): void
    {
        $this->encenderSitioDemo();
        $url = '/demo-soluciones/mudanza/es';
        $this->get($url)->assertOk()->assertSee('Misma huella que sin cortes')->assertSee('Cuadra. Se puede hacer el cambio.');
        $this->get($url.'?corte=0')->assertSee('Misma huella que sin cortes');
        $this->get($url.'?corte=150&sin_libreta=1')->assertSee('Huella distinta')->assertDontSee('Misma huella');
        $this->get($url.'?dano=cruzados&corte=150')->assertSee('No cuadra. El cambio queda bloqueado.')->assertSee('solo la huella lo descubre')
            ->assertSee('/demo-soluciones/mudanza/ja?corte=150&amp;dano=cruzados', false);
        $this->get($url.'?imagenes=1000000&kb=1000')->assertSee('1.0 TB');
        foreach (['corte=-1', 'corte=99999', 'corte[]=1', 'corte=1.5', 'sin_libreta=si', 'dano=otro', 'dano[]=falta', 'imagenes=0', 'imagenes=50000001', 'kb=0', 'kb=1e9', 'dano=%3Cscript%3E'] as $q) {
            $this->get($url.'?'.$q)->assertStatus(422)->assertSee('Algún valor estaba fuera de rango')->assertSee('Misma huella')->assertDontSee('<script', false);
        }
    }

    public function test_no_escribe_en_la_base_y_tiene_limite_de_peticiones(): void
    {
        $this->encenderSitioDemo();
        DB::enableQueryLog();
        $this->get(self::CONCILIACION.'?parcial=1&pago_parcial=500')->assertOk();
        $this->assertSame([], array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q): bool => ! preg_match('/^\s*select/i', $q))));
        for ($i = 1; $i < 60; $i++) {
            $this->get(self::CONCILIACION);
        }
        $this->get(self::CONCILIACION)->assertStatus(429);
    }

    public function test_cobros_ensena_la_corrida_grabada_y_recalcula_la_tabla(): void
    {
        $this->encenderSitioDemo();
        $url = '/demo-soluciones/cobros/es';
        $this->get($url)->assertOk()->assertSee('¥'.number_format(SolucionCobros::corrida()['months']['ten_times']['invoiced']))
            ->assertSeeInOrder(['Sin respuesta', 'Preguntó antes: ya existía', 'Facturas vigentes: 1'])->assertSee('¥2,750')->assertSee('¥8,251');
        // La página dice qué se cargó antes en el servicio simulado; no presenta el cierre como comprobación ajena.
        foreach (['es' => ['El cierre emite las 7 mensuales.', '26 cobros durante el cierre. Los guardados después'], 'en' => ['The close itself issues the 7 monthly ones.', '26 charges during the close. Those saved after'],
            'ja' => ['締め処理で発行するのは月次請求書7通です。', '締め処理中に、26件の会計を処理しました。']] as $idioma => $textos) {
            $this->get("/demo-soluciones/cobros/{$idioma}")->assertSee($textos[0])->assertSee($textos[1]);
        }
        // Y la mudanza, con qué supuestos calcula el espacio.
        foreach (['es' => '9 años de imágenes acumuladas, 10 % de crecimiento anual, 5 años por delante', 'en' => '9 years of images so far, 10% yearly growth, 5 years ahead', 'ja' => '過去9年分の画像、年10%の増加、期間5年'] as $idioma => $texto) {
            $this->get("/demo-soluciones/mudanza/{$idioma}")->assertSee($texto);
        }
        $this->get($url.'?cliente=tender&momento=at_visit&paga=patient')->assertSee('data-prueba="detenido"', false)->assertDontSee('data-prueba="reparto"', false);
        $this->get($url.'?cliente=tender&momento=monthly&paga=client&importe=500')->assertSeeInOrder(['data-prueba="reparto"', '¥0', '¥500'], false);
        foreach (['cliente=otro', 'momento[]=monthly', 'paga=%3Cscript%3E', 'importe=0', 'importe=10000000', 'importe=1.5'] as $q) {
            $this->get($url.'?'.$q)->assertStatus(422)->assertDontSee('<script', false)->assertSee('¥2,750');
        }
    }

    public function test_la_tabla_de_decision_da_lo_que_espera_cada_fila_y_la_corrida_cuadra(): void
    {
        $corrida = SolucionCobros::corrida();
        ['total' => $total, 'patient_pct' => $pct] = $corrida['table']['example'];
        foreach ($corrida['table']['rules'] as $r) {
            $this->assertSame([$r['expect']['now'], $r['expect']['monthly']], TablaDeDecision::reparto($r['action'], $total, $pct), $r['id']);
        }
        foreach ($corrida['months'] as $nombre => $mes) {
            $this->assertSame(['closed', $mes['done'], $mes['done']], [$mes['status'], $mes['charged'], $mes['invoiced']], $nombre);
            $this->assertNotContains(false, $mes['checks'], $nombre);
        }
        $this->assertTrue($corrida['months']['cut']['same_as_without_cut'] && $corrida['months']['cash_desk']['nobody_lost']);
    }

    public function test_los_textos_no_prometen_ni_nombran_a_nadie(): void
    {
        foreach (SitioDemoJapon::IDIOMAS as $idioma) {
            foreach (['demo_soluciones', ...array_map(CatalogoDeSoluciones::textos(...), app(CatalogoDeSoluciones::class)->claves())] as $archivo) {
                $textos = trans($archivo, [], $idioma);
                $this->assertIsArray($textos, "lang/{$idioma}/{$archivo}.php");
                $texto = implode("\n", Arr::flatten($textos));
                $this->assertDoesNotMatchRegularExpression('/準拠|対応|認証|適合|改ざん|株式会社|弊社|あなた|cumple|certifica|inalterable|pr[oó]ximamente|compl(y|ies|iant)|certified|tamper|coming soon|近日|@|—/iu', $texto, "{$idioma}/{$archivo}");
            }
            foreach (app(CatalogoDeSoluciones::class)->pestanas($idioma) as $p) {
                $this->assertStringNotContainsString('demo_solucion', $p['pestana']);
            }
        }
    }

    public function test_el_indice_lleva_siete_tarjetas_en_orden_con_su_problema_y_su_resultado(): void
    {
        $this->encenderSitioDemo();
        $orden = ['datos-unidos', 'cobros', 'mudanza', 'avisos', 'ia-sin-esperas', 'llenar-bien', 'todos-conectados'];
        foreach (SitioDemoJapon::IDIOMAS as $idioma) {
            $html = $this->get("/demo-soluciones/{$idioma}")->assertOk()->getContent();
            preg_match_all('/data-tarjeta="([^"]+)"/', $html, $tarjetas);
            $this->assertSame($orden, $tarjetas[1], $idioma);
            preg_match('#<nav class="pestanas".*?</nav>#s', $html, $menu);
            preg_match_all('#/demo-soluciones/([a-z-]{3,})/#', $menu[0], $pestanas);
            $this->assertSame($orden, $pestanas[1], $idioma);
            foreach (app(TarjetasDelIndice::class)->para($idioma) as $t) {
                $this->assertDoesNotMatchRegularExpression('/:[a-z]|demo_soluciones/', $t['problema'].$t['resultado']);
                $this->assertStringContainsString(e($t['problema']), $html);
                $this->assertStringContainsString(e($t['resultado']), $html);
            }
        }
        // Las cifras son las de cada corrida grabada.
        $this->get('/demo-soluciones/es')->assertSee('60 de 60 cargas')->assertSee('mes inventado de 50,000 estudios')->assertSee('44 posibles avisos quedaron en 11')->assertSee('De 14 errores puestos a propósito, una pantalla en blanco dejó pasar 11 y la nueva 4')
            ->assertSee('De 281 estudios inventados, 260 quedaron donde debían, 21 esperan a una persona y 0 acabaron');
    }

    public function test_la_conciliacion_es_parte_de_cobros_y_no_una_pestana_aparte(): void
    {
        $this->encenderSitioDemo();
        $this->get('/demo-soluciones/es')->assertDontSee('conciliacion');
        $this->get('/demo-soluciones/cobros/es')->assertSee('/demo-soluciones/conciliacion/es', false)->assertSee('href="/demo-soluciones/cobros/es"  aria-current="page"', false);
        $this->get(self::CONCILIACION)->assertSee('href="/demo-soluciones/cobros/es"  aria-current="true"', false)->assertSee('← Una sola captura y fin de mes');
    }

    public function test_ninguna_pagina_nombra_marcas_ajenas_ni_pierde_el_aviso_de_no_aprobada(): void
    {
        $this->encenderSitioDemo();
        foreach ([...$this->rutas(), '/demo-soluciones/ia-sin-esperas/ja?vista=encaje', '/demo-soluciones/ia-sin-esperas/es?vista=encaje&caso=vacante', '/demo-soluciones/datos-unidos/ja?view=embudo', '/demo-soluciones/llenar-bien/ja?vista=ganan'] as $ruta) {
            $respuesta = $this->get($ruta)->assertOk();
            $texto = html_entity_decode(strip_tags((string) preg_replace('#<style.*?</style>#s', '', $respuesta->getContent())));
            $idioma = preg_match('#/(ja|en|es)(\?|$)#', $ruta, $m) ? $m[1] : 'ja';
            $this->assertStringContainsString(__('demo_japon.estado', [], $idioma), $texto, $ruta);
            // La franja niega las aprobaciones («no ha obtenido»); fuera de ella esas palabras no salen.
            $texto = str_replace(__('demo_japon.estado', [], $idioma), '', $texto);
            // El modelo con que se midió sí se nombra, solo en la pieza de IA.
            if (str_contains($ruta, 'ia-sin-esperas')) {
                $this->assertStringContainsString('Claude Opus 5.6', $texto, $ruta);
                $texto = str_replace('Claude Opus 5.6', '', $texto);
            }
            $this->assertDoesNotMatchRegularExpression('/claude|anthropic|openai|chatgpt|gemini|google|\bapple\b|\bM1\b|microsoft|amazon|\bAWS\b|dcmtk|orthanc|株式会社|準拠|対応|認証|適合/iu', $texto, $ruta);
        }
    }
}

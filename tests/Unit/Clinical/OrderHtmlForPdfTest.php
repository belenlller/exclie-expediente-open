<?php

namespace Tests\Unit\Clinical;

use App\Domain\Clinical\Services\Printing\OrderHtmlForPdf;
use PHPUnit\Framework\TestCase;

/**
 * HTML de una orden médica antes de pasarlo a DomPDF (verificación «HTML sin sanear», 2026-11-28).
 * strip_tags no basta: conserva los atributos, y en DomPDF un style con url() o un src leen archivos locales.
 */
class OrderHtmlForPdfTest extends TestCase
{
    public function test_vacio_o_nulo_da_cadena_vacia(): void
    {
        $this->assertSame('', OrderHtmlForPdf::clean(null));
        $this->assertSame('', OrderHtmlForPdf::clean('   '));
    }

    public function test_conserva_el_formato_de_quill_y_de_v1(): void
    {
        $quill = '<h2>Laboratorio de control</h2><p><strong>Biometría</strong> y <em>química</em>, <u>perfil</u>, <s>EGO</s></p>'
            .'<ol><li>Glucosa</li><li class="ql-indent-1">Repetir</li></ol><ul><li>Lípidos</li></ul>'
            .'<p class="ql-align-center"><span style="color: rgb(230, 0, 0);">Ayuno</span></p><p><br></p>';
        $this->assertSame(
            '<h2>Laboratorio de control</h2><p><strong>Biometría</strong> y <em>química</em>, <u>perfil</u>, <s>EGO</s></p>'
            .'<ol><li>Glucosa</li><li>Repetir</li></ol><ul><li>Lípidos</li></ul>'
            .'<p><span style="color: rgb(230, 0, 0)">Ayuno</span></p><p><br></p>',
            OrderHtmlForPdf::clean($quill)
        );

        $v1 = '<p align="center" style="text-align:center;font-weight:bold">ORDEN</p><table border="1"><tbody><tr>'
            .'<td colspan="2" align="right">Estudio</td></tr><tr><td>Rx</td><td rowspan="x">Tórax</td></tr></tbody></table>';
        $this->assertSame(
            '<p align="center" style="text-align:center; font-weight:bold">ORDEN</p><table border="1"><tbody><tr>'
            .'<td colspan="2" align="right">Estudio</td></tr><tr><td>Rx</td><td>Tórax</td></tr></tbody></table>',
            OrderHtmlForPdf::clean($v1)
        );
    }

    public function test_el_texto_plano_con_menor_que_no_se_pierde(): void
    {
        // Órdenes migradas de v1: texto plano con las entidades ya decodificadas.
        $this->assertSame('Glucosa &lt;100 y >50', OrderHtmlForPdf::clean('Glucosa <100 y >50'));
        $this->assertSame('<p>TSH &lt; 4.5 &amp; T4</p>', OrderHtmlForPdf::clean('<p>TSH < 4.5 &amp; T4</p>'));
        $this->assertSame("Biometría, química\nAyuno de 8 horas", OrderHtmlForPdf::clean("Biometría, química\nAyuno de 8 horas"));
    }

    public function test_quita_todo_lo_que_lee_archivos_o_ejecuta(): void
    {
        $hostiles = [
            '<img src="/etc/hosts">' => '',
            '<div style="background-image:url(\'/x.png\');width:40px">x</div>' => '<div>x</div>',
            '<p style="color: red; background: url(/x.png)">a</p>' => '<p style="color: red">a</p>',
            '<p style="color: re\64">a</p>' => '<p>a</p>',
            '<script type="text/javascript">app.alert(1)</script><p>ok</p>' => 'app.alert(1)<p>ok</p>',
            '<a href="javascript:app.alert(1)">clic</a>' => 'clic',
            '<link rel="stylesheet" href="/x.css"><style>@import "/y.css";</style>' => '@import "/y.css";',
            '<iframe src="/x"></iframe><object data="/x"></object><svg><image href="/x.png"/></svg>' => '',
            // strip_tags quita los < y > que hay dentro de un valor entre comillas: una etiqueta escondida en un
            // atributo no sale viva al quitar los atributos.
            '<p onclick="x()" id="a" title="a>b">t</p>' => '<p>t</p>',
            '<p title="a><img src=/etc/hosts>">t</p>' => '<p>t</p>',
            '<p title="a><span style=background:url(/x.png)>">t</p>' => '<p>t</p>',
            // Comillas sin cerrar: lo que sigue no puede volverse atributo.
            '<p title="a>t</p><span style="color:red">x</span>' => '',
            '<P STYLE="COLOR:RED">t</P>' => '<P style="COLOR:RED">t</P>',
            '<td colspan="2 onmouseover=x">t</td>' => '<td>t</td>',
            '<p align="center onload=x">t</p>' => '<p>t</p>',
        ];
        foreach ($hostiles as $entrada => $esperado) {
            $salida = OrderHtmlForPdf::clean($entrada);
            $this->assertSame($esperado, $salida, "con: {$entrada}");
            $this->assertDoesNotMatchRegularExpression('/<(img|script|a|link|style|iframe|object|svg|image)\b|url\(|\son\w+=/i', $salida);
        }
    }

    public function test_la_lista_de_etiquetas_solo_puede_restringirse(): void
    {
        $x = '<p style="text-align:center; position:fixed">a <strong>b</strong></p><ul><li>c</li></ul><script>d</script>';
        // Lo que imprimía prescription_template (strip_tags '<br><p>'), sin los atributos peligrosos.
        $this->assertSame('<p style="text-align:center">a b</p>cd', OrderHtmlForPdf::clean($x, ['p', 'br']));
        // Pedir una etiqueta fuera de la lista base no la habilita.
        $this->assertSame('<p style="text-align:center">a <strong>b</strong></p>cd', OrderHtmlForPdf::clean($x, ['p', 'strong', 'script']));
    }

    public function test_es_idempotente(): void
    {
        $x = '<p style="text-align: center; position: fixed">a</p><table><tr><td colspan="3">b</td></tr></table>';
        $this->assertSame(OrderHtmlForPdf::clean($x), OrderHtmlForPdf::clean(OrderHtmlForPdf::clean($x)));
    }
}

<?php

namespace Tests\Feature\Security;

use Laravel\Mcp\Request as McpRequest;

/**
 * B3 de la segunda vuelta (2026-11-29): los recursos MCP patient:// y consultation:// hoy no cargan con laravel/mcp
 * v0.6.7 (declaran uriTemplate(): string y el contrato pide UriTemplate: error fatal al cargar la clase, que no se
 * puede atrapar). Si alguien corrige la firma, consultation:// entregaba la nota completa sin la regla de pantalla.
 *
 * Para probar el handle() tal como está escrito sin cargar la clase rota, la prueba evalúa una copia del archivo con
 * otro nombre y la firma compatible; todo lo demás es el código original. Si la consulta oculta llega, la prueba falla.
 */
class AccesoIaRecursosMcpTest extends AccesoIaClinicaTestCase
{
    public function test_b3_el_recurso_de_consulta_no_entrega_una_consulta_que_el_medico_no_ve(): void
    {
        $recurso = $this->copiaCargable('ConsultationResource');

        $this->actingAs($this->medicoB);
        $r = $recurso->handle(new McpRequest(['id' => $this->consulta->id]));
        $this->assertTrue($r->isError());
        $this->assertStringNotContainsString(self::SOAP, (string) $r->content());

        $this->actingAs($this->medicaA);
        $r = $recurso->handle(new McpRequest(['id' => $this->consulta->id]));
        $this->assertFalse($r->isError());
        $this->assertStringContainsString(self::SOAP, (string) $r->content());
    }

    public function test_b3_los_recursos_no_entregan_nada_sin_usuario(): void
    {
        $this->app['auth']->forgetGuards();

        foreach (['ConsultationResource' => $this->consulta->id, 'PatientResource' => $this->paciente->id] as $clase => $id) {
            $this->assertTrue($this->copiaCargable($clase)->handle(new McpRequest(['id' => $id]))->isError(), $clase);
        }
    }

    private function copiaCargable(string $clase): object
    {
        $codigo = (string) file_get_contents(app_path("Mcp/Resources/{$clase}.php"));
        $copia = $clase.'Copia'.str_replace('.', '', uniqid('', true));

        $codigo = preg_replace('/^<\?php/', '', $codigo);
        $codigo = str_replace('namespace App\Mcp\Resources;', 'namespace Tests\Feature\Security\CopiasMcp;', $codigo);
        $codigo = preg_replace('/class\s+'.$clase.'\s+extends/', "class {$copia} extends", $codigo, 1, $cambios);
        $this->assertSame(1, $cambios, "No encontré la clase {$clase} en su archivo.");
        $codigo = preg_replace(
            '/public function uriTemplate\(\): string\s*\{\s*return (\'[^\']+\');\s*\}/',
            'public function uriTemplate(): \Laravel\Mcp\Support\UriTemplate { return new \Laravel\Mcp\Support\UriTemplate($1); }',
            $codigo,
        );

        eval($codigo);
        $fqcn = 'Tests\\Feature\\Security\\CopiasMcp\\'.$copia;

        return new $fqcn;
    }
}

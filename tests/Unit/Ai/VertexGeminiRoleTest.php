<?php

namespace Tests\Unit\Ai;

use App\Ai\Vertex\VertexGeminiGateway;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\TestCase;

/**
 * 2026-11-03: Vertex responde 400 «Please use a valid role» si un elemento de `contents` no trae `role`; laravel/ai lo
 * omite en la transcripción de audio (micrófono del Residente). Se completa con 'user' solo cuando falta.
 */
class VertexGeminiRoleTest extends TestCase
{
    public function test_agrega_role_user_solo_donde_falta_y_conserva_objetos_vacios(): void
    {
        $body = '{"contents":[{"parts":[{"text":"hola"}]},{"role":"model","parts":[{"text":"x"}]}],"generationConfig":{}}';
        $out = VertexGeminiGateway::withUserRole(new Request('POST', 'https://x/y', ['Content-Type' => 'application/json'], $body));
        $json = json_decode((string) $out->getBody(), true);

        $this->assertSame('user', $json['contents'][0]['role']);
        $this->assertSame('model', $json['contents'][1]['role']);
        $this->assertStringContainsString('"generationConfig":{}', (string) $out->getBody());
        $this->assertSame((string) strlen((string) $out->getBody()), $out->getHeaderLine('Content-Length'));
    }

    public function test_no_toca_peticiones_sin_contents_o_completas(): void
    {
        $req = new Request('POST', 'https://x/y', [], '{"contents":[{"role":"user","parts":[]}]}');
        $this->assertSame($req, VertexGeminiGateway::withUserRole($req));
        $req2 = new Request('GET', 'https://x/y');
        $this->assertSame($req2, VertexGeminiGateway::withUserRole($req2));
    }
}

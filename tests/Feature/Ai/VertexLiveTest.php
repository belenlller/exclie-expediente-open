<?php

namespace Tests\Feature\Ai;

use App\Ai\Vertex\VertexAnthropic;
use App\Ai\Vertex\VertexGemini;
use Laravel\Ai\AnonymousAgent;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Pruebas VIVAS contra Vertex AI (proyecto de config/ai_phi.php) con datos
 * SINTÉTICOS. No corren por defecto (phpunit.xml excluye el grupo) y además
 * exigen AI_LIVE=1. Costo: centavos de dólar por corrida.
 *
 *   AI_LIVE=1 php artisan test --group=ai-live
 *
 * Requiere las credenciales de cuenta de servicio de
 * services.google_healthcare.credentials_path con rol Vertex AI User.
 */
#[Group('ai-live')]
class VertexLiveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! env('AI_LIVE')) {
            $this->markTestSkipped('Prueba viva de IA: correr con AI_LIVE=1 --group=ai-live');
        }
    }

    public function test_gemini_en_vertex_responde_por_laravel_ai(): void
    {
        $this->assertTrue(VertexGemini::enabled(), 'Vertex no configurado (VERTEX_AI_PROJECT)');

        $r = (new AnonymousAgent('Responde solo con una palabra en español.', [], []))
            ->prompt('Paciente ficticio de prueba. ¿De qué color es el cielo despejado?', provider: 'gemini', model: 'gemini-3.8-flash');

        $this->assertNotSame('', trim($r->text));
    }

    public function test_gemini_en_vertex_responde_por_gemini_php(): void
    {
        $r = VertexGemini::geminiPhpClient()
            ->generativeModel(VertexGemini::model('gemini-3.8-flash'))
            ->generateContent('Prueba sintética: responde solo "listo".');

        $this->assertNotSame('', trim($r->text()));
    }

    public function test_claude_en_vertex_responde(): void
    {
        $this->assertTrue(VertexAnthropic::available(), 'Claude en Vertex no disponible');

        $r = (new AnonymousAgent('Responde solo con una palabra en español.', [], []))
            ->prompt('Prueba sintética: ¿cuánto es dos más dos? (con letra)', provider: 'vertex-anthropic', model: 'claude-opus-5-5');

        $this->assertNotSame('', trim($r->text));
    }
}

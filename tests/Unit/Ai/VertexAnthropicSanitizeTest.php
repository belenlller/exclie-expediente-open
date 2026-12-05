<?php

namespace Tests\Unit\Ai;

use App\Ai\Vertex\VertexAnthropicGateway;
use PHPUnit\Framework\TestCase;

/**
 * Claude en Vertex (proyecto-ficticio, 2026-09-23): tool_choice forzado → 400,
 * structured outputs bloqueado por política, temperature en Opus ≥4.7 → 400.
 */
class VertexAnthropicSanitizeTest extends TestCase
{
    public function test_forced_tool_choice_is_downgraded_to_auto(): void
    {
        foreach ([['type' => 'any'], ['type' => 'tool', 'name' => 'output_structured_data']] as $choice) {
            $body = VertexAnthropicGateway::sanitizeForVertex(['tool_choice' => $choice, 'tools' => [['name' => 'x']]], 'claude-opus-5-5');
            $this->assertSame(['type' => 'auto'], $body['tool_choice']);
            $this->assertSame([['name' => 'x']], $body['tools']);
        }
    }

    public function test_auto_tool_choice_is_untouched(): void
    {
        $body = VertexAnthropicGateway::sanitizeForVertex(['tool_choice' => ['type' => 'auto']], 'claude-opus-5-5');
        $this->assertSame(['type' => 'auto'], $body['tool_choice']);
    }

    public function test_output_config_is_removed(): void
    {
        $body = VertexAnthropicGateway::sanitizeForVertex(['output_config' => ['format' => ['type' => 'json_schema']], 'max_tokens' => 10], 'claude-opus-5-5');
        $this->assertArrayNotHasKey('output_config', $body);
        $this->assertSame(10, $body['max_tokens']);
    }

    public function test_sampling_removed_for_opus_but_kept_for_haiku(): void
    {
        $opus = VertexAnthropicGateway::sanitizeForVertex(['temperature' => 0.2, 'top_p' => 0.9], 'claude-opus-5-5');
        $this->assertArrayNotHasKey('temperature', $opus);
        $this->assertArrayNotHasKey('top_p', $opus);

        $haiku = VertexAnthropicGateway::sanitizeForVertex(['temperature' => 0.2], 'claude-haiku-4-5');
        $this->assertSame(0.2, $haiku['temperature']);
    }
}

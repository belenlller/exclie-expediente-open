<?php

namespace Tests\Feature;

use App\Domain\Billing\Services\AiCreditService;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresión (auditoría 2026-10-02): una respuesta de Opus de > 65 s no cabía
 * en ai_usage_logs.response_ms (smallint) y el registro de consumo fallaba
 * con SQLSTATE 22003.
 */
class AiUsageLogLongResponseTest extends TestCase
{
    use RefreshDatabase;

    public function test_registra_consumo_de_respuesta_de_mas_de_65_segundos(): void
    {
        $provider = AiProvider::forceCreate(['slug' => 'anthropic-test', 'name' => 'Anthropic']);
        $model = AiModel::forceCreate([
            'ai_provider_id' => $provider->id,
            'slug' => 'opus-test',
            'model_string' => 'claude-opus-test',
            'display_name' => 'Opus (prueba)',
        ]);
        $user = User::factory()->create();

        $log = app(AiCreditService::class)->chargeUsage(
            $user, $model, 1000, 2000, 'insurance-report', null, responseMs: 183_456,
        );

        $this->assertSame(183_456, AiUsageLog::findOrFail($log->id)->response_ms);
    }
}

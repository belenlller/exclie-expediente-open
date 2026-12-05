<?php

declare(strict_types=1);

namespace App\Ai\Routing;

use App\Models\AiUsageLog;
use Illuminate\Support\Facades\Log;

/**
 * Tope de gasto mensual del Residente con Anthropic directo (créditos de la
 * cuenta de Anthropic). El gasto se estima con los tokens registrados en
 * ai_usage_logs (provider_route = anthropic-direct) × precio de
 * config/ai_phi.php. Al llegar al tope el Residente cae a Vertex.
 * Si no se puede calcular, falla cerrado: no se usa Anthropic directo.
 */
class AnthropicDirectBudget
{
    public const ROUTE = 'anthropic-direct';

    public function enabled(): bool
    {
        return (bool) config('ai_phi.anthropic_direct.enabled', true)
            && ! empty(config('services.anthropic.api_key'))
            && $this->capUsd() > 0;
    }

    public function capUsd(): float
    {
        return (float) config('ai_phi.anthropic_direct.monthly_cap_usd', 0);
    }

    public function spentThisMonthUsd(): float
    {
        $row = AiUsageLog::query()
            ->where('provider_route', self::ROUTE)
            ->where('created_at', '>=', now()->utc()->startOfMonth())
            ->where('is_error', false)
            ->selectRaw('COALESCE(SUM(input_tokens), 0) AS input_tokens, COALESCE(SUM(output_tokens), 0) AS output_tokens')
            ->first();

        return $this->costUsd((int) ($row->input_tokens ?? 0), (int) ($row->output_tokens ?? 0));
    }

    public function costUsd(int $inputTokens, int $outputTokens): float
    {
        return $inputTokens / 1_000_000 * (float) config('ai_phi.anthropic_direct.price_input_per_mtok', 4.0)
            + $outputTokens / 1_000_000 * (float) config('ai_phi.anthropic_direct.price_output_per_mtok', 20.0);
    }

    public function allows(): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        try {
            $spent = $this->spentThisMonthUsd();
        } catch (\Throwable $e) {
            Log::warning('AnthropicDirectBudget: no se pudo calcular el gasto; se usa Vertex', ['error' => $e->getMessage()]);

            return false;
        }

        if ($spent >= $this->capUsd()) {
            Log::info('AnthropicDirectBudget: tope mensual alcanzado; Residente por Vertex', [
                'spent_usd' => round($spent, 2),
                'cap_usd' => $this->capUsd(),
            ]);

            return false;
        }

        return true;
    }
}

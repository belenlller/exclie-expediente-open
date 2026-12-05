<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Models\AiProvenance;
use App\Models\Consultation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Registra la procedencia de lo que el médico confirma desde un borrador de
 * IA y da la leyenda para la UI y los impresos. Nunca bloquea el flujo
 * clínico: si el registro falla, se loguea y la confirmación sigue.
 */
class AiProvenanceRecorder
{
    private const CACHE_TTL_HOURS = 12;

    /**
     * El chat del Residente recuerda qué modelo respondió por médico +
     * paciente; los endpoints de confirmación lo leen (no lo manda el cliente).
     */
    public static function rememberDraftModel(int $userId, int $patientId, string $model, string $route): void
    {
        cache()->put(self::cacheKey($userId, $patientId), ['model' => $model, 'provider' => $route], now()->addHours(self::CACHE_TTL_HOURS));
    }

    /**
     * @return array{model: ?string, provider: ?string}
     */
    public static function lastDraftModel(int $userId, int $patientId): array
    {
        $v = cache()->get(self::cacheKey($userId, $patientId));

        return ['model' => $v['model'] ?? null, 'provider' => $v['provider'] ?? null];
    }

    public static function record(
        Model $subject,
        string $kind,
        int $confirmedByUserId,
        ?int $patientId,
        ?int $organizationId,
        ?string $model = null,
        ?string $provider = null,
        string $source = 'residente',
        ?string $conversationId = null,
        ?string $ip = null,
    ): ?AiProvenance {
        try {
            if ($model === null && $patientId !== null) {
                $last = self::lastDraftModel($confirmedByUserId, $patientId);
                $model = $last['model'];
                $provider ??= $last['provider'];
            }

            return AiProvenance::create([
                'organization_id' => $organizationId,
                'patient_id' => $patientId,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'kind' => $kind,
                'ai_model' => $model,
                'ai_provider' => $provider,
                'source' => $source,
                'conversation_id' => $conversationId,
                'confirmed_by_user_id' => $confirmedByUserId,
                'confirmed_at' => now(),
                'ip' => $ip,
            ]);
        } catch (\Throwable $e) {
            Log::warning('AiProvenance: no se pudo registrar', ['kind' => $kind, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Leyenda de una consulta (o null si nada de ella vino de la IA):
     * la propia consulta o recetas/órdenes que se le agregaron desde un borrador.
     *
     * @return array{text: string, model: ?string, confirmed_at: ?string, confirmed_by: ?string}|null
     */
    public static function legendForConsultation(Consultation $consultation): ?array
    {
        try {
            $row = AiProvenance::query()
                ->where('subject_type', $consultation->getMorphClass())
                ->where('subject_id', $consultation->getKey())
                ->with('confirmedBy:id,name')
                ->latest('confirmed_at')
                ->first();
        } catch (\Throwable) {
            return null; // tabla aún no migrada
        }

        if (! $row) {
            return null;
        }

        return [
            'text' => AiProvenance::LEGEND,
            'model' => $row->ai_model,
            'confirmed_at' => $row->confirmed_at?->toIso8601String(),
            'confirmed_by' => $row->confirmedBy?->name,
        ];
    }

    private static function cacheKey(int $userId, int $patientId): string
    {
        return "ai_provenance.draft_model.{$userId}.{$patientId}";
    }
}

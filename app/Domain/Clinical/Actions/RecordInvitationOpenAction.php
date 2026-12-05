<?php

namespace App\Domain\Clinical\Actions;

use App\Models\QuestionnaireInvitation;
use Illuminate\Support\Facades\DB;

/**
 * Registra una apertura del magic link y decide si el cuidador puede contestar.
 *
 * Cuenta una apertura NUEVA solo si es una sesión distinta y fuera de la ventana de
 * gracia (OPEN_SESSION_WINDOW_MINUTES) — así un simple refresh no quema un intento.
 * El cuidador puede entrar hasta max_opens veces.
 *
 * Devuelve un código de resultado que el controller mapea a la respuesta HTTP:
 *  ok | submitted | revoked | expired | exhausted
 */
final class RecordInvitationOpenAction
{
    public function execute(QuestionnaireInvitation $invitation, string $sessionId, ?string $ip): string
    {
        if ($invitation->status === QuestionnaireInvitation::STATUS_SUBMITTED) {
            return 'submitted';
        }
        if ($invitation->status === QuestionnaireInvitation::STATUS_REVOKED) {
            return 'revoked';
        }
        if ($invitation->isExpiredByTime()) {
            return 'expired';
        }

        return DB::transaction(function () use ($invitation, $sessionId, $ip) {
            // Re-leer bloqueado para no perder conteos en aperturas concurrentes.
            $inv = QuestionnaireInvitation::lockForUpdate()->find($invitation->id);

            $withinWindow = $inv->last_opened_at !== null
                && $inv->last_opened_at->gt(now()->subMinutes(QuestionnaireInvitation::OPEN_SESSION_WINDOW_MINUTES));
            $sameSession = $inv->last_open_session === $sessionId && $withinWindow;

            if ($sameSession) {
                // Refresh dentro de la misma sesión: no cuenta, solo refresca trazabilidad.
                $inv->forceFill(['last_opened_at' => now(), 'opened_ip' => $ip])->save();
                $invitation->setRawAttributes($inv->getAttributes(), true);

                return 'ok';
            }

            // Apertura nueva (sesión distinta o fuera de ventana).
            if ($inv->opens_count >= $inv->max_opens) {
                return 'exhausted';
            }

            $inv->forceFill([
                'opens_count' => $inv->opens_count + 1,
                'last_opened_at' => now(),
                'last_open_session' => $sessionId,
                'opened_ip' => $ip,
                'status' => $inv->status === QuestionnaireInvitation::STATUS_PENDING
                    ? QuestionnaireInvitation::STATUS_IN_PROGRESS
                    : $inv->status,
            ])->save();
            $invitation->setRawAttributes($inv->getAttributes(), true);

            return 'ok';
        }, attempts: 3);
    }
}

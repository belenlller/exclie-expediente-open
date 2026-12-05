<?php

namespace App\Domain\Clinical\Actions;

use App\Models\QuestionnaireInvitation;
use Illuminate\Support\Facades\DB;

/**
 * Anula una invitación: el enlace deja de funcionar de inmediato.
 */
final class RevokeQuestionnaireInvitationAction
{
    public function execute(QuestionnaireInvitation $invitation): QuestionnaireInvitation
    {
        return DB::transaction(function () use ($invitation) {
            $invitation->forceFill(['status' => QuestionnaireInvitation::STATUS_REVOKED])->save();

            return $invitation;
        }, attempts: 3);
    }
}

<?php

namespace App\Domain\Clinical\Actions;

use App\Models\QuestionnaireInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Regenera una invitación caducada/agotada: revoca la vieja y crea una nueva equivalente
 * (mismo instrumento, paciente y ventana de días restante de la anterior).
 */
final class RegenerateQuestionnaireInvitationAction
{
    public function __construct(
        private readonly RevokeQuestionnaireInvitationAction $revoke,
        private readonly CreateQuestionnaireInvitationAction $create,
    ) {}

    public function execute(QuestionnaireInvitation $invitation, int $days, User $creator): QuestionnaireInvitation
    {
        return DB::transaction(function () use ($invitation, $days, $creator) {
            $this->revoke->execute($invitation);

            return $this->create->execute(
                $invitation->patient,
                $invitation->instrument->code,
                $days,
                $creator,
            );
        }, attempts: 3);
    }
}

<?php

namespace App\Domain\Clinical\Actions;

use App\Models\Consultation;
use App\Models\QuestionnaireInvitation;
use Illuminate\Support\Facades\DB;

/**
 * Liga una invitación enviada (submitted) a la consulta firmada que el médico creó al
 * importar sus respuestas. Consume la invitación (queda con consultation_id).
 */
final class LinkInvitationToConsultationAction
{
    public function execute(string $token, Consultation $consultation): ?QuestionnaireInvitation
    {
        return DB::transaction(function () use ($token, $consultation) {
            $invitation = QuestionnaireInvitation::where('token', $token)
                ->where('organization_id', $consultation->organization_id)
                ->where('status', QuestionnaireInvitation::STATUS_SUBMITTED)
                ->whereNull('consultation_id')
                ->first();

            if (! $invitation) {
                return null;
            }

            $invitation->forceFill(['consultation_id' => $consultation->id])->save();

            return $invitation;
        }, attempts: 3);
    }
}

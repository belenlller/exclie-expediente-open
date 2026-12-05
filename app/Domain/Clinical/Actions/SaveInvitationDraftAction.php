<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\DTOs\QuestionnaireResponseDTO;
use App\Models\QuestionnaireInvitation;
use Illuminate\Support\Facades\DB;

/**
 * Guarda el borrador del cuestionario contestado por el cuidador vía magic link.
 *
 * Solo respuestas + puntos de inicio + cabecera del informante. Frontera de licencia.
 */
final class SaveInvitationDraftAction
{
    public function execute(QuestionnaireInvitation $invitation, QuestionnaireResponseDTO $dto): QuestionnaireInvitation
    {
        return DB::transaction(function () use ($invitation, $dto) {
            $invitation->forceFill([
                'responses' => $dto->responses,
                'start_items' => $dto->startItems,
                'informant_name' => $dto->informantName,
                'informant_relationship' => $dto->informantRelationship,
                'subject_age_years' => $dto->subjectAgeYears,
                'status' => $invitation->status === QuestionnaireInvitation::STATUS_PENDING
                    ? QuestionnaireInvitation::STATUS_IN_PROGRESS
                    : $invitation->status,
            ])->save();

            return $invitation;
        }, attempts: 3);
    }
}

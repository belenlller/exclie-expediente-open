<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Actions;

use App\Models\Consultation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Soft delete de una consulta con motivo y autor (NOM-004: el registro permanece en la BD).
 */
final class DeleteConsultationAction
{
    public function execute(Consultation $consultation, User $user, string $reason): void
    {
        DB::transaction(function () use ($consultation, $user, $reason) {
            $consultation->forceFill([
                'deleted_reason' => mb_substr(trim($reason), 0, 1000),
                'deleted_by_user_id' => $user->id,
            ])->save();
            $consultation->delete();
        }, attempts: 3);
    }
}

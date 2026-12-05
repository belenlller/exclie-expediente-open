<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\DTOs\DecideSecurityIncidentSignificanceDTO;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deja escrito si la vulneración afecta de forma significativa los derechos patrimoniales o morales de los titulares
 * (LFPDPPP art. 19), con qué factores y por qué. Se puede revisar después; cada decisión queda en la bitácora.
 */
final class DecideSecurityIncidentSignificanceAction
{
    public function execute(User $user, SecurityIncident $incident, DecideSecurityIncidentSignificanceDTO $dto): SecurityIncident
    {
        if ($incident->status === SecurityIncident::STATUS_CLOSED) {
            throw ValidationException::withMessages(['significance' => 'La vulneración está cerrada: reábrela para revisar la decisión.']);
        }

        return DB::transaction(function () use ($user, $incident, $dto) {
            $incident = SecurityIncident::query()->lockForUpdate()->findOrFail($incident->id);
            $before = [
                'significance' => $incident->significance,
                'significance_factors' => array_values((array) $incident->significance_factors),
                'significance_reason' => $incident->significance_reason,
            ];
            $after = [
                'significance' => $dto->significance,
                'significance_factors' => $dto->factors,
                'significance_reason' => $dto->reason,
            ];
            $incident->update($after + ['significance_decided_at' => now(), 'significance_decided_by' => $user->id]);

            $changes = [];
            foreach ($after as $field => $value) {
                if ($before[$field] !== $value) {
                    $changes[$field] = [$before[$field], $value];
                }
            }
            SecurityIncidentEvent::record($incident, 'significance_decided', $user, $changes ?: null);

            return $incident->fresh();
        }, attempts: 3);
    }
}

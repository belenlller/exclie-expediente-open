<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\DTOs\SaveSecurityIncidentDTO;
use App\Domain\Privacy\Services\SecurityIncidentSnapshot;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cambia los datos de una vulneración abierta; la bitácora guarda cada campo con su valor anterior y el nuevo. */
final class UpdateSecurityIncidentAction
{
    public function __construct(private SyncSecurityIncidentEstablishmentsAction $syncEstablishments) {}

    public function execute(User $user, SecurityIncident $incident, SaveSecurityIncidentDTO $dto): SecurityIncident
    {
        if ($incident->status === SecurityIncident::STATUS_CLOSED) {
            throw ValidationException::withMessages(['title' => 'La vulneración está cerrada: reábrela para cambiar sus datos.']);
        }

        return DB::transaction(function () use ($user, $incident, $dto) {
            $incident = SecurityIncident::query()->lockForUpdate()->findOrFail($incident->id);
            $before = SecurityIncidentSnapshot::of($incident);
            $incident->update($dto->attributes());
            $establishments = $this->syncEstablishments->execute($incident, $dto->establishments);

            $changes = SecurityIncidentSnapshot::diff($before, SecurityIncidentSnapshot::fromDto($dto, $establishments));
            if ($changes !== []) {
                SecurityIncidentEvent::record($incident, 'updated', $user, $changes);
            }

            return $incident->fresh();
        }, attempts: 3);
    }
}

<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\DTOs\SaveSecurityIncidentDTO;
use App\Domain\Privacy\Services\SecurityIncidentSnapshot;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Registra una vulneración (folio VUL-AAAA-0000) y deja el alta en su bitácora. No avisa a nadie por sí sola. */
final class CreateSecurityIncidentAction
{
    public function __construct(private SyncSecurityIncidentEstablishmentsAction $syncEstablishments) {}

    public function execute(User $user, SaveSecurityIncidentDTO $dto): SecurityIncident
    {
        return DB::transaction(function () use ($user, $dto) {
            $incident = SecurityIncident::create($dto->attributes() + [
                'uuid' => (string) Str::uuid(),
                'status' => SecurityIncident::STATUS_OPEN,
                'significance' => 'pending',
                'created_by_user_id' => $user->id,
            ]);
            $incident->update(['folio' => sprintf('VUL-%s-%04d', $incident->detected_at->format('Y'), $incident->id)]);
            $establishments = $this->syncEstablishments->execute($incident, $dto->establishments);

            SecurityIncidentEvent::record($incident, 'created', $user,
                SecurityIncidentSnapshot::diff([], SecurityIncidentSnapshot::fromDto($dto, $establishments)));

            return $incident->fresh();
        }, attempts: 3);
    }
}

<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\DTOs\ChangeSecurityIncidentStatusDTO;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mueve la vulneración entre abierta, contenida, avisando y cerrada. Para cerrar: la afectación ya se decidió, hay
 * revisión posterior escrita y, si afecta de forma significativa, cada aviso generado tiene su envío registrado.
 */
final class ChangeSecurityIncidentStatusAction
{
    public function execute(User $user, SecurityIncident $incident, ChangeSecurityIncidentStatusDTO $dto): SecurityIncident
    {
        return DB::transaction(function () use ($user, $incident, $dto) {
            $incident = SecurityIncident::query()->lockForUpdate()->findOrFail($incident->id);
            $from = $incident->status;
            if ($from === $dto->status) {
                throw ValidationException::withMessages(['status' => 'La vulneración ya está en ese estado.']);
            }
            if ($dto->status === SecurityIncident::STATUS_CLOSED) {
                $this->assertCanClose($incident);
            }

            $incident->update([
                'status' => $dto->status,
                'closed_at' => $dto->status === SecurityIncident::STATUS_CLOSED ? now() : null,
            ]);
            SecurityIncidentEvent::record($incident, 'status_changed', $user, ['status' => [$from, $dto->status]], $dto->note);

            return $incident->fresh();
        }, attempts: 3);
    }

    private function assertCanClose(SecurityIncident $incident): void
    {
        $errors = [];
        if ($incident->significance === 'pending') {
            $errors[] = 'Primero decide si la vulneración afecta de forma significativa a los titulares.';
        }
        if (trim((string) $incident->post_review) === '') {
            $errors[] = 'Escribe la revisión posterior (qué falló, qué se cambió y cómo se comprobó).';
        }
        if ($incident->significance === 'yes') {
            $notices = $incident->notices()->get();
            if ($notices->where('audience', 'patient')->isEmpty()) {
                $errors[] = 'Afecta de forma significativa: genera y envía el aviso a los titulares antes de cerrar.';
            }
            if ($notices->contains(fn ($n) => ! $n->isSent())) {
                $errors[] = 'Hay avisos generados sin envío registrado.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['status' => $errors]);
        }
    }
}

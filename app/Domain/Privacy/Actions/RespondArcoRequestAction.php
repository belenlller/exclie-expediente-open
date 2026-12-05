<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\DTOs\RespondArcoRequestDTO;
use App\Domain\Privacy\Services\BusinessDays;
use App\Models\ArcoRequest;
use App\Models\ArcoRequestEvent;
use App\Models\User;
use App\Notifications\ArcoRequestAnsweredNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El responsable atiende una solicitud ARCO: ampliar el plazo una vez (justificado), responder (procedente o
 * improcedente, con motivo) y, si procede, marcarla como hecha efectiva dentro de los 15 días hábiles siguientes.
 */
final class RespondArcoRequestAction
{
    public function execute(User $actor, ArcoRequest $arco, RespondArcoRequestDTO $dto): ArcoRequest
    {
        return DB::transaction(function () use ($actor, $arco, $dto) {
            $arco = ArcoRequest::whereKey($arco->id)->lockForUpdate()->firstOrFail();

            match ($dto->action) {
                'extend' => $this->extend($arco, $dto),
                'respond' => $this->respond($actor, $arco, $dto),
                'complete' => $this->complete($arco),
            };
            ArcoRequestEvent::create(['arco_request_id' => $arco->id, 'user_id' => $actor->id, 'event' => $dto->action,
                'note' => $dto->text ?: null, 'ip' => $dto->ip]);

            // El titular se entera de todo: ampliación (con motivo), respuesta y cumplimiento.
            DB::afterCommit(fn () => $arco->patient?->user?->notify(new ArcoRequestAnsweredNotification($arco->fresh(), $dto->action)));

            return $arco->fresh();
        }, attempts: 3);
    }

    private function extend(ArcoRequest $arco, RespondArcoRequestDTO $dto): void
    {
        if ($arco->status !== ArcoRequest::STATUS_RECEIVED || $arco->extended) {
            throw ValidationException::withMessages(['action' => 'El plazo solo se puede ampliar una vez y antes de responder.']);
        }
        $arco->update([
            'extended' => true,
            'extension_reason' => $dto->text,
            'response_due_on' => BusinessDays::add($arco->response_due_on, (int) config('privacy.arco.response_days'))->toDateString(),
        ]);
    }

    private function respond(User $actor, ArcoRequest $arco, RespondArcoRequestDTO $dto): void
    {
        if ($arco->status !== ArcoRequest::STATUS_RECEIVED) {
            throw ValidationException::withMessages(['action' => 'La solicitud ya fue respondida.']);
        }
        $now = now();
        $granted = $dto->resolution === 'granted';
        $arco->update([
            'status' => ArcoRequest::STATUS_ANSWERED,
            'resolution' => $dto->resolution,
            'response_text' => $dto->text,
            'responded_at' => $now,
            'responded_by' => $actor->id,
            'effective_due_on' => $granted ? BusinessDays::add($now, (int) config('privacy.arco.effective_days'))->toDateString() : null,
        ]);
        if (! $granted) {
            $arco->update(['status' => ArcoRequest::STATUS_COMPLETED]);
        }
    }

    private function complete(ArcoRequest $arco): void
    {
        if ($arco->status !== ArcoRequest::STATUS_ANSWERED || $arco->resolution !== 'granted') {
            throw ValidationException::withMessages(['action' => 'Solo una solicitud procedente y respondida se marca como efectiva.']);
        }
        $arco->update(['status' => ArcoRequest::STATUS_COMPLETED, 'effective_at' => now()]);
    }
}

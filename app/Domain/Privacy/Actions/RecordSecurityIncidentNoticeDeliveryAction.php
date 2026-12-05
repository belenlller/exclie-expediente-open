<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\DTOs\RecordSecurityIncidentNoticeDeliveryDTO;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentEvent;
use App\Models\SecurityIncidentNotice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Registra, una sola vez, que una persona envió el aviso: cuándo, por qué medio, a cuántos y la razón. */
final class RecordSecurityIncidentNoticeDeliveryAction
{
    public function execute(User $user, SecurityIncident $incident, SecurityIncidentNotice $notice, RecordSecurityIncidentNoticeDeliveryDTO $dto): SecurityIncidentNotice
    {
        return DB::transaction(function () use ($user, $incident, $notice, $dto) {
            $notice = SecurityIncidentNotice::query()->lockForUpdate()->findOrFail($notice->id);
            if ($notice->isSent()) {
                throw ValidationException::withMessages(['channel' => 'El envío de este aviso ya quedó registrado.']);
            }
            if ($dto->sentAt->lt($notice->created_at->copy()->startOfMinute())) {
                throw ValidationException::withMessages(['sent_at' => 'El aviso no pudo enviarse antes de generarse.']);
            }

            $notice->update([
                'sent_at' => $dto->sentAt,
                'sent_channel' => $dto->channel,
                'sent_recipients_count' => $dto->recipientsCount,
                'sent_note' => $dto->note,
                'sent_recorded_by' => $user->id,
                'sent_recorded_at' => now(),
            ]);

            SecurityIncidentEvent::record($incident, 'notice_sent', $user, [
                'notice' => [null, $notice->uuid],
                'sent_at' => [null, $dto->sentAt->format('Y-m-d H:i:s')],
                'sent_channel' => [null, $dto->channel],
                'sent_recipients_count' => [null, $dto->recipientsCount],
            ], $dto->note);

            return $notice->fresh();
        }, attempts: 3);
    }
}

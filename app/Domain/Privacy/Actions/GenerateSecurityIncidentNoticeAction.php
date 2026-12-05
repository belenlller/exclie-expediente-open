<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\DTOs\GenerateSecurityIncidentNoticeDTO;
use App\Domain\Privacy\Services\SecurityIncidentNoticeComposer;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentEvent;
use App\Models\SecurityIncidentNotice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Genera el texto de un aviso y deja constancia de a quién va y a quién le corresponde enviarlo. No envía correos ni
 * mensajes: el envío lo decide y lo hace una persona, que después lo registra (RecordSecurityIncidentNoticeDeliveryAction).
 */
final class GenerateSecurityIncidentNoticeAction
{
    public function __construct(private SecurityIncidentNoticeComposer $composer) {}

    public function execute(User $user, SecurityIncident $incident, GenerateSecurityIncidentNoticeDTO $dto): SecurityIncidentNotice
    {
        return DB::transaction(function () use ($user, $incident, $dto) {
            $establishment = $dto->organizationId
                ? $incident->establishments()->where('organization_id', $dto->organizationId)->firstOrFail()
                : null;
            $composed = $this->composer->compose($incident, $dto->audience, $establishment, $dto->contact);

            $notice = SecurityIncidentNotice::create([
                'uuid' => (string) Str::uuid(),
                'security_incident_id' => $incident->id,
                'audience' => $dto->audience,
                'organization_id' => $establishment?->organization_id,
                'sender_party' => $composed['sender_party'],
                'recipient_label' => $composed['recipient_label'],
                'contact' => $dto->contact,
                'body' => $composed['body'],
                'body_sha256' => hash('sha256', $composed['body']),
                'template_sha256' => $composed['template_sha256'],
                'generated_by_user_id' => $user->id,
            ]);

            SecurityIncidentEvent::record($incident, 'notice_generated', $user, [
                'notice' => [null, $notice->uuid],
                'audience' => [null, $notice->audience],
                'recipient_label' => [null, $notice->recipient_label],
                'sender_party' => [null, $notice->sender_party],
            ]);

            return $notice;
        }, attempts: 3);
    }
}

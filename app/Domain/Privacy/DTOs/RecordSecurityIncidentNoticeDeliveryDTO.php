<?php

namespace App\Domain\Privacy\DTOs;

use App\Http\Requests\Privacy\RecordSecurityIncidentNoticeDeliveryRequest;
use Carbon\Carbon;

final readonly class RecordSecurityIncidentNoticeDeliveryDTO
{
    public function __construct(public Carbon $sentAt, public string $channel, public ?int $recipientsCount, public string $note) {}

    public static function fromRequest(RecordSecurityIncidentNoticeDeliveryRequest $request): self
    {
        $count = $request->input('recipients_count');

        return new self(
            RecordSecurityIncidentNoticeDeliveryRequest::parseLocal($request->input('sent_at')),
            (string) $request->input('channel'),
            $count === null || $count === '' ? null : (int) $count,
            trim((string) $request->input('note')),
        );
    }
}

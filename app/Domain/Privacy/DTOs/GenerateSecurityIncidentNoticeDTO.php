<?php

namespace App\Domain\Privacy\DTOs;

use App\Http\Requests\Privacy\GenerateSecurityIncidentNoticeRequest;

final readonly class GenerateSecurityIncidentNoticeDTO
{
    public function __construct(public string $audience, public ?int $organizationId, public string $contact) {}

    public static function fromRequest(GenerateSecurityIncidentNoticeRequest $request): self
    {
        $org = $request->input('organization_id');

        return new self(
            (string) $request->input('audience'),
            $org === null || $org === '' ? null : (int) $org,
            trim((string) $request->input('contact')),
        );
    }
}

<?php

namespace App\Domain\Privacy\DTOs;

use App\Http\Requests\Privacy\UpdatePatientConsentRequest;

final readonly class UpdatePatientConsentDTO
{
    public function __construct(
        public string $purpose,
        public string $status,
        public string $channel,
        public ?string $ip,
        public ?string $userAgent,
    ) {}

    public static function fromRequest(UpdatePatientConsentRequest $request): self
    {
        return new self(
            (string) $request->input('purpose'),
            (string) $request->input('status'),
            'portal',
            $request->ip(),
            mb_substr((string) $request->userAgent(), 0, 255) ?: null,
        );
    }
}

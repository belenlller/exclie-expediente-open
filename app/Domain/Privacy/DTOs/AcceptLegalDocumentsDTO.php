<?php

namespace App\Domain\Privacy\DTOs;

use App\Http\Requests\Privacy\AcceptLegalDocumentsRequest;

final readonly class AcceptLegalDocumentsDTO
{
    /** @param list<int> $documentIds */
    public function __construct(
        public array $documentIds,
        public string $channel,
        public ?string $ip,
        public ?string $userAgent,
    ) {}

    public static function fromRequest(AcceptLegalDocumentsRequest $request): self
    {
        return new self(
            array_map('intval', (array) $request->input('documents')),
            'portal',
            $request->ip(),
            mb_substr((string) $request->userAgent(), 0, 255) ?: null,
        );
    }
}

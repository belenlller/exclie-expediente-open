<?php

namespace App\Domain\Privacy\DTOs;

use App\Http\Requests\Privacy\RespondArcoRequestRequest;

final readonly class RespondArcoRequestDTO
{
    /** @param 'respond'|'extend'|'complete' $action */
    public function __construct(
        public string $action,
        public ?string $resolution,
        public string $text,
        public ?string $ip,
    ) {}

    public static function fromRequest(RespondArcoRequestRequest $request): self
    {
        return new self(
            (string) $request->input('action'),
            $request->input('resolution'),
            trim((string) $request->input('text')),
            $request->ip(),
        );
    }
}

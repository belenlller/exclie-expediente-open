<?php

namespace App\Domain\Privacy\DTOs;

use App\Http\Requests\Privacy\DecideSecurityIncidentSignificanceRequest;

final readonly class DecideSecurityIncidentSignificanceDTO
{
    /** @param  list<string>  $factors */
    public function __construct(public string $significance, public array $factors, public string $reason) {}

    public static function fromRequest(DecideSecurityIncidentSignificanceRequest $request): self
    {
        return new self(
            (string) $request->input('significance'),
            array_values(array_unique((array) $request->input('factors', []))),
            trim((string) $request->input('reason')),
        );
    }
}

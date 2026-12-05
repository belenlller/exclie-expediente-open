<?php

namespace App\Domain\Privacy\DTOs;

use App\Http\Requests\Privacy\ChangeSecurityIncidentStatusRequest;

final readonly class ChangeSecurityIncidentStatusDTO
{
    public function __construct(public string $status, public ?string $note) {}

    public static function fromRequest(ChangeSecurityIncidentStatusRequest $request): self
    {
        $note = trim((string) $request->input('note'));

        return new self((string) $request->input('status'), $note === '' ? null : $note);
    }
}

<?php

namespace App\Domain\Clinical\DTOs\Dermatomes;

use App\Http\Requests\Clinical\StoreDermatomeMarkRequest;

final readonly class DermatomeMarkDTO
{
    public function __construct(
        public int $dermatomeId,
        public string $side,
        public string $color,
        public int $painLevel,
        public string $painType,
        public ?string $notes = null,
    ) {}

    public static function fromRequest(StoreDermatomeMarkRequest $request): self
    {
        return new self(
            dermatomeId: (int) $request->validated('dermatome_id'),
            side: $request->validated('side'),
            color: $request->validated('color'),
            painLevel: (int) $request->validated('pain_level'),
            painType: $request->validated('pain_type'),
            notes: $request->input('notes'),
        );
    }
}

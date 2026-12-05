<?php

declare(strict_types=1);

namespace App\Domain\Clinical\DTOs;

use App\Http\Requests\Clinical\SavePersonalDiagnosisRequest;

final readonly class SavePersonalDiagnosisDTO
{
    public function __construct(
        public int $organizationId,
        public ?string $code,
        public ?string $description,
        public ?string $mappedCie10Code,
        public ?string $mappedCie11Code,
        public bool $mappingProvided,
    ) {}

    public static function fromRequest(SavePersonalDiagnosisRequest $request, int $organizationId): self
    {
        $v = $request->validated();

        return new self(
            organizationId: $organizationId,
            code: $v['code'] ?? null,
            description: isset($v['description']) ? trim($v['description']) : null,
            mappedCie10Code: self::clean($v['mapped_cie10_code'] ?? null),
            mappedCie11Code: self::clean($v['mapped_cie11_code'] ?? null),
            mappingProvided: $request->has('mapped_cie10_code') || $request->has('mapped_cie11_code'),
        );
    }

    private static function clean(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' ? null : $code;
    }
}

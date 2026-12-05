<?php

namespace App\Domain\Clinical\DTOs;

use App\Http\Requests\Clinical\UpdateRadiologyReportRequest;

final readonly class UpdateRadiologyReportDTO
{
    public function __construct(
        public ?string $findingsText,
        public ?string $impressionText,
        public ?string $techniqueText,
        public ?string $clinicalInfo,
        public ?string $comparisonText,
    ) {}

    public static function fromRequest(UpdateRadiologyReportRequest $request): self
    {
        return new self(
            findingsText: $request->input('findings_text'),
            impressionText: $request->input('impression_text'),
            techniqueText: $request->input('technique_text'),
            clinicalInfo: $request->input('clinical_info'),
            comparisonText: $request->input('comparison_text'),
        );
    }

    public function toArray(): array
    {
        return array_filter([
            'findings_text' => $this->findingsText,
            'impression_text' => $this->impressionText,
            'technique_text' => $this->techniqueText,
            'clinical_info' => $this->clinicalInfo,
            'comparison_text' => $this->comparisonText,
        ], fn ($v) => $v !== null);
    }
}

<?php

namespace App\Domain\Privacy\DTOs;

use App\Http\Requests\Privacy\SaveSecurityIncidentRequest;
use Carbon\Carbon;

final readonly class SaveSecurityIncidentDTO
{
    /**
     * @param  list<string>  $dataCategories
     * @param  list<array{organization_id: int, affected_patients_count: ?int}>  $establishments
     */
    public function __construct(
        public string $title,
        public string $type,
        public Carbon $detectedAt,
        public ?Carbon $occurredAt,
        public string $description,
        public array $dataCategories,
        public array $establishments,
        public ?int $affectedStaffCount,
        public bool $countsAreEstimates,
        public ?string $containmentMeasures,
        public ?string $holderSummary,
        public ?string $holderRecommendations,
        public ?string $postReview,
    ) {}

    public static function fromRequest(SaveSecurityIncidentRequest $request): self
    {
        $text = fn (string $key) => ($v = trim((string) $request->input($key))) === '' ? null : $v;
        $int = fn ($v) => $v === null || $v === '' ? null : (int) $v;

        return new self(
            trim((string) $request->input('title')),
            (string) $request->input('type'),
            SaveSecurityIncidentRequest::parseLocal($request->input('detected_at')),
            SaveSecurityIncidentRequest::parseLocal($request->input('occurred_at')),
            trim((string) $request->input('description')),
            array_values(array_unique((array) $request->input('data_categories', []))),
            collect((array) $request->input('establishments', []))
                ->map(fn ($e) => ['organization_id' => (int) $e['organization_id'], 'affected_patients_count' => $int($e['affected_patients_count'] ?? null)])
                ->values()->all(),
            $int($request->input('affected_staff_count')),
            $request->boolean('counts_are_estimates', true),
            $text('containment_measures'),
            $text('holder_summary'),
            $text('holder_recommendations'),
            $text('post_review'),
        );
    }

    /** Valores de los campos editables, con las fechas en UTC como texto (para comparar y para la bitácora). */
    public function attributes(): array
    {
        return [
            'title' => $this->title,
            'type' => $this->type,
            'detected_at' => $this->detectedAt->format('Y-m-d H:i:s'),
            'occurred_at' => $this->occurredAt?->format('Y-m-d H:i:s'),
            'description' => $this->description,
            'data_categories' => $this->dataCategories,
            'affected_staff_count' => $this->affectedStaffCount,
            'counts_are_estimates' => $this->countsAreEstimates,
            'containment_measures' => $this->containmentMeasures,
            'holder_summary' => $this->holderSummary,
            'holder_recommendations' => $this->holderRecommendations,
            'post_review' => $this->postReview,
        ];
    }
}

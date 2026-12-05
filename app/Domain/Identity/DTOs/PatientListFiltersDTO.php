<?php

namespace App\Domain\Identity\DTOs;

use Illuminate\Foundation\Http\FormRequest;

/** Lo que pide la lista de pacientes: término de la barra superior, filtros de la lista y página. */
final readonly class PatientListFiltersDTO
{
    public const SEXES = ['M', 'F'];

    /** pediatric: menos de 18 años; adult: de 18 a 64; senior: 65 o más. */
    public const AGE_GROUPS = ['pediatric', 'adult', 'senior'];

    public function __construct(
        public string $search,
        public ?string $sex,
        public ?string $ageGroup,
        public int $page,
    ) {}

    public static function fromRequest(FormRequest $request): self
    {
        return new self(
            (string) ($request->validated('search') ?? ''),
            $request->validated('sex'),
            $request->validated('age_group'),
            (int) ($request->validated('page') ?? 1),
        );
    }

    public function hasFilters(): bool
    {
        return $this->sex !== null || $this->ageGroup !== null;
    }

    /** Sin término ni filtros la lista muestra «Pacientes del día» (citas de hoy y prospectos). */
    public function isDayMode(): bool
    {
        return $this->search === '' && ! $this->hasFilters();
    }
}

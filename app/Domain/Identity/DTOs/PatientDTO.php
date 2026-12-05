<?php

namespace App\Domain\Identity\DTOs;

use Illuminate\Foundation\Http\FormRequest;

final readonly class PatientDTO
{
    /**
     * @param  array<string, mixed>  $attributes  Validated patient attributes (no file fields)
     */
    public function __construct(
        private array $attributes,
    ) {}

    public static function fromRequest(FormRequest $request): self
    {
        $validated = $request->validated();
        unset($validated['profile_photo']);

        return new self($validated);
    }

    public function curp(): ?string
    {
        return $this->attributes['curp'] ?? null;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    public function toPatientAttributes(): array
    {
        return $this->attributes;
    }
}

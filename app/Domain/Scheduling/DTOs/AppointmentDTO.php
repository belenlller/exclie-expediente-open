<?php

namespace App\Domain\Scheduling\DTOs;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

final readonly class AppointmentDTO
{
    public function __construct(private array $attributes) {}

    public static function fromRequest(FormRequest $request): self
    {
        $validated = $request->validated();

        if (isset($validated['start'])) {
            $validated['start'] = Carbon::parse($validated['start'])->utc()->format('Y-m-d H:i:s');
        }
        if (isset($validated['end'])) {
            $validated['end'] = Carbon::parse($validated['end'])->utc()->format('Y-m-d H:i:s');
        }

        return new self($validated);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->attributes);
    }

    public function toArray(): array
    {
        return $this->attributes;
    }
}

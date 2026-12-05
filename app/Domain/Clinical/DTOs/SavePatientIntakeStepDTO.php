<?php

declare(strict_types=1);

namespace App\Domain\Clinical\DTOs;

use App\Http\Requests\PatientPortal\SavePatientIntakeStepRequest;
use App\Models\User;

/** Un paso del cuestionario de entrada, ya validado. */
final readonly class SavePatientIntakeStepDTO
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public User $user,
        public string $step,
        public array $data,
    ) {}

    public static function fromRequest(SavePatientIntakeStepRequest $request): self
    {
        return new self(
            user: $request->user(),
            step: (string) $request->route('step'),
            data: $request->validated(),
        );
    }
}

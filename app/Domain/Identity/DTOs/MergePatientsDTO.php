<?php

namespace App\Domain\Identity\DTOs;

use Illuminate\Foundation\Http\FormRequest;

/** Fusión de un expediente duplicado pedida desde el expediente: el de la página, el otro y cuál se conserva. */
final readonly class MergePatientsDTO
{
    public function __construct(
        public int $patientId,
        public int $otherId,
        public ?int $keepId,
    ) {}

    public static function fromRequest(FormRequest $request): self
    {
        $keep = $request->validated('keep');

        return new self((int) $request->route('patient')->id, (int) $request->validated('other'), $keep !== null ? (int) $keep : null);
    }
}

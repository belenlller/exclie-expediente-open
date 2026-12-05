<?php

namespace App\Domain\Clinical\DTOs;

use Illuminate\Http\UploadedFile;

final readonly class StoreBiosignalDTO
{
    public function __construct(
        public int $patientId,
        public int $organizationId,
        public int $uploadedBy,
        public UploadedFile $file,
        public string $fileType,
        public ?string $specialty,
        public string $originalFilename,
    ) {}

    public static function fromRequest(\Illuminate\Foundation\Http\FormRequest $request, int $patientId): self
    {
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());

        return new self(
            patientId: $patientId,
            organizationId: $request->user()->current_organization_id,
            uploadedBy: $request->user()->id,
            file: $file,
            fileType: $extension,
            // NULL = auto-detectar (el job resuelve por canales); string = explícita.
            specialty: $request->input('specialty') ?: null,
            originalFilename: $file->getClientOriginalName(),
        );
    }
}

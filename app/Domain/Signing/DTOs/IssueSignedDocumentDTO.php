<?php

namespace App\Domain\Signing\DTOs;

use Illuminate\Foundation\Http\FormRequest;

/** Petición de emitir un documento firmado: el tipo y lo que capturó el médico (texto libre del informe, etc.). */
final readonly class IssueSignedDocumentDTO
{
    public function __construct(
        public string $type,
        public array $input,
    ) {}

    public static function fromRequest(FormRequest $request, string $type): self
    {
        return new self($type, $request->validated());
    }
}

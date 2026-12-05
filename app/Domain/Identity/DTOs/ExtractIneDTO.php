<?php

declare(strict_types=1);

namespace App\Domain\Identity\DTOs;

use App\Http\Requests\Identity\ExtractIneRequest;

final readonly class ExtractIneDTO
{
    public function __construct(
        /** Imagen del documento en base64 — solo en memoria, nunca persistida. */
        public string $imageBase64,
        public string $imageMime,
    ) {}

    public static function fromRequest(ExtractIneRequest $request): self
    {
        $file = $request->file('photo');

        return new self(
            imageBase64: base64_encode((string) file_get_contents($file->getRealPath())),
            imageMime: $file->getMimeType() ?: $file->getClientMimeType(),
        );
    }
}

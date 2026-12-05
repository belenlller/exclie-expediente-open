<?php

namespace App\Domain\Signing\DTOs;

use App\Http\Requests\Signing\UploadSigningCertificateRequest;

final readonly class UploadSigningCertificateDTO
{
    public function __construct(
        public string $cerBytes,
        public string $keyBytes,
        public string $password,
        public ?string $ip,
    ) {}

    public static function fromRequest(UploadSigningCertificateRequest $request): self
    {
        return new self(
            (string) file_get_contents($request->file('cer')->getRealPath()),
            (string) file_get_contents($request->file('key')->getRealPath()),
            (string) $request->input('password'),
            $request->ip(),
        );
    }
}

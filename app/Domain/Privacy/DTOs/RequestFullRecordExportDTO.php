<?php

namespace App\Domain\Privacy\DTOs;

use App\Http\Requests\Privacy\StoreFullRecordExportRequest;

/**
 * Lo que manda el médico al pedir su copia. La contraseña solo viaja en memoria hasta PackagePassword (caché cifrada);
 * no se imprime en volcados ni en trazas.
 */
final readonly class RequestFullRecordExportDTO
{
    public function __construct(
        #[\SensitiveParameter] public string $password,
        public ?string $ip,
        public ?string $userAgent,
        public int $part = 1,
    ) {}

    public static function fromRequest(StoreFullRecordExportRequest $request): self
    {
        return new self(
            (string) $request->validated('password'),
            $request->ip(),
            $request->userAgent() !== null ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            max(1, (int) ($request->validated('parte') ?? 1)),
        );
    }

    public function __debugInfo(): array
    {
        return ['password' => '[oculta]', 'ip' => $this->ip, 'userAgent' => $this->userAgent, 'part' => $this->part];
    }
}

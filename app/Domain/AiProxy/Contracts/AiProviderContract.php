<?php

declare(strict_types=1);

namespace App\Domain\AiProxy\Contracts;

use App\Domain\AiProxy\DTOs\AiRequestDTO;
use App\Domain\AiProxy\DTOs\AiResponseDTO;
use Generator;

interface AiProviderContract
{
    /**
     * Enviar una petición sincrónica al proveedor de IA.
     */
    public function complete(AiRequestDTO $request): AiResponseDTO;

    /**
     * Enviar una petición con streaming (SSE).
     * Yield chunks de texto. Al finalizar, retorna AiResponseDTO con usage total.
     *
     * @return Generator<int, string, void, AiResponseDTO>
     */
    public function stream(AiRequestDTO $request): Generator;

    /**
     * Nombre del proveedor para logging.
     */
    public function providerSlug(): string;

    /**
     * Verificar que las credenciales y la conexión al proveedor funcionan.
     */
    public function healthCheck(): bool;
}

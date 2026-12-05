<?php

declare(strict_types=1);

namespace App\Domain\AiProxy\Exceptions;

use Exception;

final class AiProviderException extends Exception
{
    public function __construct(string $message = 'Error del proveedor de IA', ?\Throwable $previous = null)
    {
        parent::__construct($message, 503, $previous);
    }
}

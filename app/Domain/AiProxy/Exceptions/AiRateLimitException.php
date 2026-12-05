<?php

declare(strict_types=1);

namespace App\Domain\AiProxy\Exceptions;

use Exception;

final class AiRateLimitException extends Exception
{
    public function __construct(string $message = 'Límite de peticiones alcanzado', ?\Throwable $previous = null)
    {
        parent::__construct($message, 429, $previous);
    }
}

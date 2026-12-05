<?php

declare(strict_types=1);

namespace App\Domain\AiProxy\Exceptions;

use Exception;

final class InsufficientCreditsException extends Exception
{
    public function __construct(string $message = 'Créditos insuficientes', ?\Throwable $previous = null)
    {
        parent::__construct($message, 402, $previous);
    }
}

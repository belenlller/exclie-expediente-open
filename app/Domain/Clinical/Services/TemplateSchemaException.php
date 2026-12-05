<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use RuntimeException;

class TemplateSchemaException extends RuntimeException
{
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Template no cumple el schema v1: ' . json_encode($errors, JSON_UNESCAPED_UNICODE));
    }
}

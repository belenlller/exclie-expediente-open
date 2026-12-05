<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

final readonly class TemplateValidationResult
{
    public function __construct(
        public bool $valid,
        public array $errors,
    ) {}
}

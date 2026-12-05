<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use RuntimeException;

class TemplateSchemaValidator
{
    private const SCHEMA_PATH = __DIR__ . '/../Templates/template_schema.v1.json';

    private Validator $validator;
    private object $schema;

    public function __construct()
    {
        $this->validator = new Validator();
        $raw = file_get_contents(self::SCHEMA_PATH);

        if ($raw === false) {
            throw new RuntimeException('No se pudo leer template_schema.v1.json');
        }

        $decoded = json_decode($raw);

        if (! is_object($decoded)) {
            throw new RuntimeException('template_schema.v1.json no es JSON object válido');
        }

        $this->schema = $decoded;
    }

    public function validate(array $template): TemplateValidationResult
    {
        $data = json_decode(json_encode($template));
        $result = $this->validator->validate($data, $this->schema);

        if ($result->isValid()) {
            return new TemplateValidationResult(true, []);
        }

        $errors = (new ErrorFormatter())->format($result->error());

        return new TemplateValidationResult(false, $errors);
    }

    public function validateOrFail(array $template): void
    {
        $result = $this->validate($template);

        if (! $result->valid) {
            throw new TemplateSchemaException($result->errors);
        }
    }
}

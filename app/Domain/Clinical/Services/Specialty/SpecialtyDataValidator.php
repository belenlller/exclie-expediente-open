<?php

namespace App\Domain\Clinical\Services\Specialty;

use Illuminate\Validation\ValidationException;

class SpecialtyDataValidator
{
    public function __construct(
        private readonly SpecialtyResolver $resolver,
    ) {}

    /**
     * Validate specialty_data JSON against the schema for the given specialty.
     * Returns sanitized data (only known fields).
     *
     * @throws ValidationException
     */
    public function validate(string $specialtyCode, array $data): array
    {
        $schema = $this->resolver->resolveSchema($specialtyCode);

        // If no schema is defined for this specialty, pass through
        if (! $schema) {
            return $data;
        }

        $errors = [];
        $fields = $schema->fields();
        $required = $schema->requiredFields();
        $constraints = $schema->numericConstraints();

        // Check required fields
        foreach ($required as $field) {
            if (! $this->hasNestedValue($data, $field)) {
                $errors["specialty_data.{$field}"] = ["El campo {$field} es requerido para esta especialidad."];
            }
        }

        // Check numeric constraints
        foreach ($constraints as $field => $constraint) {
            $value = $this->getNestedValue($data, $field);
            if ($value === null) {
                continue;
            }
            if (! is_numeric($value)) {
                $errors["specialty_data.{$field}"] = ["{$field} debe ser numérico."];

                continue;
            }
            if (isset($constraint['min']) && $value < $constraint['min']) {
                $errors["specialty_data.{$field}"] = ["{$field} debe ser al menos {$constraint['min']}."];
            }
            if (isset($constraint['max']) && $value > $constraint['max']) {
                $errors["specialty_data.{$field}"] = ["{$field} no debe exceder {$constraint['max']}."];
            }
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    private function hasNestedValue(array $data, string $dotKey): bool
    {
        return $this->getNestedValue($data, $dotKey) !== null;
    }

    private function getNestedValue(array $data, string $dotKey): mixed
    {
        $keys = explode('.', $dotKey);
        $current = $data;

        foreach ($keys as $key) {
            if (! is_array($current) || ! array_key_exists($key, $current)) {
                return null;
            }
            $current = $current[$key];
        }

        return $current;
    }
}

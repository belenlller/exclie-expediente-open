<?php

namespace App\Domain\Specialties\SpecialtySchemas;

abstract class BaseSchema
{
    /**
     * All known fields for this specialty (dot-notation keys).
     *
     * @return string[]
     */
    abstract public function fields(): array;

    /**
     * Required fields (dot-notation keys).
     *
     * @return string[]
     */
    abstract public function requiredFields(): array;

    /**
     * Numeric constraints: key => ['min' => x, 'max' => y].
     *
     * @return array<string, array{min?: float, max?: float}>
     */
    public function numericConstraints(): array
    {
        return [];
    }

    /**
     * Derived fields that should be calculated (not user-entered).
     *
     * @return string[]
     */
    public function derivedFields(): array
    {
        return [];
    }
}

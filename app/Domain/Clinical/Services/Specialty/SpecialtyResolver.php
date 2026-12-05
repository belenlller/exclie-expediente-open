<?php

namespace App\Domain\Clinical\Services\Specialty;

use App\Domain\Specialties\SpecialtySchemas\BaseSchema;
use App\Domain\Specialties\SpecialtySchemas\GyneObSchema;
use App\Domain\Specialties\SpecialtySchemas\ImCardioSchema;
use App\Domain\Specialties\SpecialtySchemas\PediatricsSchema;
use App\Models\Specialty;
use App\Models\User;

class SpecialtyResolver
{
    /**
     * Map specialty codes to their schema classes.
     */
    private static array $schemaMap = [
        'im_cardio' => ImCardioSchema::class,
        'gyn_ob' => GyneObSchema::class,
        'peds' => PediatricsSchema::class,
    ];

    /**
     * Resolve the schema for a given specialty code.
     */
    public function resolveSchema(string $code): ?BaseSchema
    {
        $class = self::$schemaMap[$code] ?? null;

        return $class ? new $class : null;
    }

    /**
     * Check if a user can use a specific specialty.
     */
    public function userCanUseSpecialty(User $user, string $code): bool
    {
        // Super Admins can use any specialty
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        return $user->hasSpecialty($code);
    }

    /**
     * Get all specialty codes from the database.
     */
    public function allCodes(): array
    {
        return Specialty::pluck('code')->toArray();
    }

    /**
     * Get catalog for frontend.
     */
    public function catalog(): array
    {
        return Specialty::orderBy('sort_order')
            ->get(['id', 'code', 'name', 'has_visual_module', 'is_enabled_default'])
            ->toArray();
    }
}

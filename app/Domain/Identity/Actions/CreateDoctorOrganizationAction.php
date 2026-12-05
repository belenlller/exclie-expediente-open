<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cada médico que se registra solo recibe SU PROPIA organización (consultorio).
 * Sustituye al `organization_id = 1` hardcodeado del alta (H-005): la org 1 es
 * una clínica real con cientos de miles de pacientes y nadie debe caer ahí por
 * registrarse.
 */
final class CreateDoctorOrganizationAction
{
    public function execute(User $user): Organization
    {
        return DB::transaction(function () use ($user) {
            $displayName = trim((string) $user->name) ?: 'Médico';

            $org = Organization::create([
                'kind' => Organization::KIND_CLINIC,
                'name' => Str::limit('Consultorio '.$displayName, 150, ''),
                'slug' => $this->uniqueSlug('consultorio-'.Str::slug($displayName)),
                'status' => 'active',
            ]);

            $user->organizations()->syncWithoutDetaching([$org->id => ['role' => 'member']]);
            $user->forceFill(['current_organization_id' => $org->id])->save();

            return $org;
        }, attempts: 3);
    }

    private function uniqueSlug(string $base): string
    {
        $base = Str::limit(trim($base, '-') ?: 'consultorio', 140, '');

        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (Organization::where('slug', $slug)->exists());

        return $slug;
    }
}

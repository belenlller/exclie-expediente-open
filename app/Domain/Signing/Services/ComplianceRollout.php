<?php

namespace App\Domain\Signing\Services;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Despliegue gradual del programa Cumplimiento 2026: Super Admin, médicos creados desde la fecha de corte
 * (sin legacy_id) o activados a mano con ux_overrides.compliance_2026. Los médicos actuales no cambian.
 */
final class ComplianceRollout
{
    public static function enabledFor(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->hasRole('Super Admin')) {
            return true;
        }
        $override = $user->customization?->ux_overrides['compliance_2026'] ?? null;
        if ($override !== null) {
            return (bool) $override;
        }

        return $user->hasRole('Médico')
            && empty($user->legacy_id)
            && $user->created_at
            && $user->created_at->greaterThanOrEqualTo(Carbon::parse(config('signing.rollout_cutoff')));
    }
}

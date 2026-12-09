<?php

declare(strict_types=1);

namespace App\Domain\Identity\Services;

use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * A dónde mandar a un usuario recién autenticado o recién registrado, según su
 * perfil. El médico va al tablero (u onboarding si no lo terminó); el paciente
 * va a su portal (o a su cuestionario de entrada si aún no tiene expediente).
 */
final class PostLoginRedirector
{
    public function redirect(User $user): RedirectResponse
    {
        if ($user->isPatientOnly()) {
            return $user->needsSelfIntakeRecord()
                ? redirect()->route('v2.portal.intake')
                : redirect()->route('v2.portal.index');
        }

        if (! $user->is_onboarding_complete && ! $user->skipsDoctorOnboarding()) {
            return redirect()->route('v2.onboarding.index');
        }

        return redirect()->intended(route('v2.dashboard', absolute: false));
    }
}

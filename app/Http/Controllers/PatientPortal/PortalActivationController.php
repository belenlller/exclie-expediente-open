<?php

namespace App\Http\Controllers\PatientPortal;

use App\Http\Controllers\Controller;
use App\Http\Requests\PatientPortal\ActivatePortalRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Activación del portal del paciente con enlace de un solo uso (2026-10-19). Reemplaza la contraseña temporal
 * que viajaba en claro por WhatsApp: el enlace va firmado, caduca (config auth.passwords.patient_activation) y el
 * token se consume al crear la contraseña.
 */
class PortalActivationController extends Controller
{
    public const BROKER = 'patient_activation';

    public function show(User $user, string $token): Response
    {
        return Inertia::render('V2/Auth/FirstPasswordChange', [
            'user_email' => $user->email,
            'submit_url' => request()->fullUrl(),
            'activation' => true,
        ]);
    }

    public function store(ActivatePortalRequest $request, User $user, string $token): RedirectResponse
    {
        $status = Password::broker(self::BROKER)->reset(
            [
                'email' => $user->email,
                'token' => $token,
                'password' => $request->validated('password'),
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            function (User $u, string $password) {
                $u->forceFill(['password' => Hash::make($password), 'password_changed_at' => now()])->save();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['password' => 'El enlace ya se usó o caducó. Pide a tu médico uno nuevo.']);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('v2.portal.index')->with('success', 'Tu portal está activo. Bienvenido.');
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
            'password_changed_at' => now(),
        ]);

        return back();
    }

    /**
     * Página de cambio de contraseña forzado para pacientes en su primer login.
     */
    public function showFirstChange(Request $request): Response
    {
        return Inertia::render('V2/Auth/FirstPasswordChange', [
            'user_email' => $request->user()?->email,
        ]);
    }

    /**
     * Actualizar la contraseña inicial. NO requiere current_password porque
     * la temporal vino del médico vía WhatsApp y queremos forzar el cambio.
     */
    public function updateFirstChange(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $user = $request->user();
        $user->update([
            'password' => Hash::make($validated['password']),
            'password_changed_at' => now(),
        ]);

        return redirect()->route('v2.portal.index')
            ->with('success', 'Contraseña actualizada. Bienvenido a tu portal.');
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Actions\RegisterUserAction;
use App\Domain\Identity\DTOs\RegisterUserDTO;
use App\Domain\Identity\Services\PostLoginRedirector;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterUserRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Pantalla de registro: primero "Soy médico" / "Soy paciente".
     * Acepta ?perfil=medico|paciente para que la landing enlace directo.
     */
    public function create(Request $request): Response
    {
        $perfil = $request->query('perfil');

        return Inertia::render('V2/Auth/Register', [
            'perfil' => in_array($perfil, ['medico', 'paciente'], true) ? $perfil : null,
        ]);
    }

    /**
     * Alta con correo y contraseña. El perfil y el aviso de privacidad son
     * obligatorios; la cuenta nunca cae en la organización 1 (H-005).
     */
    public function store(RegisterUserRequest $request, RegisterUserAction $register, PostLoginRedirector $redirector): RedirectResponse
    {
        $user = $register->execute(RegisterUserDTO::fromRequest($request));

        Auth::login($user);
        $request->session()->regenerate();

        return $redirector->redirect($user);
    }
}

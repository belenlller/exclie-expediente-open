<?php

declare(strict_types=1);

namespace App\Domain\Identity\DTOs;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Alta self-service de una cuenta (médico o paciente), por contraseña o por
 * Google. El perfil se elige ANTES de crear la cuenta (H-005).
 */
final readonly class RegisterUserDTO
{
    public function __construct(
        public string $accountType,
        public string $name,
        public string $email,
        public ?string $password,
        public string $registeredVia,
        public ?string $ip,
        public ?string $googleId = null,
        public ?string $avatar = null,
        public bool $emailVerified = false,
    ) {}

    /** Registro con correo y contraseña (formulario /register). */
    public static function fromRequest(Request $request): self
    {
        return new self(
            accountType: self::normalizeProfile((string) $request->input('perfil')),
            name: trim((string) $request->input('name')),
            email: mb_strtolower(trim((string) $request->input('email'))),
            password: (string) $request->input('password'),
            registeredVia: 'password',
            ip: $request->ip(),
        );
    }

    /**
     * Registro con Google: el perfil de Google quedó guardado en sesión en el
     * callback; el usuario solo eligió perfil y aceptó el aviso de privacidad.
     *
     * @param  array{google_id:string,email:string,name:?string,avatar:?string,email_verified:bool}  $pending
     */
    public static function fromGooglePending(Request $request, array $pending): self
    {
        return new self(
            accountType: self::normalizeProfile((string) $request->input('perfil')),
            name: trim((string) ($pending['name'] ?? '')) ?: (string) strstr($pending['email'], '@', true),
            email: mb_strtolower(trim($pending['email'])),
            password: null,
            registeredVia: 'google',
            ip: $request->ip(),
            googleId: $pending['google_id'],
            avatar: $pending['avatar'] ?? null,
            emailVerified: (bool) ($pending['email_verified'] ?? false),
        );
    }

    /** 'medico'/'paciente' (UI en español) → constantes de User. */
    public static function normalizeProfile(string $profile): string
    {
        return match (mb_strtolower(trim($profile))) {
            'medico', 'médico', 'doctor' => User::ACCOUNT_DOCTOR,
            'paciente', 'patient' => User::ACCOUNT_PATIENT,
            default => '',
        };
    }

    public function isDoctor(): bool
    {
        return $this->accountType === User::ACCOUNT_DOCTOR;
    }
}

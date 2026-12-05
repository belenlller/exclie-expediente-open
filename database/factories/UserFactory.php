<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Por defecto el usuario de prueba ya terminó el onboarding: si no,
            // EnsureOnboardingIsComplete redirige todo a /v2/onboarding (302).
            // Para probar el flujo de onboarding usar ->onboardingIncomplete().
            'is_onboarding_complete' => true,
            // La columna `users.is_active` vale false por defecto en BD y
            // EnsureUserIsActive expulsa a los inactivos: un usuario de
            // prueba "normal" está activo.
            'is_active' => true,
            // Pacientes sin password_changed_at son forzados a cambiarla
            // (EnsurePasswordChanged). Usar ->mustChangePassword() para probarlo.
            'password_changed_at' => now(),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Contraseña temporal: el paciente debe cambiarla al entrar.
     */
    public function mustChangePassword(): static
    {
        return $this->state(fn (array $attributes) => [
            'password_changed_at' => null,
        ]);
    }

    /**
     * Cuenta desactivada (EnsureUserIsActive la expulsa).
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Usuario que aún no completa el onboarding (el middleware lo redirige).
     */
    public function onboardingIncomplete(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_onboarding_complete' => false,
        ]);
    }
}

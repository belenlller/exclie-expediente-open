<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Billing\Services\AiCreditService;
use App\Domain\Identity\DTOs\RegisterUserDTO;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Alta self-service separada por perfil (H-005, 2026-10-02):
 *
 * - Médico: rol Médico, organización propia nueva, fila `doctors`,
 *   `current_organization_id`; entra al onboarding de médico que ya existía.
 * - Paciente: rol Paciente, organización PERSONAL aislada (kind=patient_personal)
 *   de la que NO es miembro (así el gate access-clinical nunca le abre el
 *   entorno clínico). Su expediente (`patients`) se crea en el primer paso del
 *   cuestionario de entrada, porque `patients.sex` es obligatorio y no lo
 *   sabemos al registrarse. Ningún médico lo ve hasta que él lo comparta o un
 *   médico lo invite.
 *
 * Nunca usa la organización 1.
 */
final class RegisterUserAction
{
    public function __construct(
        private readonly CreateDoctorOrganizationAction $createDoctorOrganization,
        private readonly AiCreditService $credits,
    ) {}

    public function execute(RegisterUserDTO $dto): User
    {
        $user = DB::transaction(function () use ($dto) {
            $user = $this->createUser($dto);

            if ($dto->isDoctor()) {
                $this->provisionDoctor($user);
            } else {
                $this->provisionPatient($user);
            }

            DB::afterCommit(fn () => event(new Registered($user)));

            return $user;
        }, attempts: 3);

        // Billetera de IA: fuera de la transacción (no crítica para el alta).
        try {
            $dto->isDoctor()
                ? $this->credits->ensureWalletExists($user)
                : $this->credits->grantPatientInitialCredits($user);
        } catch (\Throwable $e) {
            Log::warning('Registro: no se pudo crear la billetera de IA', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }

        Log::info('Alta self-service', [
            'user_id' => $user->id,
            'account_type' => $dto->accountType,
            'via' => $dto->registeredVia,
            'organization_id' => $user->current_organization_id,
        ]);

        return $user->fresh();
    }

    private function createUser(RegisterUserDTO $dto): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $dto->name,
            'email' => $dto->email,
            // Google: contraseña aleatoria no usable (el usuario puede fijar una
            // después con "¿Olvidaste tu contraseña?").
            'password' => Hash::make($dto->password ?? Str::random(48)),
            // El paciente que se registra solo eligió su contraseña: no aplica
            // el cambio forzado de contraseña temporal (EnsurePasswordChanged).
            'password_changed_at' => now(),
            'email_verified_at' => $dto->emailVerified ? now() : null,
            'is_active' => true,
            // El onboarding de médico solo aplica al médico; el del paciente es
            // el cuestionario de entrada (patients.intake_completed_at).
            'is_onboarding_complete' => ! $dto->isDoctor(),
            'account_type' => $dto->accountType,
            'registered_via' => $dto->registeredVia,
            'privacy_accepted_at' => now(),
            'privacy_accepted_ip' => $dto->ip,
            'google_id' => $dto->googleId,
            'google_email' => $dto->googleId ? $dto->email : null,
            'avatar' => $dto->avatar,
        ])->save();

        return $user;
    }

    private function provisionDoctor(User $user): void
    {
        $org = $this->createDoctorOrganization->execute($user);

        $user->assignRole(Role::findOrCreate('Médico', 'web'));

        [$first, $paternal, $maternal] = $this->splitName((string) $user->name);

        Doctor::create([
            'user_id' => $user->id,
            'organization_id' => $org->id,
            'first_name' => $first,
            'paternal_last_name' => $paternal,
            'maternal_last_name' => $maternal,
            'email' => $user->email,
        ]);
    }

    private function provisionPatient(User $user): void
    {
        // Nombre sin PHI: la organización personal se identifica por el id.
        $org = Organization::create([
            'kind' => Organization::KIND_PATIENT_PERSONAL,
            'name' => 'Expediente personal #'.$user->id,
            'slug' => 'personal-'.$user->id.'-'.Str::lower(Str::random(6)),
            'status' => 'active',
        ]);

        // A propósito SIN fila en organization_user: el paciente no es
        // "miembro" de nada clínico.
        $user->forceFill(['current_organization_id' => $org->id])->save();

        $user->assignRole(Role::findOrCreate('Paciente', 'web'));
    }

    /** @return array{0:string,1:string,2:?string} */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return [
            $parts[0] ?? '',
            $parts[1] ?? '',
            isset($parts[2]) ? implode(' ', array_slice($parts, 2)) : null,
        ];
    }
}

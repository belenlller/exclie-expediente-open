<?php

declare(strict_types=1);

namespace App\Domain\Demo\Actions;

use App\Domain\Billing\Services\AiCreditService;
use App\Models\AppointmentType;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Crea o restaura la infraestructura de la cuenta demo (idempotente,
 * patrón detect-restore-or-create de MigrateDoctorFromLegacyCommand):
 * organización aislada + user Médico + fila doctors + pivotes + wallet.
 *
 * La password se rota a un random en cada corrida: el acceso es por
 * Auth::login directo (botón "Probar demo"), nadie necesita conocerla.
 */
final class EnsureDemoTenantAction
{
    public function __construct(
        private readonly AiCreditService $creditService,
    ) {}

    public function execute(): User
    {
        return DB::transaction(function () {
            $org = Organization::query()
                ->where('slug', config('demo.org_slug'))
                ->first();

            if (! $org) {
                $org = Organization::create([
                    'name' => config('demo.org_name'),
                    'slug' => config('demo.org_slug'),
                    'status' => 'active',
                    'timezone' => config('demo.timezone'),
                ]);
            }

            $user = User::withTrashed()
                ->where('email', config('demo.user_email'))
                ->first();

            if ($user && $user->trashed()) {
                $user->restore();
            }

            if (! $user) {
                $user = new User;
            }

            $user->forceFill([
                'name' => config('demo.user_name'),
                'professional_title' => 'Dr.',
                'email' => config('demo.user_email'),
                'password' => Hash::make(Str::random(40)),
                'password_changed_at' => now(),
                'email_verified_at' => now(),
                'current_organization_id' => $org->id,
                'is_active' => true,
                'is_onboarding_complete' => true,
                'specialty' => 'Medicina General',
            ])->save();

            if (! $user->hasRole('Médico')) {
                $user->assignRole('Médico');
            }

            DB::table('organization_user')->updateOrInsert(
                ['organization_id' => $org->id, 'user_id' => $user->id],
                ['role' => 'member', 'updated_at' => now(), 'created_at' => now()],
            );

            Doctor::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'organization_id' => $org->id,
                    'first_name' => 'Demo',
                    'paternal_last_name' => 'Exclie',
                    'specialty' => 'Medicina General',
                    'email' => $user->email,
                ],
            );

            // Tipos de cita por defecto (son por user, ver DefaultAppointmentTypesSeeder)
            if (! AppointmentType::where('user_id', $user->id)->exists()) {
                AppointmentType::create(['user_id' => $user->id, 'name' => 'Consulta de primera vez', 'color' => '#17a2b8', 'duration' => 30, 'order' => 1]);
                AppointmentType::create(['user_id' => $user->id, 'name' => 'Consulta subsecuente', 'color' => '#fd7e14', 'duration' => 20, 'order' => 2]);
            }

            // Wallet demo: existe siempre, sin sobregiro (grace 0 — frena en seco)
            $this->creditService->ensureWalletExists($user);
            $this->creditService->adjustGraceLimit($user, 0.0);

            return $user->fresh();
        }, attempts: 3);
    }
}

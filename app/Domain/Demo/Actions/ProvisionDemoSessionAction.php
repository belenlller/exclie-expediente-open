<?php

declare(strict_types=1);

namespace App\Domain\Demo\Actions;

use App\Domain\Billing\Services\AiCreditService;
use App\Domain\Demo\Services\DemoScenarioBuilder;
use App\Domain\Demo\Services\DemoShowcaseEnricher;
use App\Models\AppointmentType;
use App\Models\DemoSession;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sandbox efímero: cada visitante recibe su PROPIA organización desechable con
 * el escenario demo completo. Puede usar todo el sistema —incluida la IA— y al
 * expirar se borra entero (ver DemoCleanupCommand).
 *
 * Por qué generar en vez de clonar: el escenario es pequeño y el generador ya
 * existe; clonar N tablas con remapeo de FKs sería frágil y se rompería con
 * cada migración nueva.
 */
final class ProvisionDemoSessionAction
{
    public function __construct(
        private readonly DemoScenarioBuilder $builder,
        private readonly DemoShowcaseEnricher $enricher,
        private readonly AiCreditService $creditService,
    ) {}

    public function execute(Request $request, string $role): DemoSession
    {
        if (! config('demo.enabled')) {
            throw new RuntimeException('La demo no está habilitada.');
        }

        if (! in_array($role, ['medico', 'paciente'], true)) {
            throw new RuntimeException('Rol de demo no válido.');
        }

        $session = DB::transaction(function () use ($request, $role) {
            $token = Str::lower(Str::random(10));
            $org = $this->createEphemeralOrg($token);
            $doctorUser = $this->createDoctorUser($org, $token);
            $doctor = $this->createDoctorProfile($org, $doctorUser);

            // Escenario: volumen chico a propósito (el clic debe sentirse
            // inmediato); el paciente protagonista lleva todo el showcase.
            // Se usa DemoScenarioBuilder (sin Faker) porque producción corre
            // con --no-dev y las factories no existen allí.
            $patients = $this->builder->build(
                $org, $doctorUser, $doctor,
                (int) config('demo.ephemeral.historic_patients', 8),
                (int) config('demo.ephemeral.appointments_today', 5),
            );
            $star = $patients->first() ?? $this->fallbackPatient($org, $doctorUser);
            $this->enricher->enrich($org, $doctorUser, $doctor, $star);

            // El paciente demo entra al MISMO expediente que ve el médico: así
            // el visitante compara ambos lados del mismo caso (y comprueba que
            // el portal no muestra el SOAP).
            $patientUser = $this->createPatientUser($org, $token, $star);

            $loginUser = $role === 'paciente' ? $patientUser : $doctorUser;

            return DemoSession::create([
                'role' => $role,
                'organization_id' => $org->id,
                'user_id' => $loginUser->id,
                'patient_id' => $star->id,
                'expires_at' => now()->addMinutes((int) config('demo.ephemeral.ttl_minutes', 120)),
                'ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ]);
        }, attempts: 3);

        Auth::login($session->user);
        $request->session()->regenerate();
        $request->session()->put('demo_session_id', $session->id);

        Log::info('Demo session provisioned', [
            'demo_session_id' => $session->id,
            'role' => $role,
            'org_id' => $session->organization_id,
            'ip' => $request->ip(),
        ]);

        return $session;
    }

    private function createEphemeralOrg(string $token): Organization
    {
        return Organization::create([
            'name' => 'Consultorio Demo '.Str::upper($token),
            'slug' => 'demo-'.$token,
            'status' => 'active',
            'timezone' => config('demo.timezone'),
        ]);
    }

    private function createDoctorUser(Organization $org, string $token): User
    {
        $user = new User;
        $user->forceFill([
            'name' => 'Dr. Demo Exclie',
            'professional_title' => 'Dr.',
            'email' => "demo-med-{$token}@demo.exclie.test",
            'password' => Hash::make(Str::random(40)),
            'password_changed_at' => now(),
            'email_verified_at' => now(),
            'current_organization_id' => $org->id,
            'is_active' => true,
            'is_onboarding_complete' => true,
            'specialty' => 'Medicina General',
        ])->save();

        $user->assignRole('Médico');

        DB::table('organization_user')->insert([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        AppointmentType::insert([
            ['user_id' => $user->id, 'name' => 'Consulta de primera vez', 'color' => '#17a2b8', 'duration' => 30, 'order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $user->id, 'name' => 'Consulta subsecuente', 'color' => '#fd7e14', 'duration' => 20, 'order' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Wallet con el cap POR SESIÓN y sin sobregiro: la IA en vivo funciona
        // pero no puede desangrar la cuenta si la demo se viraliza.
        $this->creditService->ensureWalletExists($user);
        $this->creditService->adjustGraceLimit($user, 0.0);
        $this->setSessionCredits($user);

        return $user->fresh();
    }

    private function createDoctorProfile(Organization $org, User $user): Doctor
    {
        return Doctor::create([
            'user_id' => $user->id,
            'organization_id' => $org->id,
            'first_name' => 'Demo',
            'paternal_last_name' => 'Exclie',
            'specialty' => 'Medicina General',
            'email' => $user->email,
        ]);
    }

    private function createPatientUser(Organization $org, string $token, Patient $patient): User
    {
        $user = new User;
        $user->forceFill([
            'name' => trim($patient->first_name.' '.$patient->paternal_last_name),
            'email' => "demo-pac-{$token}@demo.exclie.test",
            'password' => Hash::make(Str::random(40)),
            'password_changed_at' => now(),
            'email_verified_at' => now(),
            'current_organization_id' => $org->id,
            'is_active' => true,
            'is_onboarding_complete' => true,
        ])->save();

        $user->assignRole('Paciente');

        DB::table('organization_user')->insert([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // FK explícita: sin esto el portal del paciente sale vacío.
        $patient->forceFill(['user_id' => $user->id])->save();

        return $user->fresh();
    }

    private function fallbackPatient(Organization $org, User $user): Patient
    {
        return Patient::create([
            'organization_id' => $org->id,
            'created_by_user_id' => $user->id,
            'first_name' => 'Paciente',
            'paternal_last_name' => 'Demo',
            'sex' => 'F',
            'birth_date' => '1979-04-18',
        ]);
    }

    private function setSessionCredits(User $user): void
    {
        $credits = (float) config('demo.ephemeral.session_credits', 150);

        try {
            $wallet = $user->aiWallet ?? $user->fresh()->aiWallet;
            if ($wallet) {
                $wallet->forceFill(['balance' => $credits])->save();
            }
        } catch (\Throwable $e) {
            Log::warning('Demo: no se pudo fijar el saldo de sesión', ['error' => $e->getMessage()]);
        }
    }
}

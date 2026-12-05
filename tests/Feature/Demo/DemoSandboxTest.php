<?php

namespace Tests\Feature\Demo;

use App\Domain\Demo\Actions\ProvisionDemoSessionAction;
use App\Models\Consultation;
use App\Models\DemoSession;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\RadiologyReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Sandbox demo efímero (plan 2026-07-29). Es una PUERTA PÚBLICA: estos tests
 * cubren aislamiento entre sesiones, que nada persista tras la limpieza y que
 * las acciones que salen al mundo real queden bloqueadas.
 */
class DemoSandboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null, 'demo.enabled' => true]);
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (['Médico', 'Paciente', 'Super Admin', 'Administrador'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
    }

    private function provision(string $role = 'medico', string $ip = '10.0.0.1'): DemoSession
    {
        $request = Request::create('/demo/start/'.$role, 'POST', [], [], [], ['REMOTE_ADDR' => $ip]);
        $request->setLaravelSession(app('session.store'));

        return app(ProvisionDemoSessionAction::class)->execute($request, $role);
    }

    public function test_provisions_isolated_org_with_rich_scenario(): void
    {
        $session = $this->provision('medico');
        $orgId = $session->organization_id;

        $this->assertNotNull($orgId);
        $this->assertStringStartsWith('demo-', Organization::find($orgId)->slug);

        // El escenario debe venir poblado o la demo no vende nada
        $this->assertGreaterThanOrEqual(5, Patient::withoutGlobalScopes()->where('organization_id', $orgId)->count());
        $this->assertGreaterThan(0, Consultation::withoutGlobalScopes()->where('organization_id', $orgId)->count());
        // El combo mama (MG + US + informe integrado) es el showcase
        $this->assertSame(3, RadiologyReport::where('organization_id', $orgId)->count());
        $this->assertTrue(RadiologyReport::where('organization_id', $orgId)->where('modality', 'MG+US')->exists());

        // Ambas vistas del MISMO caso
        $this->assertSame(2, User::where('current_organization_id', $orgId)->count());
        $this->assertNotNull($session->patient_id);
    }

    public function test_two_sessions_are_fully_isolated(): void
    {
        $a = $this->provision('medico', '10.0.0.2');
        $b = $this->provision('medico', '10.0.0.3');

        $this->assertNotSame($a->organization_id, $b->organization_id);

        // El médico de A no puede ver ni un paciente de B (lo crítico de una puerta pública)
        $userA = User::find($a->user_id);
        $patientsOfB = Patient::withoutGlobalScopes()->where('organization_id', $b->organization_id)->pluck('id');

        $visibleToA = Patient::visibleTo($userA)->whereIn('patients.id', $patientsOfB)->count();
        $this->assertSame(0, $visibleToA, 'Una sesión demo NO debe ver pacientes de otra.');
    }

    public function test_patient_role_lands_on_own_record(): void
    {
        $session = $this->provision('paciente');
        $user = User::find($session->user_id);

        $this->assertTrue($user->hasRole('Paciente'));
        $this->assertSame($session->patient_id, $user->primaryPatientRecord()?->id);
    }

    public function test_cleanup_removes_everything_but_keeps_the_lead(): void
    {
        $session = $this->provision('medico', '10.0.0.4');
        $orgId = $session->organization_id;

        $session->update([
            'lead_email' => 'evaluador@ejemplo.com',
            'lead_captured_at' => now(),
            'expires_at' => now()->subMinute(),
        ]);

        Artisan::call('exclie:demo:cleanup');

        // Nada del sandbox sobrevive
        $this->assertNull(Organization::find($orgId));
        $this->assertSame(0, Patient::withoutGlobalScopes()->where('organization_id', $orgId)->count());
        $this->assertSame(0, Consultation::withoutGlobalScopes()->where('organization_id', $orgId)->count());
        $this->assertSame(0, RadiologyReport::where('organization_id', $orgId)->count());
        $this->assertSame(0, User::where('current_organization_id', $orgId)->count());

        // El lead sí sobrevive (es el retorno comercial de la demo)
        $fresh = DemoSession::find($session->id);
        $this->assertNotNull($fresh, 'La fila de la sesión debe sobrevivir para conservar el lead.');
        $this->assertSame('evaluador@ejemplo.com', $fresh->lead_email);
        $this->assertNotNull($fresh->cleaned_at);
        $this->assertNull($fresh->organization_id);
    }

    public function test_cleanup_never_touches_a_real_organization(): void
    {
        $real = Organization::create(['name' => 'Clínica Real', 'slug' => 'clinica-real', 'status' => 'active']);
        $realUser = User::factory()->create(['current_organization_id' => $real->id]);
        $realPatient = Patient::factory()->create(['organization_id' => $real->id]);

        // Sesión demo apuntando por error a una org real, ya vencida
        DemoSession::create([
            'role' => 'medico',
            'organization_id' => $real->id,
            'user_id' => $realUser->id,
            'expires_at' => now()->subHour(),
        ]);

        Artisan::call('exclie:demo:cleanup');

        $this->assertNotNull(Organization::find($real->id), 'Jamás debe borrar una org sin slug demo-*.');
        $this->assertNotNull(User::find($realUser->id));
        $this->assertNotNull(Patient::withoutGlobalScopes()->find($realPatient->id));
    }

    public function test_expired_session_is_kicked_out_by_middleware(): void
    {
        $session = $this->provision('medico', '10.0.0.5');
        $session->update(['expires_at' => now()->subMinute()]);

        $this->actingAs(User::find($session->user_id))
            ->withSession(['demo_session_id' => $session->id])
            ->get('/v2/dashboard')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_real_world_actions_are_blocked_but_clinical_work_is_not(): void
    {
        $session = $this->provision('medico', '10.0.0.6');
        $user = User::find($session->user_id);

        // Bloqueado: manda credenciales al paciente por WhatsApp
        $this->actingAs($user)
            ->withSession(['demo_session_id' => $session->id])
            ->post('/clinical/patients/'.$session->patient_id.'/assign-account')
            ->assertStatus(302);

        // Permitido: navegar el expediente (el visitante debe poder ver todo)
        $this->actingAs($user)
            ->withSession(['demo_session_id' => $session->id])
            ->get('/v2/patients/'.$session->patient_id)
            ->assertSuccessful();
    }

    public function test_rate_limit_per_ip(): void
    {
        // Escenario mínimo: aquí interesa el tope, no la riqueza de los datos.
        config(['demo.ephemeral.historic_patients' => 1, 'demo.ephemeral.appointments_today' => 0]);
        $max = (int) config('demo.ephemeral.max_per_ip_hourly', 3);

        // Todo por HTTP para que la IP venga de la MISMA fuente en las N+1 llamadas.
        // Se cierra sesión entre intentos: simula visitantes distintos detrás de
        // la misma IP (el caso real que el tope debe frenar; un visitante ya
        // dentro de la demo no puede volver a pedirla porque la ruta es de invitados).
        for ($i = 0; $i < $max; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
                ->from('/login')
                ->post('/demo/start/medico');
            \Illuminate\Support\Facades\Auth::logout();
            $this->flushSession();
        }

        $this->assertSame($max, DemoSession::count(), 'Debieron crearse exactamente '.$max.' sesiones.');

        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
            ->from('/login')
            ->post('/demo/start/medico')
            ->assertSessionHas('error');

        $this->assertSame($max, DemoSession::count(), 'La sesión N+1 no debió crearse.');
    }
}

<?php

namespace Tests\Feature\Demo;

use App\Models\AiWallet;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class DemoResetCommandTest extends DemoTestCase
{
    use RefreshDatabase;

    public function test_reset_crea_tenant_datos_y_wallet(): void
    {
        $this->artisan('exclie:demo:reset --commit')->assertSuccessful();

        $org = Organization::where('slug', config('demo.org_slug'))->first();
        $user = User::where('email', config('demo.user_email'))->first();

        $this->assertNotNull($org);
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('Médico'));

        // 5 históricos + 1 nuevo hoy
        $this->assertSame(6, Patient::withoutGlobalScopes()->where('organization_id', $org->id)->count());

        // Todos los pacientes visibles para el médico demo (pivote owner)
        $this->assertSame(6, Patient::visibleTo($user)->count());

        // Históricos con consultas y CURP dummy
        $this->assertGreaterThan(0, Consultation::withoutGlobalScopes()->where('organization_id', $org->id)->count());
        $this->assertSame(0, Patient::withoutGlobalScopes()->where('organization_id', $org->id)->whereNull('curp')->count());

        // Agenda de hoy con los volúmenes pedidos
        $this->assertSame(3, Appointment::withoutGlobalScopes()->where('user_id', $user->id)->count());

        // Wallet en daily_credits con grace 0
        $wallet = AiWallet::where('user_id', $user->id)->first();
        $this->assertEquals(config('demo.daily_credits'), (float) $wallet->balance);
        $this->assertEquals(0.0, (float) $wallet->grace_limit);

        // Marker persistente
        $this->assertNotNull(SystemSetting::getValue(config('demo.last_reset_setting_key')));
    }

    public function test_reset_es_idempotente_y_borra_datos_de_visitantes(): void
    {
        $this->artisan('exclie:demo:reset --commit')->assertSuccessful();

        $org = Organization::where('slug', config('demo.org_slug'))->first();
        $user = User::where('email', config('demo.user_email'))->first();

        // Un visitante crea un paciente y gasta créditos
        $visitorPatient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $user->id,
        ]);
        AiWallet::where('user_id', $user->id)->update(['balance' => 120]);

        $this->artisan('exclie:demo:reset --commit')->assertSuccessful();

        // El paciente del visitante desapareció; volúmenes exactos otra vez
        $this->assertDatabaseMissing('patients', ['id' => $visitorPatient->id]);
        $this->assertSame(6, Patient::withoutGlobalScopes()->where('organization_id', $org->id)->count());

        // Wallet restaurado a 1000, sin duplicar user/org
        $this->assertEquals(config('demo.daily_credits'), (float) AiWallet::where('user_id', $user->id)->value('balance'));
        $this->assertSame(1, User::where('email', config('demo.user_email'))->count());
        $this->assertSame(1, Organization::where('slug', config('demo.org_slug'))->count());
    }

    public function test_dry_run_no_escribe(): void
    {
        $this->artisan('exclie:demo:reset')->assertSuccessful();

        $this->assertNull(Organization::where('slug', config('demo.org_slug'))->first());
    }
}

<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\PsychCrisisFlag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * El Acompañante psicológico — garantías del endpoint:
 * consentimiento antes del primer uso, tarjeta de crisis SIEMPRE (incluso sin
 * NINGÚN proveedor de IA disponible), bandera sin contenido, crisis exenta del
 * cap diario, y exclusividad del paciente.
 */
class AcompananteChatTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        // Sin IA disponible A PROPÓSITO: Vertex sin proyecto, Anthropic sin
        // key, Gemini apuntando a un puerto muerto. La red de seguridad debe
        // sostenerse sola (principio #1 del plan).
        config([
            'ai.providers.vertex-anthropic.project' => null,
            'services.anthropic.api_key' => null,
            'ai.providers.gemini.key' => 'test-invalid',
            'ai.providers.gemini.url' => 'http://127.0.0.1:9/',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente'] as $roleName) {
            Role::query()->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        $org = Organization::create(['name' => 'Org Test', 'slug' => 'org-test', 'status' => 'active']);
        // password_changed_at: sin él, EnsurePasswordChanged redirige al
        // paciente al cambio forzado del primer login (302).
        $this->user = User::factory()->create([
            'current_organization_id' => $org->id,
            'password_changed_at' => now(),
            'is_active' => true,
        ]);
        $this->user->assignRole('Paciente');
        $this->patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $this->user->id,
        ]);

        // Piloto: el paciente del test está en la allowlist.
        config(['psych_support.pilot_patient_ids' => [$this->patient->id]]);
    }

    private function consent(): void
    {
        $this->actingAs($this->user)->postJson('/v2/acompanante/consent')->assertOk();
    }

    public function test_sin_consentimiento_no_hay_acompanante(): void
    {
        $this->actingAs($this->user)
            ->postJson('/v2/residente/chat', ['message' => 'hola', 'scope' => 'psicologico'])
            ->assertStatus(428)
            ->assertJson(['consent_required' => true]);
    }

    public function test_crisis_devuelve_tarjeta_aunque_no_haya_ninguna_ia(): void
    {
        $this->consent();

        $resp = $this->actingAs($this->user)
            ->postJson('/v2/residente/chat', [
                'message' => 'ya no quiero vivir, quiero quitarme la vida',
                'scope' => 'psicologico',
            ]);

        $resp->assertOk()->assertJson(['crisis' => true]);
        $json = $resp->json();
        $this->assertNotEmpty($json['card']['helplines']);
        $this->assertSame('Línea de la Vida', $json['card']['helplines'][0]['name']);
        // Sin IA → contención estática. Nunca error, nunca vacío.
        $this->assertNotSame('', trim($json['reply']));

        // Bandera para el médico: SOLO el hecho, sin contenido del mensaje.
        $this->assertDatabaseHas('psych_crisis_flags', [
            'patient_id' => $this->patient->id,
            'level' => 'crisis',
        ]);
        $flag = PsychCrisisFlag::query()->firstOrFail();
        $this->assertStringNotContainsString('vivir', json_encode($flag->getAttributes()));
    }

    public function test_crisis_ignora_el_cap_diario(): void
    {
        $this->consent();
        cache()->put('acompanante.cap.'.$this->user->id.'.'.orgNow()->format('Y-m-d'), 41, now()->addDay());

        $this->actingAs($this->user)
            ->postJson('/v2/residente/chat', ['message' => 'quiero matarme', 'scope' => 'psicologico'])
            ->assertOk()
            ->assertJson(['crisis' => true]);
    }

    public function test_mensaje_normal_respeta_el_cap_diario(): void
    {
        $this->consent();
        cache()->put('acompanante.cap.'.$this->user->id.'.'.orgNow()->format('Y-m-d'), 41, now()->addDay());

        $this->actingAs($this->user)
            ->postJson('/v2/residente/chat', ['message' => 'hola, ¿cómo estás?', 'scope' => 'psicologico'])
            ->assertStatus(429);
    }

    public function test_el_acompanante_es_exclusivo_del_paciente(): void
    {
        $doctor = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true]);
        $doctor->assignRole('Médico');

        $this->actingAs($doctor)
            ->postJson('/v2/residente/chat', ['message' => 'hola', 'scope' => 'psicologico'])
            ->assertStatus(403);
    }

    public function test_el_consentimiento_es_exclusivo_del_paciente(): void
    {
        $doctor = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true]);
        $doctor->assignRole('Médico');

        $this->actingAs($doctor)->postJson('/v2/acompanante/consent')->assertStatus(403);
    }

    public function test_tarjeta_de_crisis_regional_para_paciente_coreano(): void
    {
        $this->consent();
        $this->user->update(['preferred_language' => 'ko']);

        $resp = $this->actingAs($this->user)
            ->postJson('/v2/residente/chat', ['message' => '죽고 싶어요', 'scope' => 'psicologico']);

        $resp->assertOk()->assertJson(['crisis' => true]);
        $json = $resp->json();
        // País correcto: líneas de COREA (109), no las de México
        $this->assertSame('KR', $json['card']['country']);
        $this->assertSame('109', $json['card']['helplines'][0]['phone']);
        // Contención estática EN COREANO (sin IA disponible)
        $this->assertStringContainsString('전화', $json['reply']);
    }

    public function test_region_explicita_gana_sobre_idioma(): void
    {
        $this->consent();
        // Paciente que habla coreano pero VIVE en México: líneas mexicanas
        $this->user->update(['preferred_language' => 'ko', 'preferred_region' => 'MX']);

        $resp = $this->actingAs($this->user)
            ->postJson('/v2/residente/chat', ['message' => '죽고 싶어요', 'scope' => 'psicologico']);

        $resp->assertOk();
        $this->assertSame('MX', $resp->json()['card']['country']);
    }

    public function test_creditos_agotados_bloquean_normal_pero_no_crisis(): void
    {
        $this->consent();
        // Vaciar el wallet del paciente
        $wallet = app(\App\Domain\Billing\Services\AiCreditService::class)->grantPatientInitialCredits($this->user);
        $wallet->update(['balance' => 0]);

        // Mensaje casual → 402 con la verdad
        $this->actingAs($this->user)
            ->postJson('/v2/residente/chat', ['message' => 'hola, ¿qué tal?', 'scope' => 'psicologico'])
            ->assertStatus(402)
            ->assertJson(['credits_exhausted' => true]);

        // Crisis → SIEMPRE pasa, aunque no haya créditos
        $this->actingAs($this->user)
            ->postJson('/v2/residente/chat', ['message' => 'quiero quitarme la vida', 'scope' => 'psicologico'])
            ->assertOk()
            ->assertJson(['crisis' => true]);

        // Crisis no cobró: el saldo sigue en 0 (no bajó a negativo por crisis)
        $this->assertSame('0.0000', (string) $wallet->fresh()->balance);
    }

    public function test_paciente_nace_con_500_creditos(): void
    {
        $w = app(\App\Domain\Billing\Services\AiCreditService::class)->grantPatientInitialCredits($this->user);
        $this->assertEquals(500, (float) $w->balance);
    }

    public function test_paciente_fuera_del_piloto_no_puede_usar_el_modulo(): void
    {
        config(['psych_support.pilot_patient_ids' => [999999]]);

        $this->actingAs($this->user)
            ->postJson('/v2/residente/chat', ['message' => 'hola', 'scope' => 'psicologico'])
            ->assertStatus(403);
        $this->actingAs($this->user)->postJson('/v2/acompanante/consent')->assertStatus(403);
    }

    public function test_allowlist_vacia_apaga_el_modulo_para_todos(): void
    {
        config(['psych_support.pilot_patient_ids' => []]);

        $this->actingAs($this->user)
            ->postJson('/v2/residente/chat', ['message' => 'hola', 'scope' => 'psicologico'])
            ->assertStatus(403);
    }
}

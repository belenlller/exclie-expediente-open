<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Seguimiento de la revisión de seguridad 2026-11-25, rutas hermanas de SettingsController::updateOrganization:
 *  - la zona horaria de la organización (Idioma y Región) y el módulo de Dietas se cambian con el mismo criterio que
 *    los datos de la organización: personal clínico miembro o quien la administra. Antes bastaba tener sesión, y un
 *    paciente o un no miembro movía la hora de la agenda de toda la organización o apagaba Dietas;
 *  - el recibo que confirma el Residente solo se liga a una consulta de ese paciente; antes bastaba que el id
 *    existiera.
 * Datos ficticios.
 */
class AjustesHermanosDeOrganizacionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        foreach (['Administrador', 'Médico', 'Asistente', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->org->forceFill(['timezone' => 'America/Chihuahua', 'diets_enabled' => true])->save();
    }

    private function usuario(?string $rol, ?string $rolPivote): User
    {
        $u = User::factory()->create(['email' => uniqid('a').'@example.test', 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $this->org->id, 'preferred_language' => 'es']);
        if ($rol !== null) {
            $u->assignRole($rol);
        }
        if ($rolPivote !== null) {
            $u->organizations()->attach($this->org->id, ['role' => $rolPivote]);
        }

        return $u;
    }

    /** @return array<string, User> */
    private function sinPermiso(): array
    {
        return [
            // Con current_organization_id pero sin ser miembro ni tener rol.
            'no miembro' => $this->usuario(null, null),
            'paciente miembro' => $this->usuario('Paciente', 'member'),
        ];
    }

    private function idioma(string $zona, string $idioma = 'en', string $region = 'US'): array
    {
        return ['preferred_language' => $idioma, 'preferred_region' => $region, 'organization_timezone' => $zona];
    }

    // 2a. Zona horaria de la organización

    public function test_quien_no_es_personal_clinico_miembro_no_cambia_la_zona_horaria_pero_si_su_idioma(): void
    {
        foreach ($this->sinPermiso() as $quien => $u) {
            $this->actingAs($u)->patch(route('settings.locale.update'), $this->idioma('America/New_York'))
                ->assertRedirect()
                ->assertSessionHas('error');

            $this->assertSame('America/Chihuahua', $this->org->fresh()->timezone, $quien);
            $this->assertSame('en', $u->fresh()->preferred_language, "{$quien}: su idioma sí se guarda");
        }
    }

    public function test_sin_cambio_de_zona_horaria_cualquiera_guarda_su_idioma_sin_aviso(): void
    {
        $paciente = $this->usuario('Paciente', 'member');

        $this->actingAs($paciente)->patch(route('settings.locale.update'), $this->idioma('America/Chihuahua', 'fr', 'FR'))
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionMissing('error');

        $this->assertSame('fr', $paciente->fresh()->preferred_language);
        $this->assertSame('America/Chihuahua', $this->org->fresh()->timezone);
    }

    public function test_el_medico_miembro_y_el_personal_clinico_siguen_cambiando_la_zona_horaria(): void
    {
        // Pivote 'member', como el médico que se registra solo (CreateDoctorOrganizationAction).
        $medico = $this->usuario('Médico', 'member');
        $this->actingAs($medico)->patch(route('settings.locale.update'), $this->idioma('America/Tijuana', 'es', 'MX'))
            ->assertRedirect()
            ->assertSessionMissing('error');
        $this->assertSame('America/Tijuana', $this->org->fresh()->timezone);

        $asistente = $this->usuario('Asistente', 'staff');
        $this->actingAs($asistente)->patch(route('settings.locale.update'), $this->idioma('America/Cancun', 'es', 'MX'))
            ->assertRedirect();
        $this->assertSame('America/Cancun', $this->org->fresh()->timezone);
    }

    // 2b. Módulo de Dietas

    public function test_quien_no_es_personal_clinico_miembro_no_activa_ni_apaga_dietas(): void
    {
        foreach ($this->sinPermiso() as $quien => $u) {
            $this->actingAs($u)->patch(route('settings.diets.update'), ['diets_enabled' => false])
                ->assertForbidden();

            $this->assertTrue((bool) $this->org->fresh()->diets_enabled, $quien);
        }
    }

    public function test_el_medico_miembro_sigue_activando_y_apagando_dietas(): void
    {
        $medico = $this->usuario('Médico', 'member');

        $this->actingAs($medico)->patch(route('settings.diets.update'), ['diets_enabled' => false])->assertRedirect();
        $this->assertFalse((bool) $this->org->fresh()->diets_enabled);

        $this->actingAs($medico)->patch(route('settings.diets.update'), ['diets_enabled' => true])->assertRedirect();
        $this->assertTrue((bool) $this->org->fresh()->diets_enabled);
    }

    // 2d. Solicitud de SMAE Premium (seguimiento 2, 2026-11-25): mismo criterio que Dietas, y la fecha sí se guarda.

    public function test_quien_no_es_personal_clinico_miembro_no_pide_smae_premium(): void
    {
        foreach ($this->sinPermiso() as $quien => $u) {
            $this->actingAs($u)->post(route('settings.diets.smae-premium.request'))->assertForbidden();

            $this->assertNull($this->org->fresh()->smae_premium_requested_at, $quien);
        }
    }

    public function test_el_medico_miembro_pide_smae_premium_y_la_fecha_queda_guardada(): void
    {
        $medico = $this->usuario('Médico', 'member');

        $this->actingAs($medico)->post(route('settings.diets.smae-premium.request'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $pedida = $this->org->fresh()->smae_premium_requested_at;
        $this->assertNotNull($pedida, 'antes el campo no era asignable y la solicitud no guardaba la fecha');
        $this->assertFalse((bool) $this->org->fresh()->smae_premium_enabled, 'pedirla no la activa');

        // La pantalla de Dietas lee la fecha como Carbon (toIso8601String).
        $this->actingAs($medico)->get(route('settings.diets.index'))->assertOk();

        // Una segunda solicitud no mueve la fecha de la primera.
        $this->travel(2)->days();
        $this->actingAs($medico)->post(route('settings.diets.smae-premium.request'))->assertRedirect();
        $this->assertTrue($pedida->equalTo($this->org->fresh()->smae_premium_requested_at));
    }

    // 2c. Recibo confirmado desde el Residente

    /** @return array{0: User, 1: Patient, 2: Consultation} */
    private function medicoConPaciente(string $sufijo): array
    {
        $medico = $this->usuario('Médico', 'doctor');
        $paciente = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $medico->id]);
        $paciente->doctors()->attach($medico->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $consulta = Consultation::withoutGlobalScopes()->create(Consultation::factory()->raw([
            'organization_id' => $this->org->id, 'patient_id' => $paciente->id, 'created_by_user_id' => $medico->id,
        ]));

        return [$medico, $paciente, $consulta];
    }

    private function recibo(int $pacienteId, ?int $consultaId): array
    {
        return [
            'patient_id' => $pacienteId,
            'consultation_id' => $consultaId,
            'payment_method' => 'Efectivo',
            'items' => [['description' => 'Consulta', 'quantity' => 1, 'unit_price' => 500]],
        ];
    }

    public function test_el_residente_no_liga_el_recibo_a_la_consulta_de_otro_paciente(): void
    {
        [$medicoA, $pacienteA] = $this->medicoConPaciente('a');
        [, , $consultaB] = $this->medicoConPaciente('b');

        $this->actingAs($medicoA)
            ->postJson(route('v2.residente.receipt.confirm'), $this->recibo($pacienteA->id, $consultaB->id))
            ->assertNotFound();

        $this->assertSame(0, Receipt::query()->withoutGlobalScopes()->count());
    }

    public function test_el_residente_sigue_ligando_el_recibo_a_la_consulta_del_paciente(): void
    {
        [$medicoA, $pacienteA, $consultaA] = $this->medicoConPaciente('a');

        $this->actingAs($medicoA)
            ->postJson(route('v2.residente.receipt.confirm'), $this->recibo($pacienteA->id, $consultaA->id))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($medicoA)
            ->postJson(route('v2.residente.receipt.confirm'), $this->recibo($pacienteA->id, null))
            ->assertOk();

        $this->assertSame(1, Receipt::query()->withoutGlobalScopes()
            ->where('patient_id', $pacienteA->id)->where('consultation_id', $consultaA->id)->count());
        $this->assertSame(2, Receipt::query()->withoutGlobalScopes()->where('patient_id', $pacienteA->id)->count());
    }
}

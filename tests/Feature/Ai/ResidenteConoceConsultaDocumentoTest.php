<?php

namespace Tests\Feature\Ai;

use App\Ai\Agents\ResidenteConsultorio;
use App\Ai\Agents\ResidenteExpediente;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Regla 12 para la consulta en modo documento (prog/consulta-nueva-1, 28-nov-2026): los dos Residentes la conocen
 * mientras el apagador config('consulta_documento.activa') está encendido, y no la ofrecen cuando está apagado (la
 * ruta manda entonces a la pantalla de siempre). Datos 100 % ficticios.
 */
class ResidenteConoceConsultaDocumentoTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente', 'Enfermería'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->org = Organization::create([
            'name' => 'Consultorio ficticio CD', 'slug' => 'cd-'.uniqid(), 'status' => 'active', 'timezone' => 'America/Chihuahua',
        ]);
    }

    public function test_el_residente_del_expediente_conoce_el_modo_documento(): void
    {
        config(['consulta_documento.activa' => true]);
        $medico = $this->medico();
        $p = $this->paciente($medico);
        $txt = (new ResidenteExpediente($medico, $p))->instructions();

        $this->assertStringContainsString('CONSULTA EN MODO DOCUMENTO', $txt);
        $this->assertStringContainsString("/v2/consultations/create-documento?patient={$p->id}", $txt);
        $this->assertStringContainsString('«Probar la nueva pantalla de consulta»', $txt);
        $this->assertStringContainsString('«Guardar consulta»', $txt);
        $this->assertStringContainsString('Ctrl+S', $txt);
        $this->assertStringContainsString('«Volver a la pantalla anterior»', $txt);
        $this->assertStringContainsString('no guarda borradores', $txt);
    }

    public function test_el_residente_del_consultorio_conoce_el_modo_documento(): void
    {
        config(['consulta_documento.activa' => true]);
        $txt = (new ResidenteConsultorio($this->medico()))->instructions();

        $this->assertStringContainsString('CONSULTA EN MODO DOCUMENTO', $txt);
        $this->assertStringContainsString('`/v2/consultations/create-documento`', $txt);
        $this->assertStringContainsString('«Guardar consulta»', $txt);
        $this->assertStringContainsString('«Volver a la pantalla anterior»', $txt);
        $this->assertStringContainsString('no guarda borradores', $txt);
    }

    public function test_con_el_apagador_en_falso_ningun_residente_ofrece_el_modo_documento(): void
    {
        config(['consulta_documento.activa' => false]);
        $medico = $this->medico();

        foreach ([
            (new ResidenteExpediente($medico, $this->paciente($medico)))->instructions(),
            (new ResidenteConsultorio($medico))->instructions(),
        ] as $txt) {
            $this->assertStringNotContainsString('create-documento', $txt);
            $this->assertStringNotContainsString('MODO DOCUMENTO', $txt);
        }
    }

    // ── Ayudantes ───────────────────────────────────────────────────────────────────────────────────────────────────

    private function medico(): User
    {
        $u = User::factory()->create([
            'current_organization_id' => $this->org->id,
            'email_verified_at' => now(),
            'password_changed_at' => now(),
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
        $u->assignRole('Médico');
        $u->organizations()->attach($this->org->id);
        Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $u->id]);

        return $u;
    }

    private function paciente(User $titular): Patient
    {
        return Patient::factory()->create([
            'organization_id' => $this->org->id, 'created_by_user_id' => $titular->id,
            'first_name' => 'Ficticio', 'paternal_last_name' => 'Modo Documento', 'sex' => 'F', 'birth_date' => '1980-04-05',
        ]);
    }
}

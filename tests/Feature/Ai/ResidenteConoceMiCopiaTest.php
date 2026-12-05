<?php

namespace Tests\Feature\Ai;

use App\Ai\Agents\ResidenteConsultorio;
use App\Ai\Agents\ResidenteExpediente;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Regla 12 para «Mi copia» (28-nov-2026): el Residente sabe que existe, dónde está, quién la pide, que va cifrada con
 * una contraseña que Exclie no guarda y cómo se abre; y la ofrece como destino de navegación. Datos ficticios.
 */
class ResidenteConoceMiCopiaTest extends TestCase
{
    use RefreshDatabase;

    private User $medica;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null', 'copia-completa.enabled' => true]);
        Role::findOrCreate('Médico', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $org = Organization::create(['name' => 'Consultorio ficticio MC', 'slug' => 'mc-'.uniqid(), 'status' => 'active', 'timezone' => 'America/Chihuahua']);
        $this->medica = User::factory()->create(['name' => 'Medica Ficticia', 'current_organization_id' => $org->id]);
        $this->medica->assignRole('Médico');
    }

    public function test_el_residente_del_consultorio_conoce_mi_copia_y_lleva_ahi(): void
    {
        $texto = (new ResidenteConsultorio($this->medica))->instructions();

        $this->assertStringContainsString('MI COPIA (`/v2/mi-copia`', $texto);
        $this->assertStringContainsString('`/v2/mi-copia` (Mi copia', $texto, 'Falta como destino de navegación');
        $this->assertStringContainsString('AES-256', $texto);
        $this->assertStringContainsString('Exclie NO guarda', $texto);
        $this->assertStringContainsString('7-Zip', $texto);
        $this->assertStringContainsString('administrador del establecimiento', $texto);
        $this->assertStringContainsString('sale por partes', $texto, 'No conoce la copia por partes');
    }

    public function test_el_residente_del_expediente_sabe_donde_esta(): void
    {
        $paciente = Patient::factory()->create(['organization_id' => $this->medica->current_organization_id, 'created_by_user_id' => $this->medica->id]);
        $texto = (new ResidenteExpediente($this->medica, $paciente))->instructions();

        $this->assertStringContainsString('/v2/mi-copia', $texto);
    }

    public function test_apagada_el_residente_no_la_ofrece(): void
    {
        config(['copia-completa.enabled' => false]);
        $consultorio = (new ResidenteConsultorio($this->medica))->instructions();
        $paciente = Patient::factory()->create(['organization_id' => $this->medica->current_organization_id, 'created_by_user_id' => $this->medica->id]);
        $expediente = (new ResidenteExpediente($this->medica, $paciente))->instructions();

        $this->assertStringNotContainsString('/v2/mi-copia', $consultorio);
        $this->assertStringNotContainsString('/v2/mi-copia', $expediente);
        $this->assertStringContainsString('todavía no está disponible', $consultorio);
    }
}

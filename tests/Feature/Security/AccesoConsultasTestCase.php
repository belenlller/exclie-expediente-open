<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Escenario común de las pruebas de acceso a consultas (verificación del 2026-11-28, huecos H3 a H14).
 * Datos ficticios. Organización A: la médica A es titular y autora de una consulta de un paciente; el médico B ve al
 * mismo paciente como invitado con view_all_consultations = false (médico separado del equipo). Organización Z: un
 * médico y un Administrador sin relación con el paciente. Permisos por rol como en RolesAndPermissionsSeeder.
 */
abstract class AccesoConsultasTestCase extends TestCase
{
    use RefreshDatabase;

    protected const SOAP = 'TEXTO-SOAP-FICTICIO-A';

    protected Organization $orgA;

    protected Organization $orgZ;

    protected User $medicaA;

    protected User $medicoB;

    protected User $medicoZ;

    protected User $adminZ;

    protected Doctor $doctorA;

    protected Patient $paciente;

    protected Consultation $consulta;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        foreach (['ver consultas', 'crear consulta', 'editar consulta', 'aprobar consulta enfermeria', 'subir fotos clinicas'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        foreach (['Médico', 'Administrador', 'Asistente', 'Enfermería', 'Paciente', 'Super Admin'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        // Como en RolesAndPermissionsSeeder (:230, :244, :337, :410); Asistente no tiene ninguno de estos.
        Role::findByName('Médico', 'web')->givePermissionTo(['ver consultas', 'crear consulta', 'editar consulta', 'aprobar consulta enfermeria', 'subir fotos clinicas']);
        Role::findByName('Administrador', 'web')->givePermissionTo(['ver consultas', 'crear consulta', 'editar consulta', 'subir fotos clinicas']);
        Role::findByName('Enfermería', 'web')->givePermissionTo(['ver consultas', 'crear consulta', 'editar consulta', 'subir fotos clinicas']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->orgA = Organization::create(['name' => 'Org A', 'slug' => 'org-a-'.uniqid(), 'status' => 'active']);
        $this->orgZ = Organization::create(['name' => 'Org Z', 'slug' => 'org-z-'.uniqid(), 'status' => 'active']);
        $this->medicaA = $this->usuario('medica-a', 'Médico', $this->orgA);
        $this->medicoB = $this->usuario('medico-b', 'Médico', $this->orgA);
        $this->medicoZ = $this->usuario('medico-z', 'Médico', $this->orgZ);
        $this->adminZ = $this->usuario('admin-z', 'Administrador', $this->orgZ);

        $this->doctorA = Doctor::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $this->medicaA->id]);

        $this->paciente = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $this->medicaA->id]);
        $this->paciente->doctors()->attach($this->medicaA->id, [
            'role' => 'owner', 'permissions' => json_encode(['view_all_consultations' => true]), 'access_granted_at' => now(),
        ]);
        $this->paciente->doctors()->attach($this->medicoB->id, [
            'role' => 'guest', 'permissions' => json_encode(['view_all_consultations' => false]), 'access_granted_at' => now(),
        ]);

        $this->consulta = $this->nuevaConsulta($this->medicaA, $this->doctorA, ['subjective' => self::SOAP, 'plan' => 'PLAN ORIGINAL']);
    }

    protected function usuario(string $alias, string $rol, Organization $org): User
    {
        $u = User::factory()->create([
            'email' => "{$alias}-".uniqid().'@example.test', 'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $org->id,
        ]);
        $u->assignRole($rol);
        $u->organizations()->attach($org->id);

        return $u;
    }

    protected function nuevaConsulta(User $autor, ?Doctor $titular, array $attrs = [], ?Patient $paciente = null): Consultation
    {
        $paciente ??= $this->paciente;

        return Consultation::factory()->create($attrs + [
            'organization_id' => $paciente->organization_id,
            'patient_id' => $paciente->id,
            'doctor_id' => $titular?->id,
            'created_by_user_id' => $autor->id,
        ]);
    }

    /** Miembro activo del equipo de un médico principal (así heredan la visibilidad Recepción y Enfermería). */
    protected function alEquipoDe(User $principal, User $miembro, Organization $org): void
    {
        DB::table('doctor_team_members')->insert([
            'organization_id' => $org->id, 'principal_user_id' => $principal->id, 'member_user_id' => $miembro->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function envejecer(Consultation $c, string $hace): void
    {
        DB::table('consultations')->where('id', $c->id)->update(['created_at' => now()->modify($hace)]);
    }

    protected function fresca(?Consultation $c = null): Consultation
    {
        return Consultation::withoutGlobalScopes()->findOrFail(($c ?? $this->consulta)->id);
    }
}

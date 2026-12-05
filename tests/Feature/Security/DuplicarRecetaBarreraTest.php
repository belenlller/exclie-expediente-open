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
 * R2 de la revisión independiente de prog/acceso-urgente (2026-11-28): «Duplicar receta» crea una consulta nueva y
 * pasa por la misma barrera que crearla. El caso de la consulta heredada de otro establecimiento lo cubre a05 en
 * RevisionAccesoUrgenteTest; aquí, que el flujo legítimo sigue y el del creador que ya no tiene acceso. Datos ficticios.
 */
class DuplicarRecetaBarreraTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private User $medicaA;

    private User $asistA;

    private Doctor $docA;

    private Patient $pacA;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        foreach (['Médico', 'Asistente'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        Permission::findOrCreate('ver consultas', 'web');
        Role::findByName('Médico', 'web')->givePermissionTo('ver consultas');
        Role::findByName('Asistente', 'web')->givePermissionTo('ver consultas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->orgA = Organization::create(['name' => 'Org A', 'slug' => 'r2-a-'.uniqid(), 'status' => 'active']);
        $this->medicaA = $this->usuario('r2-medica-a', 'Médico', $this->orgA);
        $this->asistA = $this->usuario('r2-asist-a', 'Asistente', $this->orgA);
        $this->docA = Doctor::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $this->medicaA->id]);

        $this->pacA = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $this->medicaA->id]);
        $this->pacA->doctors()->attach($this->medicaA->id, ['role' => 'owner', 'access_granted_at' => now(), 'permissions' => json_encode(['view_all_consultations' => true])]);
    }

    public function test_la_medica_duplica_la_receta_de_su_paciente(): void
    {
        $origen = $this->consultaConReceta($this->medicaA);

        $this->actingAs($this->medicaA)
            ->postJson(route('v2.consultations.duplicate-prescription', $origen))
            ->assertOk()
            ->assertJsonStructure(['consultation_id', 'print_url']);

        $this->assertSame(2, $this->consultasDe($this->pacA));
    }

    public function test_la_asistente_que_salio_del_equipo_no_duplica_en_el_paciente_de_su_ex_medica(): void
    {
        // Mientras estuvo en el equipo capturó una consulta con receta; como creadora la sigue viendo.
        DB::table('doctor_team_members')->insert([
            'organization_id' => $this->orgA->id, 'principal_user_id' => $this->medicaA->id, 'member_user_id' => $this->asistA->id,
            'status' => 'removed', 'removed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $origen = $this->consultaConReceta($this->asistA);

        $this->actingAs($this->asistA)
            ->postJson(route('v2.consultations.duplicate-prescription', $origen))
            ->assertStatus(422)
            ->assertJsonValidationErrors('patient_id');

        $this->assertSame(1, $this->consultasDe($this->pacA));
    }

    private function usuario(string $alias, string $rol, Organization $org): User
    {
        $u = User::factory()->create([
            'email' => "{$alias}@example.test", 'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $org->id,
        ]);
        $u->assignRole($rol);
        $u->organizations()->attach($org->id);

        return $u;
    }

    private function consultaConReceta(User $creador): Consultation
    {
        $c = Consultation::withoutGlobalScopes()->create(Consultation::factory()->raw([
            'organization_id' => $this->orgA->id, 'patient_id' => $this->pacA->id, 'doctor_id' => $this->docA->id,
            'created_by_user_id' => $creador->id, 'consulted_at' => now(),
        ]));
        DB::table('consultation_prescriptions')->insert([
            'consultation_id' => $c->id, 'medication' => 'Ficticio', 'dosage' => '1', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $c;
    }

    private function consultasDe(Patient $p): int
    {
        return Consultation::withoutGlobalScopes()->where('patient_id', $p->id)->count();
    }
}

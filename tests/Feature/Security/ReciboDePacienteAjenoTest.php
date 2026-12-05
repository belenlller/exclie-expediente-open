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
 * Revisión de seguridad 2026-11-23: un recibo solo se emite a un paciente que el usuario ve, y solo se liga a una
 * consulta de ese paciente. Antes bastaba que los ids existieran. Datos ficticios.
 */
class ReciboDePacienteAjenoTest extends TestCase
{
    use RefreshDatabase;

    private User $medicoA;

    private Patient $pacienteA;

    private Consultation $consultaA;

    private Patient $pacienteB;

    private Consultation $consultaB;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        Role::findOrCreate('Médico', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        $org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        [$this->medicoA, $this->pacienteA, $this->consultaA] = $this->medicoConPaciente($org, 'a');
        [, $this->pacienteB, $this->consultaB] = $this->medicoConPaciente($org, 'b');
    }

    /** @return array{0: User, 1: Patient, 2: Consultation} */
    private function medicoConPaciente(Organization $org, string $sufijo): array
    {
        $medico = User::factory()->create(['email' => "recibo-{$sufijo}@example.test", 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $org->id]);
        $medico->assignRole('Médico');
        $medico->organizations()->attach($org->id);
        $paciente = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $medico->id]);
        $paciente->doctors()->attach($medico->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $consulta = Consultation::withoutGlobalScopes()->create(Consultation::factory()->raw([
            'organization_id' => $org->id, 'patient_id' => $paciente->id, 'created_by_user_id' => $medico->id,
        ]));

        return [$medico, $paciente, $consulta];
    }

    private function recibo(int $pacienteId, ?int $consultaId = null): array
    {
        return [
            'patient_id' => $pacienteId,
            'consultation_id' => $consultaId,
            'issued_at' => '2026-11-23',
            'payment_method' => 'Efectivo',
            'notes' => null,
            'items' => [['description' => 'Consulta', 'quantity' => 1, 'unit_price' => 500]],
        ];
    }

    public function test_no_se_emite_recibo_a_un_paciente_que_el_medico_no_ve(): void
    {
        $this->actingAs($this->medicoA)->post(route('admin.receipts.store'), $this->recibo($this->pacienteB->id))
            ->assertNotFound();

        $this->assertSame(0, Receipt::query()->count());
    }

    public function test_no_se_liga_el_recibo_a_la_consulta_de_otro_paciente(): void
    {
        $this->actingAs($this->medicoA)->post(route('admin.receipts.store'), $this->recibo($this->pacienteA->id, $this->consultaB->id))
            ->assertNotFound();

        $this->assertSame(0, Receipt::query()->count());
    }

    public function test_el_medico_sigue_emitiendo_recibos_a_sus_pacientes(): void
    {
        $this->actingAs($this->medicoA)->post(route('admin.receipts.store'), $this->recibo($this->pacienteA->id, $this->consultaA->id))
            ->assertRedirect();

        $this->assertSame(1, Receipt::query()->where('patient_id', $this->pacienteA->id)->where('consultation_id', $this->consultaA->id)->count());
    }
}

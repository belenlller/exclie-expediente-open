<?php

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\ConsultationAddendum;
use App\Models\ConsultationVersion;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Regla vigente desde 2026-10-02 (el responsable del producto): el creador o el médico titular editan una consulta en
 * cualquier momento; cada edición guarda la versión previa completa y, pasadas 24 h, un motivo.
 */
class ConsultationEditHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('Médico', 'web');
        Permission::findOrCreate('editar consulta', 'web');
        Role::findByName('Médico', 'web')->givePermissionTo('editar consulta');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org', 'status' => 'active']);
        $this->doctor = $this->makeDoctor();
        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $this->patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    private function makeDoctor(): User
    {
        $u = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $u->assignRole('Médico');
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    private function consultation(string $age, ?User $author = null): Consultation
    {
        $c = Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'created_by_user_id' => ($author ?? $this->doctor)->id, 'plan' => 'PLAN ORIGINAL',
        ]);
        DB::table('consultations')->where('id', $c->id)->update(['created_at' => now()->modify($age)]);

        return $c->refresh();
    }

    private function update(Consultation $c, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->doctor)->put(route('v2.consultations.update', $c), $extra + [
            'patient_id' => $c->patient_id,
            'consulted_at' => $c->consulted_at?->format('Y-m-d H:i:s'),
            'plan' => 'PLAN CORREGIDO',
        ]);
    }

    public function test_consulta_vieja_se_edita_con_motivo_y_guarda_la_version_previa(): void
    {
        $c = $this->consultation('-10 days');

        $this->update($c, ['edit_reason' => 'Corrección de dosis transcrita mal'])->assertRedirect();

        $this->assertSame('PLAN CORREGIDO', $c->refresh()->plan);
        $v = DB::table('consultation_versions')->where('consultation_id', $c->id)->first();
        $this->assertSame('Corrección de dosis transcrita mal', $v->edit_reason);
        $this->assertSame('PLAN ORIGINAL', json_decode($v->snapshot, true)['plan']);
    }

    public function test_pasadas_24_horas_sin_motivo_no_se_guarda(): void
    {
        $c = $this->consultation('-2 days');

        $this->update($c)->assertSessionHasErrors('edit_reason');

        $this->assertSame('PLAN ORIGINAL', $c->refresh()->plan);
        $this->assertSame(0, DB::table('consultation_versions')->where('consultation_id', $c->id)->count());
    }

    public function test_antes_de_24_horas_no_pide_motivo_pero_versiona(): void
    {
        $c = $this->consultation('-2 hours');

        $this->update($c)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('consultation_versions')->where('consultation_id', $c->id)->count());
    }

    public function test_otro_medico_no_puede_editar_y_la_lista_no_le_ofrece_editar(): void
    {
        $c = $this->consultation('-1 hours');
        $other = $this->makeDoctor();

        $status = $this->update($c, [], $other)->getStatusCode();
        $this->assertContains($status, [403, 404], 'Un médico ajeno no debe poder editar (ni ver) la consulta');
        $this->assertSame('PLAN ORIGINAL', $c->refresh()->plan);
        $this->assertFalse($other->can('update', $c));
        $this->assertTrue($this->doctor->can('update', $c->refresh()));
    }

    public function test_nueva_consulta_y_editar_cargan_con_la_bandera_de_motivo(): void
    {
        $this->actingAs($this->doctor)->get(route('v2.consultations.create'))->assertOk();
        $this->actingAs($this->doctor)->get(route('v2.consultations.edit', $this->consultation('-3 days')))
            ->assertOk()->assertInertia(fn ($page) => $page->where('requires_edit_reason', true));
    }

    /** SGSI A.5.33 (anexo M-005): cada edición queda en audit_logs con autor, IP, versión y motivo. */
    public function test_la_edicion_queda_en_la_bitacora_con_version_y_motivo(): void
    {
        $c = $this->consultation('-3 days');

        $this->update($c, ['edit_reason' => 'Ajuste de diagnóstico tras resultado'])->assertRedirect();

        $log = DB::table('audit_logs')->where('action', 'consultation.updated')
            ->where('entity_type', 'Consultation')->where('entity_id', $c->id)->first();
        $this->assertNotNull($log, 'La edición debe quedar en audit_logs');
        $this->assertSame($this->doctor->id, (int) $log->actor_user_id);
        $this->assertNotEmpty($log->ip_address);
        $context = json_decode($log->context, true);
        $this->assertSame(1, $context['version']);
        $this->assertSame('Ajuste de diagnóstico tras resultado', $context['edit_reason']);
    }

    /**
     * SGSI A.5.33 (anexo M-005): la versión previa y el addendum son de solo inserción. Ni el
     * autor ni el código pueden editarlos o borrarlos por Eloquent; quedan intactos.
     */
    public function test_version_previa_y_addendum_no_se_editan_ni_se_borran(): void
    {
        $c = $this->consultation('-3 days');
        $this->update($c, ['edit_reason' => 'Corrección de alergia'])->assertRedirect();
        $this->actingAs($this->doctor)
            ->post(route('v2.consultations.addendums.store', $c), ['content' => 'Nota complementaria de control'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $version = ConsultationVersion::where('consultation_id', $c->id)->sole();
        $addendum = ConsultationAddendum::where('consultation_id', $c->id)->sole();

        $intentos = [
            'editar versión' => fn () => $version->update(['edit_reason' => 'otro motivo']),
            'borrar versión' => fn () => $version->delete(),
            'editar addendum' => fn () => $addendum->update(['content' => 'texto reescrito']),
            'borrar addendum' => fn () => $addendum->delete(),
        ];
        foreach ($intentos as $nombre => $intento) {
            try {
                $intento();
                $this->fail("Se permitió: {$nombre}");
            } catch (LogicException) {
                // esperado
            }
        }

        $this->assertSame('Corrección de alergia', DB::table('consultation_versions')->where('id', $version->id)->value('edit_reason'));
        $this->assertSame('PLAN ORIGINAL', json_decode(DB::table('consultation_versions')->where('id', $version->id)->value('snapshot'), true)['plan']);
        $this->assertSame('Nota complementaria de control', DB::table('consultation_addendums')->where('id', $addendum->id)->value('content'));
    }
}

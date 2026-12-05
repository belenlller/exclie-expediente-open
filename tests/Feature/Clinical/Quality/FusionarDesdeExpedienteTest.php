<?php

namespace Tests\Feature\Clinical\Quality;

use App\Models\Consultation;
use App\Models\Patient;
use App\Models\PatientAntecedent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Comentarios de una médica usuaria del 2026-10-28: juntar expedientes duplicados desde el expediente y
 * ver en la ficha a qué se dedica la paciente y quién la recomendó. Datos ficticios.
 */
class FusionarDesdeExpedienteTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    private Patient $duplicate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        \Spatie\Permission\Models\Permission::findOrCreate('ver consultas', 'web');
        \Spatie\Permission\Models\Role::findByName('Médico', 'web')->givePermissionTo('ver consultas');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->patient->forceFill(['first_name' => 'Ana', 'paternal_last_name' => 'Prueba', 'maternal_last_name' => 'Ejemplo', 'birth_date' => '1990-01-01', 'mobile_phone' => null])->save();
        // La "nueva" que se registró como primera vez: misma persona, otro expediente.
        $this->duplicate = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id,
            'first_name' => 'ANA', 'paternal_last_name' => 'PRUEBA', 'maternal_last_name' => 'EJEMPLO', 'birth_date' => '1990-01-01', 'mobile_phone' => '6140000001', 'occupation' => null]);
        $this->duplicate->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    private function consultationFor(Patient $p, string $at): Consultation
    {
        $this->storeConsultation(['patient_id' => $p->id, 'consulted_at' => $at])->assertSessionHasNoErrors();

        return Consultation::withoutGlobalScopes()->latest('id')->first();
    }

    public function test_vista_previa_sugiere_el_original_y_no_cambia_nada(): void
    {
        $this->consultationFor($this->patient, '2023-02-18 10:00:00');
        $this->consultationFor($this->duplicate, '2026-10-20 17:00:00');
        $this->consultationFor($this->duplicate, '2026-10-27 17:00:00');

        $res = $this->actingAs($this->doctor)
            ->getJson(route('v2.patients.merge.preview', [$this->duplicate->id, 'other' => $this->patient->id]))
            ->assertOk();

        $this->assertSame($this->patient->id, $res->json('keep'), 'se conserva el de la consulta más antigua');
        $this->assertSame($this->patient->id, $res->json('suggested_keep'));
        $this->assertContains(['label' => 'Consultas', 'count' => 2], $res->json('moves'));
        $this->assertContains('mobile_phone', $res->json('fills'));
        $this->assertTrue($res->json('same_name_and_birth_date'));
        $this->assertSame(2, Consultation::withoutGlobalScopes()->where('patient_id', $this->duplicate->id)->count());
        $this->assertNull(DB::table('patients')->where('id', $this->duplicate->id)->value('deleted_at'));
    }

    public function test_fusionar_junta_todo_en_el_que_se_conserva_y_da_de_baja_el_duplicado(): void
    {
        $this->consultationFor($this->patient, '2023-02-18 10:00:00');
        $c = $this->consultationFor($this->duplicate, '2026-10-20 17:00:00');
        PatientAntecedent::create(['organization_id' => $this->org->id, 'patient_id' => $this->duplicate->id,
            'antecedent_type' => 'QUIRURGICO', 'description' => 'Cesárea', 'created_by_user_id' => $this->doctor->id]);

        $url = route('v2.patients.merge', $this->duplicate->id);
        $data = ['other' => $this->patient->id, 'keep' => $this->patient->id];

        // Sin confirmar no se fusiona.
        $this->actingAs($this->doctor)->post($url, $data)->assertSessionHasErrors('confirm');
        $this->assertSame($this->duplicate->id, (int) Consultation::withoutGlobalScopes()->find($c->id)->patient_id);

        $this->post($url, $data + ['confirm' => true])
            ->assertRedirect(route('v2.patients.show', $this->patient->id))
            ->assertSessionHas('success');

        $this->assertSame($this->patient->id, (int) Consultation::withoutGlobalScopes()->find($c->id)->patient_id);
        $this->assertTrue(PatientAntecedent::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('description', 'Cesárea')->exists());
        $dup = DB::table('patients')->where('id', $this->duplicate->id)->first();
        $this->assertNotNull($dup->deleted_at, 'el duplicado se da de baja, no se borra');
        $this->assertSame($this->patient->id, (int) $dup->merged_into_patient_id);
        $this->assertSame('6140000001', DB::table('patients')->where('id', $this->patient->id)->value('mobile_phone'));
        $this->assertTrue(DB::table('audit_logs')->where('action', 'patient.merge_requested')->where('actor_user_id', $this->doctor->id)->exists());
    }

    public function test_solo_el_titular_de_ambos_expedientes_fusiona(): void
    {
        $colega = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $colega->assignRole('Médico');
        $colega->organizations()->attach($this->org->id);
        // Ve a las dos como invitado, pero no es titular.
        $this->patient->doctors()->attach($colega->id, ['role' => 'guest', 'access_granted_at' => now()]);
        $this->duplicate->doctors()->attach($colega->id, ['role' => 'guest', 'access_granted_at' => now()]);

        $this->actingAs($colega)
            ->postJson(route('v2.patients.merge', $this->duplicate->id), ['other' => $this->patient->id, 'confirm' => true])
            ->assertForbidden();
        $this->assertNull(DB::table('patients')->where('id', $this->duplicate->id)->value('deleted_at'));

        // Un expediente que el médico no ve no se puede elegir.
        $ajena = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $colega->id]);
        $this->actingAs($this->doctor)
            ->getJson(route('v2.patients.merge.preview', [$this->duplicate->id, 'other' => $ajena->id]))
            ->assertStatus(422);
    }

    public function test_ficha_muestra_y_edita_ocupacion_y_quien_la_recomendo_sin_borrar_lo_demas(): void
    {
        $this->patient->forceFill(['occupation' => 'Maestra', 'referred_by' => 'Dra. Ejemplo', 'home_phone' => '6144100000', 'email' => 'ana@example.test'])->save();
        $c = $this->consultationFor($this->patient, '2026-10-28 10:00:00');

        $this->actingAs($this->doctor)->get(route('v2.consultations.show', $c->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('consultation.patient.occupation', 'Maestra')->where('consultation.patient.referred_by', 'Dra. Ejemplo'));

        // "Editar datos" manda solo lo que cambió: lo que no viaja no se borra.
        $this->put(route('v2.patients.update', $this->patient->id), [
            'first_name' => 'Ana', 'paternal_last_name' => 'Prueba', 'sex' => 'F', 'occupation' => 'Contadora',
        ])->assertSessionHasNoErrors();

        $p = $this->patient->fresh();
        $this->assertSame('Contadora', $p->occupation);
        $this->assertSame('Dra. Ejemplo', $p->referred_by);
        $this->assertSame('6144100000', $p->home_phone);
        $this->assertSame('ana@example.test', $p->email);
        $this->assertTrue($this->get(route('v2.patients.show', $this->patient->id))->assertOk()->viewData('page')['props']['permissions']['can_merge']);
    }
}

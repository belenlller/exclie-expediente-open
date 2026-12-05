<?php

namespace Tests\Feature\Compliance;

use App\Models\Consultation;
use App\Models\ConsultationOrder;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\IssuedDocument;
use App\Models\User;
use App\Models\UserCustomization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * H12 (verificación de acceso a consultas, 2026-11-28): un médico con el programa activo y acceso al paciente firmaba
 * con su e.firma receta, orden de estudios, informe, referencia o constancia a partir de la consulta de otro médico, y
 * la orden nueva cancelaba la vigente aunque la hubiera firmado otro (la ruta de cancelar solo se lo permite al
 * emisor). Ahora firma sobre la consulta solo su autor o el médico titular (ConsultationPolicy::addendum, la misma regla
 * que la nota de consulta) y una orden solo sustituye a la del mismo emisor.
 */
class FirmaSobreConsultaAjenaTest extends TestCase
{
    use EfirmaTestContext;
    use RefreshDatabase;

    private User $otro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEfirma();
        $this->otro = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $this->otro->assignRole('Médico');
        $this->otro->organizations()->attach($this->org->id);
        UserCustomization::create(['user_id' => $this->otro->id, 'ux_overrides' => ['compliance_2026' => true]]);
        $this->patient->doctors()->attach($this->otro->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Consulta escrita por otro médico y con él como titular; el médico con e.firma solo ve al paciente. */
    private function consultaDelOtro(): Consultation
    {
        $titular = Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->otro->id]);
        $c = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'doctor_id' => $titular->id, 'created_by_user_id' => $this->otro->id, 'consulted_at' => '2019-06-01 09:30:00']);
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => 'Biometría hemática']);
        ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => 'Medicamento ficticio', 'dosage' => '500 mg',
            'frequency' => 'cada 8 horas', 'duration' => '5 días', 'route' => 'Oral']);

        return $c;
    }

    private function consultaPropia(): Consultation
    {
        $c = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id, 'consulted_at' => '2019-06-01 09:30:00']);
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => 'Biometría hemática']);

        return $c;
    }

    public function test_h12_no_firma_receta_orden_ni_documentos_sobre_la_consulta_de_otro_medico(): void
    {
        $cookie = $this->unlockEfirma();
        $c = $this->consultaDelOtro();

        $this->signing($cookie)->postJson(route('issued-documents.study-order', $c))->assertForbidden();
        $this->signing($cookie)->postJson(route('issued-documents.prescription', $c))->assertForbidden();
        $this->signing($cookie)->postJson(route('issued-documents.narrative', [$c, 'constancia']), [
            'cuerpo' => 'Se hace constar que acudió a consulta.',
        ])->assertForbidden();

        $this->assertSame(0, IssuedDocument::count());
    }

    public function test_h12_el_autor_sigue_firmando_sobre_su_consulta(): void
    {
        $cookie = $this->unlockEfirma();
        $c = $this->consultaPropia();
        ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => 'Medicamento ficticio', 'dosage' => '500 mg',
            'frequency' => 'cada 8 horas', 'duration' => '5 días', 'route' => 'Oral']);

        $this->signing($cookie)->postJson(route('issued-documents.study-order', $c))->assertOk();
        $this->signing($cookie)->postJson(route('issued-documents.prescription', $c))->assertOk();
        $this->signing($cookie)->postJson(route('issued-documents.narrative', [$c, 'constancia']), [
            'cuerpo' => 'Se hace constar que acudió a consulta.',
        ])->assertOk();

        $this->assertSame(3, IssuedDocument::count());
    }

    public function test_h12_el_titular_que_no_es_autor_tambien_firma(): void
    {
        $cookie = $this->unlockEfirma();
        $titular = Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->doctor->id]);
        $c = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'doctor_id' => $titular->id, 'created_by_user_id' => $this->otro->id, 'consulted_at' => '2019-06-01 09:30:00']);
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => 'Biometría hemática']);

        $this->signing($cookie)->postJson(route('issued-documents.study-order', $c))->assertOk();
    }

    public function test_h12_una_orden_nueva_no_cancela_la_vigente_firmada_por_otro_emisor(): void
    {
        $cookie = $this->unlockEfirma();
        $c = $this->consultaPropia();
        $this->signing($cookie)->postJson(route('issued-documents.study-order', $c))->assertOk();
        // La vigente la firmó otro médico (el titular, por ejemplo); se simula reasignando el emisor.
        $previa = IssuedDocument::sole();
        DB::table('issued_documents')->where('id', $previa->id)->update(['issuer_user_id' => $this->otro->id]);

        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Gabinete', 'content' => 'Radiografía de tórax PA']);
        $this->signing($cookie)->postJson(route('issued-documents.study-order', $c))->assertStatus(422)->assertJsonValidationErrors('documento');

        $this->assertFalse($previa->fresh()->isCancelled());
        $this->assertSame(1, IssuedDocument::count());
    }

    public function test_h12_el_mismo_emisor_si_sustituye_su_orden(): void
    {
        $cookie = $this->unlockEfirma();
        $c = $this->consultaPropia();
        $this->signing($cookie)->postJson(route('issued-documents.study-order', $c))->assertOk();
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Gabinete', 'content' => 'Radiografía de tórax PA']);

        $this->signing($cookie)->postJson(route('issued-documents.study-order', $c))->assertOk();

        $this->assertSame(1, IssuedDocument::where('status', IssuedDocument::STATUS_CANCELLED)->count());
    }
}

<?php

namespace Tests\Feature\Compliance;

use App\Ai\Tools\PatientContextTool;
use App\Http\Resources\ConsultationResource;
use App\Models\BiosignalStudy;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\RadiologyReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Ai\Tools\Request as ToolRequest;
use Spatie\Permission\Models\Role;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * Fase 0 del programa Cumplimiento 2026 (2026-10-19): fallas que afectaban a todos los médicos y pacientes.
 */
class Fase0CorreccionesUrgentesTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        Role::findOrCreate('Paciente', 'web');
        Role::findOrCreate('Asistente', 'web');
    }

    private function consultationWithSoap(): Consultation
    {
        return Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id, 'consulted_at' => '2026-10-10 13:09:00',
            'reason' => 'Control', 'subjective' => 'NOTA-SUBJETIVA-PRIVADA',
            'assessment' => 'ANALISIS-PRIVADO', 'plan' => 'PLAN-PRIVADO',
        ]);
    }

    public function test_el_mip_del_paciente_no_recibe_notas_soap(): void
    {
        $this->consultationWithSoap();

        $forPatient = (new PatientContextTool($this->patient, $this->doctor, forPatient: true))
            ->handle(new ToolRequest(['section' => 'consultas']));
        $forDoctor = (new PatientContextTool($this->patient, $this->doctor))
            ->handle(new ToolRequest(['section' => 'consultas']));

        foreach (['NOTA-SUBJETIVA-PRIVADA', 'ANALISIS-PRIVADO', 'PLAN-PRIVADO'] as $secret) {
            $this->assertStringNotContainsString($secret, $forPatient);
            $this->assertStringContainsString($secret, $forDoctor);
        }
        $this->assertStringContainsString('Control', $forPatient);
    }

    public function test_usuario_medico_y_paciente_ve_su_consulta_como_paciente(): void
    {
        $c = $this->consultationWithSoap();
        $user = User::factory()->create();
        $user->assignRole('Médico');
        $user->assignRole('Paciente');
        $this->patient->forceFill(['user_id' => $user->id])->save();

        $request = Request::create('/');
        $request->setUserResolver(fn () => $user);
        $data = json_encode((new ConsultationResource($c))->toArray($request));

        $this->assertStringNotContainsString('NOTA-SUBJETIVA-PRIVADA', $data);
        $this->assertStringNotContainsString('PLAN-PRIVADO', $data);
    }

    public function test_paciente_no_ve_consulta_de_otro_expediente_por_el_resource(): void
    {
        $c = $this->consultationWithSoap();
        $other = User::factory()->create();
        $other->assignRole('Paciente');

        $request = Request::create('/');
        $request->setUserResolver(fn () => $other);

        $this->assertSame(['error' => 'Unauthorized'], (new ConsultationResource($c))->toArray($request));
    }

    public function test_la_evaluacion_simulada_de_bioseñales_no_se_muestra(): void
    {
        $study = BiosignalStudy::create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'file_type' => 'edf',
            'status' => 'ready', 'processed_data' => '{"channels":[]}', 'uploaded_by' => $this->doctor->id,
            'original_filename' => 'x.edf', 'storage_path' => 'x', 'size_bytes' => 1,
            'ai_evaluation' => ['summary' => 'Registro dentro de límites normales', 'model' => 'Gemini 2.0 Flash (simulado)'],
        ]);

        $this->assertNull($study->realAiEvaluation());
        $this->actingAs($this->doctor)
            ->postJson("/clinical/patients/{$this->patient->id}/biosignals/{$study->id}/ai-evaluation")
            ->assertStatus(422)
            ->assertJsonMissing(['summary' => 'Registro dentro de límites normales']);
    }

    private function radiologyReport(Patient $patient): RadiologyReport
    {
        return RadiologyReport::create([
            'organization_id' => $patient->organization_id, 'patient_id' => $patient->id, 'generated_by' => 'ai',
            'status' => 'draft', 'modality' => 'MG', 'findings_text' => 'H', 'impression_text' => 'I',
        ]);
    }

    public function test_solo_un_medico_firma_el_informe_de_radiologia_y_del_mismo_paciente(): void
    {
        $report = $this->radiologyReport($this->patient);
        $url = fn (Patient $p, RadiologyReport $r) => "/clinical/patients/{$p->id}/radiology-reports/{$r->id}/sign";

        // Informe de OTRO paciente pasado por la URL de uno visible: 404.
        $otherPatient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $foreign = $this->radiologyReport($otherPatient);
        $this->actingAs($this->doctor)->postJson($url($this->patient, $foreign))->assertNotFound();

        $this->actingAs($this->doctor)->postJson($url($this->patient, $report))->assertOk();
        $this->assertSame('signed', $report->fresh()->status);

        // Ya firmado: no se vuelve a firmar.
        $this->actingAs($this->doctor)->postJson($url($this->patient, $report))->assertStatus(422);
    }

    public function test_asignar_portal_manda_enlace_de_un_solo_uso_y_no_contraseña(): void
    {
        $this->patient->forceFill(['mobile_phone' => '6141234567', 'email' => 'paciente.prueba@example.com'])->save();

        $response = $this->actingAs($this->doctor)
            ->postJson("/clinical/patients/{$this->patient->id}/assign-account")
            ->assertOk()
            ->assertJsonMissingPath('credentials.temporary_password');

        $link = $response->json('credentials.activation_url');
        $this->assertStringContainsString('/portal/activar/', $link);
        $this->assertStringContainsString(urlencode('/portal/activar/'), $response->json('whatsapp_url'));

        $user = User::where('email', 'paciente.prueba@example.com')->firstOrFail();
        $this->assertNull($user->password_changed_at);

        $this->get($link)->assertOk();
        $this->post($link, ['password' => 'Nueva-Clave-2026!', 'password_confirmation' => 'Nueva-Clave-2026!'])
            ->assertRedirect(route('v2.portal.index'));
        $this->assertTrue(Hash::check('Nueva-Clave-2026!', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->password_changed_at);

        // Un solo uso: el mismo enlace ya no cambia la contraseña.
        auth()->logout();
        $this->post($link, ['password' => 'Otra-Clave-2026!', 'password_confirmation' => 'Otra-Clave-2026!'])
            ->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('Nueva-Clave-2026!', $user->fresh()->password));
    }

    public function test_el_enlace_de_activacion_alterado_se_rechaza(): void
    {
        $user = User::factory()->create();
        $this->get("/portal/activar/{$user->id}/token-falso")->assertForbidden();
    }
}

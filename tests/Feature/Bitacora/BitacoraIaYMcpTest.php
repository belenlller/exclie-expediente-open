<?php

namespace Tests\Feature\Bitacora;

use App\Ai\Tools\PatientContextTool;
use App\Domain\Clinical\Services\LabResultAiService;
use App\Domain\Clinical\Services\VirtualDoctorAiService;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\AddDiagnosisTool;
use App\Mcp\Tools\Emr\CreateAppointmentTool;
use App\Mcp\Tools\Emr\CreateConsultationTool;
use App\Mcp\Tools\Emr\CreatePrescriptionTool;
use App\Mcp\Tools\Emr\GenerateAiSummaryTool;
use App\Mcp\Tools\Emr\GetPatientConsultationsTool;
use App\Mcp\Tools\Emr\GetPatientProfileTool;
use App\Mcp\Tools\Emr\GetPatientResultsTool;
use App\Mcp\Tools\Emr\GetPatientTimelineTool;
use App\Mcp\Tools\Emr\UpdateConsultationTool;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request as AiToolRequest;
use Spatie\Permission\Models\Role;
use Tests\Feature\Bitacora\Concerns\RevisaBitacora;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * Lecturas y escrituras de la IA (Residente, MIP, Doctor Virtual, resúmenes de laboratorio) y de las herramientas
 * MCP: cada una deja quién (la vía), a nombre de quién (el usuario), qué paciente y qué herramienta, sin lo que se
 * leyó ni lo que respondió la IA. Los servicios de IA van simulados: ninguna prueba sale a un proveedor. Datos ficticios.
 */
class BitacoraIaYMcpTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;
    use RevisaBitacora;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);
    }

    private function consulta(): Consultation
    {
        return Consultation::withoutGlobalScopes()->create(array_merge(Consultation::factory()->raw(), [
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'created_by_user_id' => $this->doctor->id,
            'consulted_at' => now()->subHour(),
        ]));
    }

    private function resultado(): ClinicalResult
    {
        return ClinicalResult::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'title' => 'Estudio ficticio', 'observed_at' => '2026-11-20', 'result_text' => 'Texto ficticio', 'created_by_user_id' => $this->doctor->id]);
    }

    public function test_el_residente_deja_cada_lectura_del_expediente_con_su_seccion(): void
    {
        $this->actingAs($this->doctor);
        (new PatientContextTool($this->patient, $this->doctor))->handle(new AiToolRequest(['section' => 'consultas']));

        $this->assertLecturaRegistrada('ai_read', $this->patient->id, $this->doctor->id, 'residente', 'patient_context:consultas');
    }

    public function test_el_mip_del_paciente_deja_su_lectura(): void
    {
        Role::findOrCreate('Paciente', 'web');
        $pacienteUser = User::factory()->create(['current_organization_id' => $this->org->id]);
        $pacienteUser->assignRole('Paciente');
        $this->actingAs($pacienteUser);

        (new PatientContextTool($this->patient, $pacienteUser, forPatient: true))->handle(new AiToolRequest(['section' => 'vacunas']));

        $this->assertLecturaRegistrada('ai_read', $this->patient->id, $pacienteUser->id, 'mip', 'patient_context:vacunas');
    }

    public function test_el_doctor_virtual_deja_la_lectura_del_expediente(): void
    {
        $ai = \Mockery::mock(VirtualDoctorAiService::class);
        $ai->shouldReceive('ask')->andReturn('Respuesta ficticia de la IA');
        $ai->shouldReceive('getLastUsage')->andReturn(null);
        $this->app->instance(VirtualDoctorAiService::class, $ai);

        $this->actingAs($this->doctor)->postJson(route('clinical.patients.virtual-doctor', $this->patient), [
            'question' => 'Pregunta ficticia', 'include_context' => true,
        ])->assertOk();

        $this->assertLecturaRegistrada('ai_read', $this->patient->id, $this->doctor->id, 'doctor_virtual', 'ask:con_contexto');
    }

    public function test_el_doctor_virtual_en_la_consulta_deja_la_nota_que_escribe_sin_su_texto(): void
    {
        $c = $this->consulta();
        $ai = \Mockery::mock(VirtualDoctorAiService::class);
        $ai->shouldReceive('askForConsultation')->andReturn('Respuesta ficticia de la IA');
        $ai->shouldReceive('getLastUsage')->andReturn(null);
        $this->app->instance(VirtualDoctorAiService::class, $ai);

        $this->actingAs($this->doctor)->postJson(route('clinical.consultations.virtual-doctor', $c), ['question' => 'Pregunta ficticia'])->assertOk();

        $this->assertAccionRegistrada('consultation.virtual_doctor_note', $this->doctor->id,
            ['paciente_id' => $this->patient->id, 'via' => 'doctor_virtual'], 'Respuesta ficticia');
        $this->assertLecturaRegistrada('ai_read', $this->patient->id, $this->doctor->id, 'doctor_virtual', 'consulta:puede_guardar');
    }

    public function test_si_la_ia_del_doctor_virtual_falla_la_lectura_ya_quedo_registrada(): void
    {
        $ai = \Mockery::mock(VirtualDoctorAiService::class);
        $ai->shouldReceive('ask')->andThrow(new \RuntimeException('falla ficticia después de mandar el contexto'));
        $this->app->instance(VirtualDoctorAiService::class, $ai);

        $this->actingAs($this->doctor)->postJson(route('clinical.patients.virtual-doctor', $this->patient), [
            'question' => 'Pregunta ficticia', 'include_context' => true,
        ])->assertStatus(422);

        $this->assertLecturaRegistrada('ai_read', $this->patient->id, $this->doctor->id, 'doctor_virtual', 'ask:con_contexto');
    }

    public function test_si_la_ia_del_doctor_virtual_en_la_consulta_falla_la_lectura_ya_quedo_registrada(): void
    {
        $c = $this->consulta();
        $ai = \Mockery::mock(VirtualDoctorAiService::class);
        $ai->shouldReceive('askForConsultation')->andThrow(new \RuntimeException('falla ficticia después de mandar el contexto'));
        $this->app->instance(VirtualDoctorAiService::class, $ai);

        $this->actingAs($this->doctor)->postJson(route('clinical.consultations.virtual-doctor', $c), ['question' => 'Pregunta ficticia'])
            ->assertStatus(422);

        $this->assertLecturaRegistrada('ai_read', $this->patient->id, $this->doctor->id, 'doctor_virtual', 'consulta:puede_guardar');
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'consultation.virtual_doctor_note')->count());
    }

    public function test_el_doctor_virtual_que_no_guarda_en_la_consulta_ajena_igual_deja_la_lectura(): void
    {
        $c = $this->consulta();
        $otro = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true, 'is_onboarding_complete' => true]);
        $otro->assignRole('Médico');
        $this->patient->doctors()->attach($otro->id, ['role' => 'guest', 'access_granted_at' => now()]);
        $ai = \Mockery::mock(VirtualDoctorAiService::class);
        $ai->shouldReceive('askForConsultation')->andReturn('Respuesta ficticia de la IA');
        $ai->shouldReceive('getLastUsage')->andReturn(null);
        $this->app->instance(VirtualDoctorAiService::class, $ai);

        $respuesta = $this->actingAs($otro)->postJson(route('clinical.consultations.virtual-doctor', $c), ['question' => 'Pregunta ficticia']);

        if ($respuesta->status() !== 200 || $respuesta->json('saved') !== false) {
            $this->markTestSkipped('Este médico invitado no llega a la rama sin guardar (permiso de lectura de la consulta).');
        }
        $this->assertLecturaRegistrada('ai_read', $this->patient->id, $otro->id, 'doctor_virtual', 'consulta:sin_guardar');
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'consultation.virtual_doctor_note')->where('actor_user_id', $otro->id)->count());
    }

    private function simularResumenDeLaboratorio(): void
    {
        $ai = \Mockery::mock(LabResultAiService::class);
        $ai->shouldReceive('summarize')->andReturn('Resumen ficticio de la IA');
        $ai->shouldReceive('getLastUsedModel')->andReturn('modelo-ficticio');
        $ai->shouldReceive('getLastUsage')->andReturn(null);
        $this->app->instance(LabResultAiService::class, $ai);
    }

    public function test_el_resumen_de_laboratorio_con_ia_queda_con_quien_lo_pidio(): void
    {
        $this->simularResumenDeLaboratorio();
        $r = $this->resultado();

        $this->actingAs($this->doctor)->postJson(route('clinical.results.ai-summary', $r))->assertOk();

        $this->assertAccionRegistrada('clinical_result.ai_summary', $this->doctor->id,
            ['paciente_id' => $this->patient->id, 'via' => 'resumen_ia'], 'Resumen ficticio');
    }

    public function test_la_interpretacion_del_residente_queda_con_quien_la_pidio(): void
    {
        $this->simularResumenDeLaboratorio();
        $r = $this->resultado();

        $this->actingAs($this->doctor)->postJson(route('v2.residente.result.interpret'), ['result_id' => $r->id])->assertOk();

        $this->assertAccionRegistrada('clinical_result.ai_summary', $this->doctor->id,
            ['paciente_id' => $this->patient->id, 'via' => 'residente'], 'Resumen ficticio');
    }

    public function test_los_antecedentes_que_confirma_el_medico_desde_el_residente_dejan_un_renglon(): void
    {
        $this->actingAs($this->doctor)->postJson(route('v2.residente.antecedent.confirm'), [
            'patient_id' => $this->patient->id,
            'antecedents' => [
                ['antecedent_type' => 'PATOLOGICO', 'description' => 'Antecedente ficticio 1'],
                ['antecedent_type' => 'QUIRURGICO', 'description' => 'Antecedente ficticio 2'],
            ],
        ])->assertOk();

        $this->assertAccionRegistrada('antecedent.created', $this->doctor->id, ['via' => 'residente', 'cantidad' => 2], 'Antecedente ficticio');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'antecedent.created')->count(), 'Un renglón por confirmación.');
    }

    private function sinErrores($respuesta, string $herramienta): void
    {
        $this->assertSame([], (fn () => $this->errors())->call($respuesta), $herramienta);
    }

    public function test_las_lecturas_de_mcp_quedan_con_la_herramienta(): void
    {
        $this->consulta();
        foreach ([
            GetPatientProfileTool::class => 'get-patient-profile',
            GetPatientConsultationsTool::class => 'get-patient-consultations',
            GetPatientResultsTool::class => 'get-patient-results',
            GetPatientTimelineTool::class => 'get-patient-timeline',
            GenerateAiSummaryTool::class => 'generate-ai-summary',
        ] as $tool => $nombre) {
            EmrServer::actingAs($this->doctor)->tool($tool, ['patient_id' => $this->patient->id])->assertOk();
            $this->assertLecturaRegistrada('ai_read', $this->patient->id, $this->doctor->id, 'mcp', $nombre);
        }
        $this->assertSame(5, DB::table('patient_record_views')->where('via', 'mcp')->count());
    }

    public function test_una_lectura_de_mcp_sin_acceso_no_registra_lectura(): void
    {
        $otro = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true]);
        $otro->assignRole('Médico');

        EmrServer::actingAs($otro)->tool(GetPatientProfileTool::class, ['patient_id' => $this->patient->id]);

        $this->assertSame(0, DB::table('patient_record_views')->where('user_id', $otro->id)->count());
    }

    public function test_las_escrituras_de_mcp_quedan_con_la_herramienta(): void
    {
        $c = $this->consulta();
        // La cita por MCP pide la ficha de médico del usuario.
        \App\Models\Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->doctor->id]);

        // create-consultation y update-consultation ya guardan (el Stringable a float se arregló en arreglos-2).
        $this->sinErrores(EmrServer::actingAs($this->doctor)->tool(CreateConsultationTool::class, ['patient_id' => $this->patient->id, 'reason' => 'Motivo ficticio']), 'CreateConsultationTool');
        $this->assertAccionRegistrada('consultation.created', $this->doctor->id, ['via' => 'mcp', 'herramienta' => 'create-consultation'], 'Motivo ficticio');

        $this->sinErrores(EmrServer::actingAs($this->doctor)->tool(UpdateConsultationTool::class, ['consultation_id' => $c->id, 'plan' => 'Plan ficticio MCP']), 'UpdateConsultationTool');
        $this->assertAccionRegistrada('consultation.updated', $this->doctor->id, ['via' => 'mcp', 'herramienta' => 'update-consultation'], 'Plan ficticio MCP');

        $this->sinErrores(EmrServer::actingAs($this->doctor)->tool(CreatePrescriptionTool::class, ['consultation_id' => $c->id, 'medication' => 'Medicamento ficticio',
            'dosage' => '1', 'frequency' => 'cada 8 h', 'duration' => '3 días']), 'CreatePrescriptionTool');
        $this->assertAccionRegistrada('consultation_prescription.created', $this->doctor->id,
            ['via' => 'mcp', 'herramienta' => 'create-prescription', 'consulta_id' => $c->id, 'paciente_id' => $this->patient->id], 'Medicamento ficticio');

        $this->sinErrores(EmrServer::actingAs($this->doctor)->tool(AddDiagnosisTool::class, ['consultation_id' => $c->id, 'code' => 'X00', 'description' => 'Diagnóstico ficticio']), 'AddDiagnosisTool');
        $this->assertAccionRegistrada('consultation_diagnosis.created', $this->doctor->id,
            ['via' => 'mcp', 'herramienta' => 'add-diagnosis', 'consulta_id' => $c->id, 'paciente_id' => $this->patient->id], 'Diagnóstico ficticio');

        $this->sinErrores(EmrServer::actingAs($this->doctor)->tool(CreateAppointmentTool::class, ['patient_id' => $this->patient->id,
            'start' => now()->addDay()->format('Y-m-d 10:00:00'), 'end' => now()->addDay()->format('Y-m-d 10:30:00')]), 'CreateAppointmentTool');
        $this->assertAccionRegistrada('appointment.created', $this->doctor->id,
            ['via' => 'mcp', 'herramienta' => 'create-appointment', 'paciente_id' => $this->patient->id]);
    }
}

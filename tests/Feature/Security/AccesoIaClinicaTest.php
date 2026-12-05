<?php

namespace Tests\Feature\Security;

use App\Ai\Agents\ResidenteExpediente;
use App\Ai\Tools\PatientContextTool;
use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\Clinical\Actions\GetPatientContextAction;
use App\Domain\Clinical\Services\ClinicalAiAccess;
use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Domain\Clinical\Services\LabResultAiService;
use App\Domain\Clinical\Services\MedGemaService;
use App\Domain\Clinical\Services\VirtualDoctorAiService;
use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\GetPatientConsultationsTool;
use App\Mcp\Tools\Emr\GetPatientTimelineTool;
use App\Models\AiModel;
use App\Models\AiWallet;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\DermatomeAssessment;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Tools\Request as ToolRequest;
use Laravel\Sanctum\Sanctum;

/**
 * Revisión de acceso a la IA del EMR (2026-11-28): una función de IA que recibe datos de un paciente exige (a) un rol
 * clínico autorizado para esa función y (b) que el usuario vea a ese paciente y esas consultas con la misma regla que
 * en pantalla (ClinicalAiAccess). Las funciones sin pantalla se conservan, solo para médicos.
 *
 * Escenario de AccesoConsultasTestCase (datos ficticios): la médica A es titular y autora de una consulta con SOAP; el
 * médico B ve al paciente como invitado sin view_all_consultations. Aquí se agregan, en la organización A, una
 * asistente y una enfermera del equipo de la médica A, un Administrador sin rol clínico y la cuenta de paciente del
 * propio paciente. Ninguna prueba llama a un proveedor de IA: agentes con fake de laravel/ai, servicios simulados y
 * Http::preventStrayRequests().
 */
class AccesoIaClinicaTest extends AccesoConsultasTestCase
{
    private const ANALISIS = 'ANALISIS-FICTICIO-DE-A';

    private User $asistenteA;

    private User $enfermeraA;

    private User $adminA;

    private User $pacienteUser;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        // Igual que AiComplianceTest: Vertex «configurado» con token de prueba, nada sale a la red.
        config([
            'ai_phi.vertex.project' => 'test-project',
            'ai_phi.vertex.enabled' => true,
            'ai_phi.allow_direct_fallback' => false,
            'ai.providers.vertex-anthropic.project' => 'test-project',
            'services.anthropic.api_key' => null,
        ]);
        Cache::put('residente.vertex_token', 'fake-token', 3600);
        Cache::put('residente.vertex_anthropic_ok', true, 3600);

        DB::table('consultations')->where('id', $this->consulta->id)->update(['assessment' => self::ANALISIS]);

        $this->asistenteA = $this->usuario('asistente-a', 'Asistente', $this->orgA);
        $this->enfermeraA = $this->usuario('enfermera-a', 'Enfermería', $this->orgA);
        $this->adminA = $this->usuario('admin-a', 'Administrador', $this->orgA);
        $this->alEquipoDe($this->medicaA, $this->asistenteA, $this->orgA);
        $this->alEquipoDe($this->medicaA, $this->enfermeraA, $this->orgA);

        $this->pacienteUser = $this->usuario('paciente', 'Paciente', $this->orgA);
        DB::table('patients')->where('id', $this->paciente->id)->update(['user_id' => $this->pacienteUser->id]);
    }

    // ── (a) Funciones sin pantalla: solo médicos ─────────────────────────────────────────────────────────────────

    public function test_medgema_rechaza_a_quien_no_es_medico_y_pide_sesion(): void
    {
        $this->simularMedGema();

        foreach ([$this->pacienteUser, $this->asistenteA, $this->enfermeraA, $this->adminA] as $u) {
            $this->actingAs($u)->postJson('/medgema/analyze', ['reason' => 'Dolor ficticio'])
                ->assertForbidden()
                ->assertJsonPath('message', ClinicalAiAccess::MSG_DOCTOR);
        }

        $this->app['auth']->forgetGuards();
        $this->postJson('/medgema/analyze', ['reason' => 'Dolor ficticio'])->assertUnauthorized();
    }

    public function test_medgema_sigue_disponible_para_el_medico(): void
    {
        $this->simularMedGema();

        $this->actingAs($this->medicaA)->postJson('/medgema/analyze', ['reason' => 'Dolor ficticio'])
            ->assertOk()
            ->assertJsonPath('analysis', 'ANALISIS-SIMULADO');
    }

    public function test_sugerencia_diagnostica_rechaza_a_quien_no_es_medico_antes_que_el_saldo(): void
    {
        foreach ([$this->pacienteUser, $this->asistenteA, $this->enfermeraA, $this->adminA] as $u) {
            AiWallet::create(['user_id' => $u->id, 'balance' => 100, 'grace_limit' => -500]);
            $this->actingAs($u)->postJson('/api/v2/ai/diagnostico', ['sintomas' => 'Tos ficticia'])
                ->assertForbidden()
                ->assertJsonPath('message', ClinicalAiAccess::MSG_DOCTOR);
        }

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v2/ai/diagnostico', ['sintomas' => 'Tos ficticia'])->assertUnauthorized();
    }

    public function test_sugerencia_diagnostica_exige_ver_al_paciente_que_nombra_sin_delatar_si_existe(): void
    {
        $this->modeloDelProxy();
        foreach ([$this->medicoZ, $this->medicaA] as $u) {
            AiWallet::create(['user_id' => $u->id, 'balance' => 100, 'grace_limit' => -500]);
        }
        $sinAcceso = $this->usuario('medico-sin-acceso', 'Médico', $this->orgA);
        AiWallet::create(['user_id' => $sinAcceso->id, 'balance' => 100, 'grace_limit' => -500]);

        // Médico de otro establecimiento, médico del mismo sin acceso a ese paciente, y un id que no existe: mismo 403.
        foreach ([[$this->medicoZ, $this->paciente->id], [$sinAcceso, $this->paciente->id], [$this->medicaA, 999999]] as [$u, $id]) {
            $this->actingAs($u)->postJson('/api/v2/ai/diagnostico', ['sintomas' => 'Tos ficticia', 'paciente_id' => $id])
                ->assertForbidden()
                ->assertJsonPath('message', ConsultationAccessGuard::PATIENT_NOT_VISIBLE);
        }

        // La titular pasa las dos barreras y llega al proveedor (simulado: Vertex no configurado para el proxy, 503).
        $this->actingAs($this->medicaA)->postJson('/api/v2/ai/diagnostico', ['sintomas' => 'Tos ficticia', 'paciente_id' => $this->paciente->id])
            ->assertStatus(503)
            ->assertJsonPath('error', 'ai_provider_error');
    }

    // ── (a) Residente del expediente: personal clínico ───────────────────────────────────────────────────────────

    public function test_residente_del_expediente_rechaza_asistente_y_administrador_sin_llamar_al_modelo(): void
    {
        ResidenteExpediente::fake(['no debería responder']);

        foreach ([$this->asistenteA, $this->adminA] as $u) {
            $this->actingAs($u)->postJson(route('v2.residente.chat'), [
                'message' => 'resume el caso', 'scope' => 'expediente', 'patient_id' => $this->paciente->id,
            ])->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);
        }

        // Sin delatar si el paciente existe: el mismo 403 con un id inexistente.
        $this->actingAs($this->asistenteA)->postJson(route('v2.residente.chat'), [
            'message' => 'resume el caso', 'scope' => 'expediente', 'patient_id' => 999999,
        ])->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);

        ResidenteExpediente::assertNeverPrompted();
    }

    public function test_residente_del_expediente_sigue_para_la_titular_y_la_enfermera_de_su_equipo(): void
    {
        ResidenteExpediente::fake(['respuesta ficticia', 'respuesta ficticia']);

        foreach ([$this->medicaA, $this->enfermeraA] as $u) {
            $r = $this->actingAs($u)->postJson(route('v2.residente.chat'), [
                'message' => 'resume el caso', 'scope' => 'expediente', 'patient_id' => $this->paciente->id,
            ]);
            $r->assertOk();
            $r->streamedContent();
        }
    }

    public function test_residente_del_expediente_sigue_negando_al_medico_de_otro_establecimiento_y_al_que_no_ve_al_paciente(): void
    {
        ResidenteExpediente::fake(['no debería responder']);
        $sinAcceso = $this->usuario('medico-sin-acceso', 'Médico', $this->orgA);

        foreach ([$this->medicoZ, $sinAcceso] as $u) {
            $this->actingAs($u)->postJson(route('v2.residente.chat'), [
                'message' => 'resume el caso', 'scope' => 'expediente', 'patient_id' => $this->paciente->id,
            ])->assertNotFound();
        }

        ResidenteExpediente::assertNeverPrompted();
    }

    public function test_el_consultorio_del_residente_sigue_abierto_a_la_asistente(): void
    {
        \App\Ai\Agents\ResidenteConsultorio::fake(['respuesta ficticia']);

        $r = $this->actingAs($this->asistenteA)->postJson(route('v2.residente.chat'), [
            'message' => '¿quién viene hoy?', 'scope' => 'consultorio',
        ]);
        $r->assertOk();
        $r->streamedContent();
    }

    public function test_borradores_del_residente_rechazan_asistente_y_administrador(): void
    {
        foreach ([$this->asistenteA, $this->adminA] as $u) {
            $this->actingAs($u)->postJson(route('v2.residente.consultation.confirm'), [
                'patient_id' => $this->paciente->id, 'reason' => 'Consulta ficticia',
                'diagnoses' => [['code_system' => 'icd10', 'code' => 'Z00', 'description' => 'Control ficticio']],
            ])->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);

            $this->actingAs($u)->postJson(route('v2.residente.antecedent.confirm'), [
                'patient_id' => $this->paciente->id,
                'antecedents' => [['antecedent_type' => 'PATOLOGICO', 'description' => 'Antecedente ficticio']],
            ])->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);

            $this->actingAs($u)->postJson(route('v2.residente.prescription.confirm'), [
                'patient_id' => $this->paciente->id, 'consultation_id' => $this->consulta->id,
                'prescriptions' => [['medication' => 'Ficticio', 'dosage' => '1', 'frequency' => 'c/8 h', 'duration' => '3 días']],
            ])->assertForbidden();

            $this->actingAs($u)->postJson(route('v2.residente.study-order.confirm'), [
                'patient_id' => $this->paciente->id, 'consultation_id' => $this->consulta->id,
                'study_orders' => [['study_name' => 'Estudio ficticio']],
            ])->assertForbidden();
        }

        $this->assertSame(1, Consultation::withoutGlobalScopes()->where('patient_id', $this->paciente->id)->count());
        $this->assertSame(0, DB::table('patient_antecedents')->where('patient_id', $this->paciente->id)->count());
    }

    public function test_borrador_de_consulta_sigue_para_la_titular_y_la_enfermera_de_su_equipo(): void
    {
        foreach ([$this->medicaA, $this->enfermeraA] as $u) {
            $this->actingAs($u)->postJson(route('v2.residente.consultation.confirm'), [
                'patient_id' => $this->paciente->id, 'reason' => 'Consulta ficticia',
            ])->assertOk()->assertJsonPath('success', true);
        }

        $this->assertSame(3, Consultation::withoutGlobalScopes()->where('patient_id', $this->paciente->id)->count());
    }

    public function test_interpretar_resultado_por_el_residente_exige_rol_clinico(): void
    {
        $resultado = $this->resultadoConResumen();

        $this->actingAs($this->asistenteA)->postJson(route('v2.residente.result.interpret'), ['result_id' => $resultado->id])
            ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);

        $this->actingAs($this->medicaA)->postJson(route('v2.residente.result.interpret'), ['result_id' => $resultado->id])
            ->assertOk()->assertJsonPath('summary', 'RESUMEN-GUARDADO');
    }

    // ── (b) Lo que no se ve en pantalla tampoco se lee por la IA ─────────────────────────────────────────────────

    public function test_el_residente_no_entrega_al_medico_sin_view_all_las_consultas_de_otra_medica(): void
    {
        $propia = $this->nuevaConsulta($this->medicoB, null, ['reason' => 'MOTIVO-PROPIO-DE-B', 'subjective' => 'SOAP-DE-B']);

        $this->actingAs($this->medicoB);
        $out = (new PatientContextTool($this->paciente, $this->medicoB))->handle(new ToolRequest(['section' => 'consultas']));

        $this->assertStringNotContainsString(self::SOAP, $out);
        $this->assertStringNotContainsString(self::ANALISIS, $out);
        $this->assertStringContainsString('MOTIVO-PROPIO-DE-B', $out);
        $this->assertStringContainsString('"id":'.$propia->id, $out);
    }

    public function test_el_residente_entrega_todas_las_consultas_a_quien_si_las_ve_en_pantalla(): void
    {
        $this->actingAs($this->medicaA);
        $out = (new PatientContextTool($this->paciente, $this->medicaA))->handle(new ToolRequest(['section' => 'consultas']));

        $this->assertStringContainsString(self::SOAP, $out);
    }

    public function test_el_mip_del_paciente_sigue_viendo_sus_propias_consultas(): void
    {
        $this->actingAs($this->pacienteUser);
        $out = (new PatientContextTool($this->paciente, $this->pacienteUser, forPatient: true))
            ->handle(new ToolRequest(['section' => 'consultas']));

        $this->assertStringContainsString('"fecha"', $out);
        $this->assertStringNotContainsString(self::SOAP, $out);
    }

    public function test_el_medico_virtual_del_expediente_pide_solo_las_consultas_propias_sin_view_all(): void
    {
        $this->mock(VirtualDoctorAiService::class, function ($m) {
            $m->shouldReceive('ask')
                ->withArgs(fn ($q, $p, $ctx, $owner = 'sin-filtro') => $owner === $this->medicoB->id)
                ->once()->andReturn('Respuesta ficticia');
            $m->shouldReceive('getLastUsage')->andReturn(null);
            $m->shouldReceive('getLastUsedModel')->andReturn(null);
        });

        $this->actingAs($this->medicoB)
            ->postJson(route('clinical.patients.virtual-doctor', $this->paciente), ['question' => '¿diferenciales?', 'include_context' => true])
            ->assertOk()->assertJsonPath('answer', 'Respuesta ficticia');
    }

    public function test_el_medico_virtual_del_expediente_no_filtra_a_la_titular(): void
    {
        $this->mock(VirtualDoctorAiService::class, function ($m) {
            $m->shouldReceive('ask')
                ->withArgs(fn ($q, $p, $ctx, $owner = 'sin-filtro') => $owner === null)
                ->once()->andReturn('Respuesta ficticia');
            $m->shouldReceive('getLastUsage')->andReturn(null);
            $m->shouldReceive('getLastUsedModel')->andReturn(null);
        });

        $this->actingAs($this->medicaA)
            ->postJson(route('clinical.patients.virtual-doctor', $this->paciente), ['question' => '¿diferenciales?', 'include_context' => true])
            ->assertOk();
    }

    public function test_el_servicio_del_medico_virtual_deja_fuera_las_consultas_ajenas(): void
    {
        $this->nuevaConsulta($this->medicoB, null, ['reason' => 'MOTIVO-PROPIO-DE-B']);
        $servicio = new VirtualDoctorAiService;
        $cargar = fn ($paciente, $dueno) => (fn () => $this->loadRecentConsultationsForPatient($paciente, $dueno))->call($servicio);

        $this->assertSame(['MOTIVO-PROPIO-DE-B'], $cargar($this->paciente, $this->medicoB->id)->pluck('reason')->all());
        $this->assertCount(2, $cargar($this->paciente, null));
    }

    public function test_el_contexto_del_dictado_por_voz_no_trae_consultas_ajenas(): void
    {
        $this->actingAs($this->medicoB);
        $this->assertCount(0, app(GetPatientContextAction::class)($this->paciente->id, $this->medicoB)['previous_consultations']);

        $this->actingAs($this->medicaA);
        $this->assertCount(1, app(GetPatientContextAction::class)($this->paciente->id, $this->medicaA)['previous_consultations']);
    }

    public function test_las_herramientas_mcp_no_entregan_consultas_que_el_medico_no_ve_en_pantalla(): void
    {
        EmrServer::actingAs($this->medicoB)
            ->tool(GetPatientConsultationsTool::class, ['patient_id' => $this->paciente->id])
            ->assertHasNoErrors()
            ->assertDontSee(self::SOAP);
        EmrServer::actingAs($this->medicoB)
            ->tool(GetPatientTimelineTool::class, ['patient_id' => $this->paciente->id])
            ->assertHasNoErrors()
            ->assertDontSee(self::ANALISIS);

        EmrServer::actingAs($this->medicaA)
            ->tool(GetPatientConsultationsTool::class, ['patient_id' => $this->paciente->id])
            ->assertSee(self::SOAP);
        EmrServer::actingAs($this->medicaA)
            ->tool(GetPatientTimelineTool::class, ['patient_id' => $this->paciente->id])
            ->assertSee(self::ANALISIS);
    }

    // ── (a) MCP y WebMCP: el token de la app del paciente no entra ───────────────────────────────────────────────

    public function test_el_servidor_mcp_clinico_rechaza_el_token_del_paciente_y_exige_sesion(): void
    {
        $listar = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => []];

        $this->postJson('/mcp/emr', $listar)->assertUnauthorized();

        // Token de la app del paciente (desde la segunda vuelta, M1b: ningún token sin la habilidad clínica explícita).
        Sanctum::actingAs($this->pacienteUser);
        $this->postJson('/mcp/emr', $listar)->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_TOKEN);

        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenClinico($this->medicaA))->postJson('/mcp/emr', $listar)->assertOk();
    }

    public function test_la_api_webmcp_rechaza_al_paciente_y_filtra_las_consultas_del_medico_sin_view_all(): void
    {
        Sanctum::actingAs($this->pacienteUser);
        $this->getJson('/api/v1/patients/'.$this->paciente->id)
            ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_TOKEN);
        $this->getJson('/api/v1/consultations/search?q=ficticia')->assertForbidden();
        $this->getJson('/api/v1/patients/search?q=ficticio')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenClinico($this->medicoB))->getJson('/api/v1/patients/'.$this->paciente->id)
            ->assertOk()->assertJsonCount(0, 'recent_consultations');

        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenClinico($this->medicaA))->getJson('/api/v1/patients/'.$this->paciente->id)
            ->assertOk()->assertJsonCount(1, 'recent_consultations');
    }

    /** Token personal con la habilidad clínica explícita (hoy ningún flujo del sistema lo emite; solo la prueba). */
    private function tokenClinico(User $u): string
    {
        return $u->createToken('prueba-clinica', [ClinicalAiAccess::TOKEN_ABILITY])->plainTextToken;
    }

    // ── (a) Funciones con pantalla: rol clínico ──────────────────────────────────────────────────────────────────

    public function test_resumen_ia_de_resultado_rechaza_al_administrador_sin_rol_clinico(): void
    {
        $resultado = $this->resultadoConResumen();

        $this->actingAs($this->adminA)->postJson(route('clinical.results.ai-summary', $resultado))
            ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);

        $this->actingAs($this->medicaA)->postJson(route('clinical.results.ai-summary', $resultado))
            ->assertOk()->assertJsonPath('summary', 'RESUMEN-GUARDADO');
    }

    public function test_medico_virtual_rechaza_al_administrador_sin_rol_clinico(): void
    {
        $this->mock(VirtualDoctorAiService::class, function ($m) {
            $m->shouldNotReceive('ask');
            $m->shouldNotReceive('askForConsultation');
        });

        $this->actingAs($this->adminA)
            ->postJson(route('clinical.patients.virtual-doctor', $this->paciente), ['question' => '¿diferenciales?'])
            ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);
        $this->actingAs($this->adminA)
            ->postJson(route('clinical.consultations.virtual-doctor', $this->consulta), ['question' => '¿diferenciales?'])
            ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);
    }

    public function test_radiologia_informes_fenotipo_y_resumen_de_platicas_exigen_rol_clinico(): void
    {
        $rutas = [
            route('clinical.patients.radiology-reports.generate', $this->paciente),
            route('clinical.patients.radiology-reports.combo', $this->paciente),
            route('clinical.consultations.informes.generate', $this->consulta),
            route('v2.ai.phenotype-suggestion'),
            route('v2.ai-transcripts.summarize', [$this->paciente, 'no-existe']),
        ];

        foreach ($rutas as $ruta) {
            $this->actingAs($this->adminA)->postJson($ruta, [])
                ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);
        }

        // La titular pasa la barrera de rol: lo siguiente que la detiene es la validación, la búsqueda o (fenotipo, sin
        // campos obligatorios) el proxy sin modelo sembrado; nunca el rol. Http::preventStrayRequests sigue activo.
        foreach ($rutas as $ruta) {
            $r = $this->actingAs($this->medicaA)->postJson($ruta, []);
            $this->assertNotSame(403, $r->status(), "La titular no debe recibir 403 en {$ruta}");
            $this->assertNotSame(ClinicalAiAccess::MSG_CLINICAL, $r->json('message'));
        }
    }

    public function test_resumen_ia_de_dermatomas_exige_rol_clinico_aunque_haya_pivote(): void
    {
        // Una asistente con fila en doctor_patient (p. ej. porque dio de alta al paciente) pasa la Policy de dermatomas.
        $this->paciente->doctors()->attach($this->asistenteA->id, ['role' => 'guest', 'access_granted_at' => now()]);
        $evaluacion = DermatomeAssessment::create([
            'patient_id' => $this->paciente->id, 'doctor_id' => $this->medicaA->id, 'organization_id' => $this->orgA->id,
            'figure' => 'male', 'event_label' => 'Exploración ficticia', 'source_type' => 'native', 'immutable' => false,
            'ai_summary' => ['summary' => 'RESUMEN-DERMATOMAS', 'model' => 'simulado', 'generated_at' => now()->toIso8601String()],
        ]);

        $this->actingAs($this->asistenteA)->postJson(route('v2.dermatome-assessments.ai-summary', $evaluacion))
            ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);

        $this->actingAs($this->medicaA)->postJson(route('v2.dermatome-assessments.ai-summary', $evaluacion))
            ->assertOk()->assertJsonPath('summary', 'RESUMEN-DERMATOMAS');
    }

    // ── Ayudantes ────────────────────────────────────────────────────────────────────────────────────────────────

    private function simularMedGema(): void
    {
        $this->mock(MedGemaService::class, function ($m) {
            $m->shouldReceive('analyze')->andReturn([
                'success' => true, 'analysis' => 'ANALISIS-SIMULADO', 'model' => 'simulado', 'timestamp' => '2026-11-28T00:00:00Z',
            ]);
            $m->shouldReceive('getLastUsage')->andReturn(null);
        });
    }

    /** Resultado con su resumen IA ya guardado y vigente: el servicio no se llama (y está simulado por si acaso). */
    private function resultadoConResumen(): ClinicalResult
    {
        $this->mock(LabResultAiService::class, fn ($m) => $m->shouldNotReceive('summarize'));

        $resultado = ClinicalResult::withoutGlobalScopes()->create([
            'organization_id' => $this->orgA->id, 'patient_id' => $this->paciente->id, 'title' => 'Resultado ficticio',
            'result_text' => 'Texto ficticio', 'observed_at' => now(), 'created_by_user_id' => $this->medicaA->id,
        ]);
        DB::table('clinical_results')->where('id', $resultado->id)->update([
            'ai_summary_text' => 'RESUMEN-GUARDADO', 'ai_summary_result_text_hash' => hash('sha256', 'Texto ficticio'),
        ]);

        return $resultado->fresh();
    }

    /** Modelo por defecto de la sugerencia diagnóstica, con proveedor «google»: sin Vertex para el proxy da 503. */
    private function modeloDelProxy(): void
    {
        $providerId = DB::table('ai_providers')->where('slug', 'google')->value('id')
            ?? DB::table('ai_providers')->insertGetId(['slug' => 'google', 'name' => 'Google', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        AiModel::query()->updateOrCreate(
            ['slug' => AiFeature::DIAGNOSTICO->defaultModelSlug()],
            ['ai_provider_id' => $providerId, 'model_string' => 'gemini-simulado', 'display_name' => 'Simulado', 'is_active' => true],
        );
        // El proxy llega a resolver el proveedor; sin Vertex para él, AiProviderException (503) antes de cualquier red.
        config(['ai_phi.vertex.enabled' => false]);
    }
}

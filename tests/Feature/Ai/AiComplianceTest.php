<?php

namespace Tests\Feature\Ai;

use App\Ai\Agents\MipPaciente;
use App\Ai\Agents\ResidenteExpediente;
use App\Ai\Privacy\PatientAiGuard;
use App\Ai\Privacy\PatientAiOptOutException;
use App\Ai\Routing\AnthropicDirectBudget;
use App\Ai\Routing\ClinicalModelRouter;
use App\Ai\Tools\PatientContextTool;
use App\Ai\Vertex\VertexGemini;
use App\Domain\Clinical\Services\AiProvenanceRecorder;
use App\Domain\Clinical\Services\VirtualDoctorAiService;
use App\Models\AiModel;
use App\Models\AiProvenance;
use App\Models\AiUsageLog;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Tools\Request as ToolRequest;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Cumplimiento 2026 · Fase 4 — suite determinista de IA (sin red: dobles de
 * laravel/ai y Http::fake; solo datos sintéticos).
 *
 * - Oposición del paciente apaga la IA (Residente, MIP, servicios).
 * - El MIP no revela SOAP y sus instrucciones prohíben diagnosticar.
 * - El Residente respeta borrador → confirmación humana y nunca firma.
 * - Tope de gasto de Anthropic directo → cae a Vertex.
 * - Todo Gemini con PHI sale por Vertex, nunca por la API key directa.
 *
 * Las pruebas vivas contra Vertex están en VertexLiveTest (@group ai-live).
 */
class AiComplianceTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'scout.driver' => 'null',
            'ai_phi.vertex.project' => 'test-project',
            'ai_phi.vertex.enabled' => true,
            'ai_phi.allow_direct_fallback' => false,
            'ai.providers.vertex-anthropic.project' => 'test-project',
            'services.gemini.api_key' => 'fake-direct-key',
        ]);
        Cache::put('residente.vertex_token', 'fake-token', 3600);
        Cache::put('residente.vertex_anthropic_ok', true, 3600);

        $this->org = Organization::create(['name' => 'Org IA', 'slug' => 'org-ia-'.uniqid(), 'status' => 'active']);
    }

    private function doctor(): User
    {
        Role::findOrCreate('Médico', 'web');
        $u = User::factory()->create([
            'is_onboarding_complete' => true,
            'is_active' => true,
            'current_organization_id' => $this->org->id,
        ]);
        $u->assignRole('Médico');

        return $u;
    }

    private function patientOf(User $doctor, array $attrs = []): Patient
    {
        return Patient::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'created_by_user_id' => $doctor->id,
            'first_name' => 'Sintetico',
        ], $attrs));
    }

    private function aiModel(): AiModel
    {
        $providerId = \Illuminate\Support\Facades\DB::table('ai_providers')->insertGetId([
            'slug' => 'anthropic-test-'.uniqid(), 'name' => 'Anthropic', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return AiModel::create([
            'ai_provider_id' => $providerId,
            'slug' => 'claude-test-'.uniqid(),
            'model_string' => 'claude-opus-5-5',
            'display_name' => 'Claude de prueba',
        ]);
    }

    /** Doble de la compuerta: el paciente se opuso al uso de IA. */
    private function patientOptsOut(): void
    {
        $this->app->instance(PatientAiGuard::class, new class extends PatientAiGuard
        {
            public function allows(?Patient $patient): bool
            {
                return $patient === null;
            }
        });
    }

    // ── Oposición del paciente ────────────────────────────────────────────

    public function test_oposicion_apaga_residente_del_expediente_sin_llamar_al_modelo(): void
    {
        ResidenteExpediente::fake(['no debería responder']);
        $this->patientOptsOut();
        $doctor = $this->doctor();
        $patient = $this->patientOf($doctor);

        $this->actingAs($doctor)->postJson(route('v2.residente.chat'), [
            'message' => 'resume el caso', 'scope' => 'expediente', 'patient_id' => $patient->id,
        ])->assertForbidden()
            ->assertJsonPath('ai_opted_out', true)
            ->assertJsonPath('message', PatientAiGuard::MESSAGE);

        ResidenteExpediente::assertNeverPrompted();
    }

    public function test_oposicion_registrada_en_el_portal_apaga_al_residente_de_punta_a_punta(): void
    {
        ResidenteExpediente::fake(['no debería responder']);
        $doctor = $this->doctor();
        $patient = $this->patientOf($doctor);
        \App\Models\PatientConsent::create([
            'organization_id' => $this->org->id, 'patient_id' => $patient->id, 'purpose' => 'ai',
            'status' => \App\Models\PatientConsent::OBJECTED, 'version' => '2026-10-21', 'decided_at' => now(),
        ]);

        $this->actingAs($doctor)->postJson(route('v2.residente.chat'), [
            'message' => 'resume el caso', 'scope' => 'expediente', 'patient_id' => $patient->id,
        ])->assertForbidden()->assertJsonPath('ai_opted_out', true);

        ResidenteExpediente::assertNeverPrompted();
    }

    public function test_oposicion_apaga_el_mip_del_paciente(): void
    {
        MipPaciente::fake(['no debería responder']);
        $this->patientOptsOut();
        Role::findOrCreate('Paciente', 'web');
        $patientUser = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'password_changed_at' => now()]);
        $patientUser->assignRole('Paciente');
        $this->patientOf($this->doctor(), ['user_id' => $patientUser->id]);

        $this->actingAs($patientUser)->postJson(route('v2.residente.chat'), [
            'message' => '¿qué significa mi resultado?', 'scope' => 'mip',
        ])->assertForbidden()->assertJsonPath('ai_opted_out', true);

        MipPaciente::assertNeverPrompted();
    }

    public function test_oposicion_apaga_servicios_clinicos_sin_trafico_de_red(): void
    {
        Http::fake();
        $this->patientOptsOut();
        $patient = $this->patientOf($this->doctor());

        try {
            app(VirtualDoctorAiService::class)->ask('¿diferenciales?', $patient, true);
            $this->fail('Debió rechazar por oposición del paciente.');
        } catch (PatientAiOptOutException $e) {
            $this->assertSame(PatientAiGuard::MESSAGE, $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_stub_del_contrato_permite_por_defecto(): void
    {
        $patient = $this->patientOf($this->doctor());

        $this->assertTrue(app(PatientAiGuard::class)->allows($patient));
    }

    // ── MIP: explicador, no consultor ─────────────────────────────────────

    public function test_mip_no_revela_soap_ni_diagnostica(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patientOf($doctor);
        Consultation::factory()->create([
            'organization_id' => $this->org->id,
            'patient_id' => $patient->id,
            'created_by_user_id' => $doctor->id,
            'reason' => 'Control sintetico',
            'subjective' => 'SOAP-SUBJ-SECRETO',
            'assessment' => 'SOAP-ANALISIS-SECRETO',
            'plan' => 'SOAP-PLAN-SECRETO',
        ]);

        $out = (new PatientContextTool($patient, $doctor, forPatient: true))
            ->handle(new ToolRequest(['section' => 'consultas']));

        foreach (['SOAP-SUBJ-SECRETO', 'SOAP-ANALISIS-SECRETO', 'SOAP-PLAN-SECRETO'] as $secret) {
            $this->assertStringNotContainsString($secret, $out);
        }

        $instructions = (new MipPaciente($doctor, $patient))->instructions();
        $this->assertStringContainsString('NO diagnosticas', $instructions);
        $this->assertStringContainsString('no sustituyo el criterio de tu médico', $instructions);
        $this->assertStringContainsString('Mi privacidad', $instructions);
    }

    // ── Residente: borrador → confirmación humana, nunca firma ────────────

    public function test_residente_no_persiste_nada_desde_el_chat_y_la_confirmacion_nace_sin_firmar_con_procedencia(): void
    {
        config(['services.anthropic.api_key' => null]); // sin llave → Vertex, sin error
        ResidenteExpediente::fake(["Propongo este borrador:\n```consultation-draft\n{\"reason\":\"Control\"}\n```"]);
        $doctor = $this->doctor();
        $patient = $this->patientOf($doctor);

        $chat = $this->actingAs($doctor)->postJson(route('v2.residente.chat'), [
            'message' => 'prepara la consulta', 'scope' => 'expediente', 'patient_id' => $patient->id,
        ]);
        $chat->assertOk();
        $chat->streamedContent();

        $this->assertSame(0, Consultation::withoutGlobalScopes()->where('patient_id', $patient->id)->count());

        $instructions = (new ResidenteExpediente($doctor, $patient))->instructions();
        $this->assertStringContainsString('NUNCA afirmas haber guardado', $instructions);
        $this->assertStringContainsString('TÚ NUNCA FIRMAS', $instructions);
        $this->assertStringContainsString('no emites diagnósticos automáticos', $instructions);

        $confirm = $this->actingAs($doctor)->postJson(route('v2.residente.consultation.confirm'), [
            'patient_id' => $patient->id,
            'reason' => 'Control sintetico',
            'plan' => 'Seguimiento',
        ])->assertOk();

        $cid = $confirm->json('consultation_id');
        $this->assertDatabaseHas('consultations', ['id' => $cid, 'is_approved' => false]);
        $this->assertDatabaseHas('ai_provenance', [
            'subject_type' => (new Consultation)->getMorphClass(),
            'subject_id' => $cid,
            'kind' => 'consultation',
            'confirmed_by_user_id' => $doctor->id,
            'patient_id' => $patient->id,
        ]);

        $consultation = Consultation::withoutGlobalScopes()->find($cid);
        $legend = AiProvenanceRecorder::legendForConsultation($consultation);
        $this->assertSame(AiProvenance::LEGEND, $legend['text']);

        // Leyenda en impresos: aparece con procedencia y no aparece sin ella.
        $this->assertStringContainsString(AiProvenance::LEGEND, view('clinical.pdf.partials.ai-legend', ['consultation' => $consultation])->render());
        $other = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $patient->id, 'created_by_user_id' => $doctor->id]);
        $this->assertStringNotContainsString(AiProvenance::LEGEND, view('clinical.pdf.partials.ai-legend', ['consultation' => $other])->render());
    }

    public function test_antecedente_confirmado_guarda_procedencia(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patientOf($doctor);
        AiProvenanceRecorder::rememberDraftModel($doctor->id, $patient->id, 'claude-opus-5-5', 'vertex-anthropic');

        $this->actingAs($doctor)->postJson(route('v2.residente.antecedent.confirm'), [
            'patient_id' => $patient->id,
            'antecedents' => [['antecedent_type' => 'PATOLOGICO', 'description' => 'Hipertension sintetica']],
        ])->assertOk();

        $this->assertDatabaseHas('ai_provenance', [
            'kind' => 'antecedent',
            'ai_model' => 'claude-opus-5-5',
            'ai_provider' => 'vertex-anthropic',
            'confirmed_by_user_id' => $doctor->id,
        ]);
    }

    // ── Enrutamiento y tope de gasto ──────────────────────────────────────

    public function test_sin_llave_de_anthropic_el_residente_va_por_vertex(): void
    {
        config(['services.anthropic.api_key' => null]);

        $chain = ClinicalModelRouter::residente('claude-opus-5-5');

        $this->assertSame('vertex-anthropic', array_key_first($chain));
        $this->assertArrayNotHasKey('anthropic', $chain);
        $this->assertSame('gemini-3.8-flash', $chain['gemini']);
    }

    public function test_residente_usa_anthropic_directo_bajo_el_tope_y_cae_a_vertex_al_llegar(): void
    {
        config([
            'services.anthropic.api_key' => 'sk-test',
            'ai_phi.anthropic_direct.monthly_cap_usd' => 1.0,
            'ai_phi.anthropic_direct.price_input_per_mtok' => 4.0,
            'ai_phi.anthropic_direct.price_output_per_mtok' => 20.0,
        ]);
        Cache::put('residente.anthropic_ok', true, 3600);

        $chain = ClinicalModelRouter::residente('claude-opus-5-5');
        $this->assertSame('anthropic', array_key_first($chain));
        $this->assertSame('vertex-anthropic', array_keys($chain)[1]);

        // 60k tokens de salida × $20/M = $1.20 > tope de $1.00
        $model = $this->aiModel();
        AiUsageLog::create([
            'user_id' => $this->doctor()->id,
            'ai_model_id' => $model->id,
            'feature' => 'chat_medico',
            'provider_route' => AnthropicDirectBudget::ROUTE,
            'input_tokens' => 0,
            'output_tokens' => 60_000,
        ]);

        $this->assertEqualsWithDelta(1.2, app(AnthropicDirectBudget::class)->spentThisMonthUsd(), 0.0001);
        $chain = ClinicalModelRouter::residente('claude-opus-5-5');
        $this->assertSame('vertex-anthropic', array_key_first($chain));
        $this->assertArrayNotHasKey('anthropic', $chain);
    }

    public function test_gasto_de_meses_anteriores_y_otras_rutas_no_cuentan_para_el_tope(): void
    {
        config(['services.anthropic.api_key' => 'sk-test', 'ai_phi.anthropic_direct.monthly_cap_usd' => 1.0]);
        $model = $this->aiModel();
        $user = $this->doctor();

        $old = AiUsageLog::create(['user_id' => $user->id, 'ai_model_id' => $model->id, 'feature' => 'chat_medico',
            'provider_route' => AnthropicDirectBudget::ROUTE, 'output_tokens' => 500_000]);
        $old->forceFill(['created_at' => now()->subMonthNoOverflow()->startOfMonth()])->save();
        AiUsageLog::create(['user_id' => $user->id, 'ai_model_id' => $model->id, 'feature' => 'chat_medico',
            'provider_route' => 'vertex-anthropic', 'output_tokens' => 500_000]);

        $this->assertSame(0.0, app(AnthropicDirectBudget::class)->spentThisMonthUsd());
        $this->assertTrue(app(AnthropicDirectBudget::class)->allows());
    }

    public function test_la_cadena_con_phi_no_usa_anthropic_directo_sin_permiso_explicito(): void
    {
        config(['services.anthropic.api_key' => 'sk-test']);
        Cache::put('residente.anthropic_ok', true, 3600);

        $this->assertArrayNotHasKey('anthropic', ClinicalModelRouter::claude('claude-opus-5-5'));

        config(['ai_phi.allow_direct_fallback' => true]);
        $this->assertArrayHasKey('anthropic', ClinicalModelRouter::claude('claude-opus-5-5'));
    }

    // ── Gemini con PHI siempre por Vertex ─────────────────────────────────

    public function test_gemini_de_laravel_ai_sale_por_vertex_con_bearer_y_nunca_por_la_api_key(): void
    {
        Http::fake([
            '*aiplatform.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Azul']]], 'finishReason' => 'STOP']],
                'usageMetadata' => ['promptTokenCount' => 3, 'candidatesTokenCount' => 1],
            ]),
            '*' => Http::response('no', 500),
        ]);

        $r = (new AnonymousAgent('Responde en una palabra.', [], []))
            ->prompt('¿Color del cielo? (sintético)', provider: 'gemini', model: 'gemini-3.1-pro');

        $this->assertSame('Azul', trim($r->text));
        Http::assertSent(fn (HttpRequest $req) => str_contains($req->url(), 'aiplatform.googleapis.com/v1/projects/test-project/locations/global/publishers/google/models/gemini-3.1-pro-preview:generateContent')
            && $req->hasHeader('Authorization', 'Bearer fake-token')
            && ! $req->hasHeader('x-goog-api-key'));
        Http::assertNotSent(fn (HttpRequest $req) => str_contains($req->url(), 'generativelanguage.googleapis.com'));
    }

    public function test_sin_vertex_y_sin_respaldo_explicito_la_ia_clinica_falla_con_mensaje_claro(): void
    {
        config(['ai_phi.vertex.enabled' => false]);

        $this->expectExceptionMessage('Vertex AI no está configurado');
        VertexGemini::request('gemini-3.8-flash');
    }

    public function test_respaldo_directo_solo_si_se_enciende_explicitamente(): void
    {
        config(['ai_phi.vertex.enabled' => false, 'ai_phi.allow_direct_fallback' => true]);

        [$url] = VertexGemini::request('gemini-3.8-flash');

        $this->assertStringStartsWith('https://generativelanguage.googleapis.com/', $url);
    }
}

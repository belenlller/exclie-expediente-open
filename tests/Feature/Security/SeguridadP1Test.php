<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientRecordView;
use App\Models\PatientShare;
use App\Models\PatientSummaryLink;
use App\Models\RadiologyUpload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Seguridad 2026-11-02 (investigación de interoperabilidad §6): P1-1 accesos compartidos, P1-2 resumen de 24 h,
 * P1-4 tokens de la app y MCP de analítica, P0-4 enlaces de PACS con credenciales.
 */
class SeguridadP1Test extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private User $patientUser;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        foreach (['Super Admin', 'Administrador', 'Médico', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->doctor = $this->user('Médico', 'titular@example.test');
        $this->patientUser = $this->user('Paciente', 'paciente@example.test');
        $this->patient = Patient::factory()->create([
            'organization_id' => $this->org->id,
            'created_by_user_id' => $this->doctor->id,
            'user_id' => $this->patientUser->id,
        ]);
        $this->patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    private function user(string $role, string $email): User
    {
        $u = User::factory()->create(['email' => $email, 'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $this->org->id, 'password' => Hash::make('secreto-de-prueba')]);
        $u->assignRole($role);
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    private function pendingShare(?string $email): PatientShare
    {
        return PatientShare::create([
            'patient_id' => $this->patient->id,
            'patient_user_id' => $this->patientUser->id,
            'doctor_email' => $email,
            'shared_categories' => [PatientShare::CATEGORY_DIAGNOSES],
            'status' => 'pending',
            'expires_at' => now()->addDays(10),
        ]);
    }

    // ---------- P1-1 ----------

    public function test_otro_medico_no_puede_tomar_una_invitacion_dirigida_a_otro_correo(): void
    {
        $share = $this->pendingShare('invitado@example.test');
        $intruso = $this->user('Médico', 'intruso@example.test');

        $this->actingAs($intruso)->get('/patient-share/'.$share->share_token)->assertOk();

        $share->refresh();
        $this->assertSame('pending', $share->status);
        $this->assertNull($share->doctor_id);
    }

    public function test_el_medico_invitado_acepta_aunque_cambien_mayusculas_y_queda_en_bitacora(): void
    {
        $share = $this->pendingShare('Invitado@Example.test');
        $invitado = $this->user('Médico', 'invitado@example.test');

        $this->actingAs($invitado)->get('/patient-share/'.$share->share_token)->assertOk();

        $share->refresh();
        $this->assertSame('active', $share->status);
        $this->assertSame($invitado->id, $share->doctor_id);
        $this->assertTrue(PatientRecordView::where('patient_id', $this->patient->id)->where('user_id', $invitado->id)
            ->whereIn('action', ['share_accepted', 'view_shared_info'])->exists());
    }

    public function test_registro_desde_invitacion_exige_el_correo_invitado(): void
    {
        $share = $this->pendingShare('invitado@example.test');

        $this->post('/patient-share/'.$share->share_token.'/register', [
            'name' => 'Dr. Prueba', 'email' => 'otro@example.test', 'password' => 'Secreto123!', 'password_confirmation' => 'Secreto123!',
            'professional_license' => '1234567',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'otro@example.test']);
        $this->assertSame('pending', $share->fresh()->status);
    }

    public function test_compartir_sin_vigencia_vence_en_30_dias(): void
    {
        $r = $this->actingAs($this->patientUser)->post("/portal/patient/{$this->patient->id}/shares", [
            'doctor_email' => 'nuevo@example.test',
            'shared_categories' => [PatientShare::CATEGORY_DIAGNOSES],
        ]);
        $r->assertRedirect()->assertSessionHasNoErrors();

        $share = PatientShare::where('doctor_email', 'nuevo@example.test')->firstOrFail();
        $this->assertNotNull($share->expires_at);
        $this->assertEqualsWithDelta(now()->addDays(PatientShare::DEFAULT_EXPIRES_DAYS)->timestamp, $share->expires_at->timestamp, 120);
    }

    // ---------- P1-2 ----------

    public function test_resumen_de_24_h_se_cuenta_y_se_puede_revocar(): void
    {
        $res = $this->actingAs($this->patientUser)->postJson('/portal/share')->assertOk();
        $url = $res->json('url');
        $this->assertStringContainsString('k=', $url);

        auth()->guard('web')->logout();
        $this->get($url)->assertOk();
        $link = PatientSummaryLink::firstOrFail();
        $this->assertSame(1, $link->fresh()->view_count);
        $this->assertNotSame(1, preg_match('/'.preg_quote(substr(parse_url($url, PHP_URL_QUERY), 0, 10), '/').'/', $link->token_hash));

        $this->actingAs($this->patientUser)->postJson('/portal/share/revoke', ['link_id' => $link->id])->assertOk()->assertJson(['revoked' => 1]);
        auth()->guard('web')->logout();
        $this->get($url)->assertStatus(410);
    }

    public function test_resumen_sin_token_propio_ya_no_abre(): void
    {
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('portal.shared.summary', now()->addHours(24), ['patient' => $this->patient->public_id]);

        $this->get($url)->assertStatus(410);
    }

    // ---------- P0-4: enlaces PACS ----------

    public function test_enlace_pacs_se_guarda_cifrado_y_nunca_sale_al_navegador(): void
    {
        $secretUrl = 'https://pacs.example.test/viewer?ac='.base64_encode('usuario:clave-super-secreta').'&study=1.2.3';

        $this->actingAs($this->doctor)->post("/clinical/patients/{$this->patient->id}/pacs/import", ['pacs_url' => $secretUrl])
            ->assertSessionHasNoErrors();

        $row = RadiologyUpload::where('patient_id', $this->patient->id)->firstOrFail();
        $raw = (string) \Illuminate\Support\Facades\DB::table('radiology_uploads')->where('id', $row->id)->value('studies_json');
        $this->assertStringNotContainsString('ac=', $raw);
        $this->assertStringNotContainsString(base64_encode('usuario:clave-super-secreta'), $raw);

        $list = $this->actingAs($this->doctor)->getJson("/clinical/patients/{$this->patient->id}/pacs/studies")->assertOk();
        $this->assertStringNotContainsString('ac=', $list->getContent());
        $this->assertStringContainsString('pacs.example.test', $list->getContent());

        $this->actingAs($this->doctor)->get("/clinical/patients/{$this->patient->id}/pacs/links/{$row->id}")
            ->assertRedirect($secretUrl);
        $this->assertTrue(PatientRecordView::where('action', 'open_pacs_link')->where('user_id', $this->doctor->id)->exists());
    }

    public function test_comando_cifra_enlaces_viejos_en_claro(): void
    {
        $row = RadiologyUpload::create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'uploaded_by_user_id' => $this->doctor->id,
            'upload_uuid' => (string) \Illuminate\Support\Str::uuid(), 'status' => 'completed', 'original_name' => 'Enlace PACS',
            'mime_type' => 'text/uri-list', 'size_bytes' => 0, 'total_chunks' => 0, 'uploaded_chunks' => 0,
            'studies_json' => [['pacs_url' => 'https://pacs.example.test/v?ac=QUJD', 'description' => 'Enlace PACS externo']],
        ]);

        $this->artisan('exclie:pacs:cifrar-enlaces')->assertSuccessful();
        $this->artisan('exclie:pacs:cifrar-enlaces')->expectsOutputToContain('Enlaces en claro: 0')->assertSuccessful();

        $study = $row->fresh()->studies_json[0];
        $this->assertArrayNotHasKey('pacs_url', $study);
        $this->assertSame('https://pacs.example.test/v?ac=QUJD', RadiologyUpload::pacsLinkFrom($study));
        $this->assertSame('pacs.example.test', $study['pacs_host']);
    }

    // ---------- P1-4 ----------

    public function test_token_de_la_app_del_paciente_tiene_caducidad(): void
    {
        $this->postJson('/api/patient/login', ['email' => 'paciente@example.test', 'password' => 'secreto-de-prueba', 'device_name' => 'iPhone'])
            ->assertOk();

        $token = $this->patientUser->tokens()->firstOrFail();
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->isFuture());
        $this->assertTrue($token->expires_at->lte(now()->addDays(61)));
    }

    public function test_mcp_de_analitica_solo_para_administradores(): void
    {
        $payload = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];

        $this->actingAs($this->doctor, 'sanctum')->postJson('/mcp/analytics', $payload)->assertForbidden();

        $admin = $this->user('Administrador', 'admin@example.test');
        $this->assertNotSame(403, $this->actingAs($admin, 'sanctum')->postJson('/mcp/analytics', $payload)->getStatusCode());
    }
}

<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\RadiologyAiReport;
use App\Models\RadiologyUpload;
use App\Models\User;
use App\Models\VoiceDictationSession;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Revisión de seguridad 2026-11-23: la API interna de voz (/api/internal/voice/*) atiende al microservicio en nombre del
 * médico del JWT (sub). Antes no revisaba a ese usuario: con un token de voz (que cualquier usuario con sesión podía
 * pedir) se obtenía el contexto clínico de cualquier paciente por id y se escribía un dictado en cualquier consulta o
 * un informe de IA en cualquier estudio. Datos ficticios.
 */
class VozInternaPorUsuarioTest extends TestCase
{
    use RefreshDatabase;

    private const SECRETO = 'secreto-solo-de-prueba-para-jwt-de-voz-0123456789';

    private User $medicoA;

    private Patient $pacienteA;

    private Consultation $consultaA;

    private Patient $pacienteB;

    private Consultation $consultaB;

    private RadiologyUpload $estudioB;

    private Organization $orgA;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null', 'services.exclie_voice.jwt_secret' => self::SECRETO]);
        foreach (['Médico', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        // Escribir el dictado pide `update` de la consulta (seguimiento 2, 2026-11-25): el Médico lleva sus permisos de
        // consulta, como en RolesAndPermissionsSeeder.
        foreach (['ver consultas', 'editar consulta'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        Role::findByName('Médico', 'web')->givePermissionTo(['ver consultas', 'editar consulta']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        [$this->orgA, $this->medicoA, $this->pacienteA, $this->consultaA] = $this->escenario('a');
        [, $medicoB, $this->pacienteB, $this->consultaB] = $this->escenario('b');
        $this->estudioB = $this->estudio($this->pacienteB, $medicoB);
    }

    /** @return array{0: Organization, 1: User, 2: Patient, 3: Consultation} */
    private function escenario(string $sufijo): array
    {
        $org = Organization::create(['name' => 'Org '.$sufijo, 'slug' => 'org-'.$sufijo.'-'.uniqid(), 'status' => 'active']);
        $medico = User::factory()->create(['email' => "voz-{$sufijo}@example.test", 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $org->id]);
        $medico->assignRole('Médico');
        $medico->organizations()->attach($org->id);

        $paciente = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $medico->id]);
        $paciente->doctors()->attach($medico->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $consulta = Consultation::withoutGlobalScopes()->create(Consultation::factory()->raw([
            'organization_id' => $org->id, 'patient_id' => $paciente->id, 'created_by_user_id' => $medico->id,
        ]));

        return [$org, $medico, $paciente, $consulta];
    }

    private function estudio(Patient $paciente, User $medico): RadiologyUpload
    {
        return RadiologyUpload::create([
            'organization_id' => $paciente->organization_id, 'patient_id' => $paciente->id, 'uploaded_by_user_id' => $medico->id,
            'upload_uuid' => (string) Str::uuid(), 'status' => 'completed', 'original_name' => 'estudio.dcm',
            'mime_type' => 'application/dicom', 'size_bytes' => 10, 'total_chunks' => 1, 'uploaded_chunks' => 1,
        ]);
    }

    private function token(int $sub, string $iss = 'exclie-voice-microservice'): array
    {
        $jwt = JWT::encode(['iss' => $iss, 'sub' => (string) $sub, 'iat' => time(), 'exp' => time() + 600], self::SECRETO, 'HS256');

        return ['Authorization' => 'Bearer '.$jwt, 'Accept' => 'application/json'];
    }

    private function dictado(): array
    {
        return [
            'session_id' => (string) Str::uuid(),
            'audio_gcs_uri' => 'gs://bucket-de-prueba/audio.webm',
            'transcription' => 'Texto ficticio de dictado.',
            'structured_documents' => ['alerts' => []],
            'ai_metadata' => ['provider' => 'prueba', 'model' => 'prueba', 'tokens_used' => 1, 'latency_ms' => 1],
        ];
    }

    private function informe(): array
    {
        return [
            'requested_by_user_id' => $this->medicoA->id, 'requested_by_specialty' => 'radiologia', 'modality' => 'CR',
            'body_part' => 'torax', 'report' => ['hallazgos' => 'Texto ficticio'], 'ai_provider' => 'prueba',
            'ai_model' => 'prueba', 'ai_tokens_used' => 1, 'ai_latency_ms' => 1,
        ];
    }

    public function test_el_contexto_clinico_solo_sale_de_pacientes_que_el_medico_ve(): void
    {
        $this->getJson("/api/internal/voice/patients/{$this->pacienteA->id}/context", $this->token($this->medicoA->id))
            ->assertOk()->assertJsonStructure(['demographics', 'allergies', 'previous_consultations']);

        $this->getJson("/api/internal/voice/patients/{$this->pacienteB->id}/context", $this->token($this->medicoA->id))
            ->assertNotFound();
    }

    public function test_el_dictado_no_se_escribe_en_la_consulta_de_otro_paciente(): void
    {
        $this->postJson("/api/internal/voice/consultations/{$this->consultaB->id}/voice-dictation", $this->dictado(), $this->token($this->medicoA->id))
            ->assertNotFound();
        $this->assertSame(0, VoiceDictationSession::query()->where('consultation_id', $this->consultaB->id)->count());

        $this->postJson("/api/internal/voice/consultations/{$this->consultaA->id}/voice-dictation", $this->dictado(), $this->token($this->medicoA->id))
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame(1, VoiceDictationSession::query()->where('consultation_id', $this->consultaA->id)->count());
    }

    public function test_el_informe_de_ia_no_se_guarda_en_el_estudio_de_otro_paciente(): void
    {
        $this->postJson("/api/internal/voice/radiology-uploads/{$this->estudioB->id}/ai-report", $this->informe(), $this->token($this->medicoA->id))
            ->assertNotFound();
        $this->assertSame(0, RadiologyAiReport::query()->where('radiology_upload_id', $this->estudioB->id)->count());

        $estudioA = $this->estudio($this->pacienteA, $this->medicoA);
        $this->postJson("/api/internal/voice/radiology-uploads/{$estudioA->id}/ai-report", $this->informe(), $this->token($this->medicoA->id))
            ->assertOk();
    }

    public function test_un_paciente_no_obtiene_contexto_ni_siquiera_el_suyo(): void
    {
        $pacienteUser = User::factory()->create(['email' => 'paciente-voz@example.test', 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $this->orgA->id]);
        $pacienteUser->assignRole('Paciente');
        $pacienteUser->organizations()->attach($this->orgA->id);
        Patient::withoutGlobalScopes()->whereKey($this->pacienteA->id)->update(['user_id' => $pacienteUser->id]);

        $this->getJson("/api/internal/voice/patients/{$this->pacienteA->id}/context", $this->token($pacienteUser->id))
            ->assertNotFound();
    }

    public function test_tokens_ajenos_o_de_usuarios_inexistentes_no_pasan(): void
    {
        // El token que se entrega al navegador (iss exclie-laravel) no sirve contra la API interna.
        $this->getJson("/api/internal/voice/patients/{$this->pacienteA->id}/context", $this->token($this->medicoA->id, 'exclie-laravel'))
            ->assertUnauthorized();
        $this->getJson("/api/internal/voice/patients/{$this->pacienteA->id}/context", $this->token(999999))
            ->assertUnauthorized();
    }

    /**
     * Seguimiento 2 (2026-11-25): el JWT de voz vive hasta 15 min. Si en ese lapso desactivan al usuario, el token ya
     * no sirve, igual que su sesión web (EnsureUserIsActive).
     */
    public function test_un_usuario_desactivado_con_token_vigente_no_pasa(): void
    {
        $token = $this->token($this->medicoA->id);
        $this->getJson("/api/internal/voice/patients/{$this->pacienteA->id}/context", $token)->assertOk();

        $this->medicoA->forceFill(['is_active' => false])->save();

        $this->getJson("/api/internal/voice/patients/{$this->pacienteA->id}/context", $token)->assertUnauthorized();
        $this->postJson("/api/internal/voice/consultations/{$this->consultaA->id}/voice-dictation", $this->dictado(), $token)
            ->assertUnauthorized();
        $this->assertSame(0, VoiceDictationSession::query()->where('consultation_id', $this->consultaA->id)->count());
    }
}

<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\DoctorTeamMember;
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
 * Seguimiento 2 de la revisión de seguridad (2026-11-25): escribir el dictado de voz es editar la consulta. La API
 * interna solo pedía que el usuario del JWT viera la consulta (scope del paciente), así que un médico con el paciente
 * compartido, o la asistente o la enfermera del equipo, escribían en la consulta del titular y la sesión quedaba a
 * nombre del creador. Ahora pide lo mismo que la pantalla de dictado (`update` de ConsultationPolicy: creador o médico
 * titular), la sesión queda a nombre de quien dictó y el paciente del cuerpo, si viene, debe ser el de la consulta.
 * El informe de radiología de IA sigue la regla de su pantalla (ensure.patient.access) y queda a nombre de quien lo
 * pide. Datos ficticios.
 */
class DictadoDeVozSoloQuienEditaTest extends TestCase
{
    use RefreshDatabase;

    private const SECRETO = 'secreto-solo-de-prueba-para-jwt-de-voz-0123456789';

    private Organization $org;

    private User $medicoA;

    private Patient $pacienteA;

    private Consultation $consultaA;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null', 'services.exclie_voice.jwt_secret' => self::SECRETO]);

        // Los permisos de consulta de cada rol, como en RolesAndPermissionsSeeder.
        foreach (['ver consultas', 'crear consulta', 'editar consulta'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        Role::findOrCreate('Médico', 'web')->givePermissionTo(['ver consultas', 'crear consulta', 'editar consulta']);
        Role::findOrCreate('Enfermería', 'web')->givePermissionTo(['ver consultas', 'crear consulta', 'editar consulta']);
        Role::findOrCreate('Asistente', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Clínica', 'slug' => 'clinica-'.uniqid(), 'status' => 'active']);
        $this->medicoA = $this->usuario('Médico', 'titular');
        $this->pacienteA = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->medicoA->id]);
        $this->pacienteA->doctors()->attach($this->medicoA->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $this->consultaA = $this->consulta($this->medicoA);
    }

    private function usuario(string $rol, string $sufijo): User
    {
        $u = User::factory()->create(['email' => "dictado-{$sufijo}-".uniqid().'@example.test', 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $this->org->id]);
        $u->assignRole($rol);
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    private function consulta(User $creador, ?Doctor $titular = null): Consultation
    {
        return Consultation::withoutGlobalScopes()->create(Consultation::factory()->raw([
            'organization_id' => $this->org->id, 'patient_id' => $this->pacienteA->id,
            'created_by_user_id' => $creador->id, 'doctor_id' => $titular?->id, 'extra_notes' => null,
        ]));
    }

    private function delEquipoDe(User $principal, string $rol): User
    {
        $miembro = $this->usuario($rol, 'equipo');
        DoctorTeamMember::create([
            'organization_id' => $this->org->id, 'principal_user_id' => $principal->id, 'member_user_id' => $miembro->id,
            'status' => 'active', 'created_by_user_id' => $principal->id,
        ]);

        return $miembro;
    }

    private function token(User $u): array
    {
        $jwt = JWT::encode(['iss' => 'exclie-voice-microservice', 'sub' => (string) $u->id, 'iat' => time(), 'exp' => time() + 600],
            self::SECRETO, 'HS256');

        return ['Authorization' => 'Bearer '.$jwt, 'Accept' => 'application/json'];
    }

    private function dictado(array $extra = []): array
    {
        return $extra + [
            'session_id' => (string) Str::uuid(),
            'audio_gcs_uri' => 'gs://bucket-de-prueba/audio.webm',
            'transcription' => 'Texto ficticio de dictado.',
            'structured_documents' => ['patient_indications' => 'Indicaciones ficticias de prueba.', 'alerts' => []],
            'ai_metadata' => ['provider' => 'prueba', 'model' => 'prueba', 'tokens_used' => 1, 'latency_ms' => 1],
        ];
    }

    private function dictar(User $u, Consultation $c, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson("/api/internal/voice/consultations/{$c->id}/voice-dictation", $this->dictado($extra), $this->token($u));
    }

    private function assertConsultaSinDictado(Consultation $c): void
    {
        $this->assertSame(0, VoiceDictationSession::query()->where('consultation_id', $c->id)->count());
        $this->assertNull(Consultation::withoutGlobalScopes()->find($c->id)->extra_notes);
    }

    public function test_un_medico_con_el_paciente_compartido_no_dicta_en_la_consulta_del_titular(): void
    {
        $medicoB = $this->usuario('Médico', 'compartido');
        $this->pacienteA->doctors()->attach($medicoB->id, ['role' => 'guest', 'access_granted_at' => now(),
            'permissions' => json_encode(['view_all_consultations' => true])]);

        $this->dictar($medicoB, $this->consultaA)->assertForbidden();

        $this->assertConsultaSinDictado($this->consultaA);
    }

    public function test_la_asistente_y_la_enfermera_del_equipo_no_dictan_en_la_consulta_del_medico(): void
    {
        // Desde la revisión de acceso a la IA (A1, 2026-11-29) la asistente ni siquiera es personal clínico para el
        // servicio de voz: 404, como cualquier usuario no clínico. La enfermera sí lo es, pero no edita esa consulta: 403.
        foreach (['Asistente' => 404, 'Enfermería' => 403] as $rol => $codigo) {
            $miembro = $this->delEquipoDe($this->medicoA, $rol);

            $this->dictar($miembro, $this->consultaA)->assertStatus($codigo);
        }

        $this->assertConsultaSinDictado($this->consultaA);
    }

    public function test_el_creador_dicta_y_la_sesion_queda_a_su_nombre(): void
    {
        $this->dictar($this->medicoA, $this->consultaA)->assertOk()->assertJson(['success' => true]);

        $sesion = VoiceDictationSession::query()->where('consultation_id', $this->consultaA->id)->sole();
        $this->assertSame($this->medicoA->id, (int) $sesion->doctor_user_id);
        $this->assertSame($this->pacienteA->id, (int) $sesion->patient_id);
        $this->assertStringContainsString('Indicaciones ficticias de prueba.', (string) $this->consultaA->fresh()->extra_notes);
    }

    public function test_el_titular_dicta_en_la_consulta_que_abrio_la_enfermera_y_la_sesion_queda_a_nombre_del_titular(): void
    {
        $enfermera = $this->delEquipoDe($this->medicoA, 'Enfermería');
        $titular = Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->medicoA->id]);
        $consulta = $this->consulta($enfermera, $titular);

        $this->dictar($this->medicoA, $consulta)->assertOk();

        $sesion = VoiceDictationSession::query()->where('consultation_id', $consulta->id)->sole();
        $this->assertSame($this->medicoA->id, (int) $sesion->doctor_user_id, 'la sesión es de quien dictó, no de quien creó la consulta');
    }

    public function test_el_paciente_del_cuerpo_debe_ser_el_de_la_consulta(): void
    {
        $otro = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->medicoA->id]);
        $otro->doctors()->attach($this->medicoA->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $this->dictar($this->medicoA, $this->consultaA, ['patient_id' => $otro->id])
            ->assertUnprocessable()->assertJsonValidationErrors('patient_id');
        $this->assertConsultaSinDictado($this->consultaA);

        $this->dictar($this->medicoA, $this->consultaA, ['patient_id' => $this->pacienteA->id])->assertOk();
    }

    // Informe de radiología de IA: la pantalla (RadiologyReportController::generate) va detrás de ensure.patient.access
    // y el informe queda a nombre de quien lo pide.

    private function estudio(): RadiologyUpload
    {
        return RadiologyUpload::create([
            'organization_id' => $this->org->id, 'patient_id' => $this->pacienteA->id, 'uploaded_by_user_id' => $this->medicoA->id,
            'upload_uuid' => (string) Str::uuid(), 'status' => 'completed', 'original_name' => 'estudio.dcm',
            'mime_type' => 'application/dicom', 'size_bytes' => 10, 'total_chunks' => 1, 'uploaded_chunks' => 1,
        ]);
    }

    private function informe(User $pide): array
    {
        return [
            'requested_by_user_id' => $pide->id, 'requested_by_specialty' => 'radiologia', 'modality' => 'CR',
            'body_part' => 'torax', 'report' => ['hallazgos' => 'Texto ficticio'], 'ai_provider' => 'prueba',
            'ai_model' => 'prueba', 'ai_tokens_used' => 1, 'ai_latency_ms' => 1,
        ];
    }

    public function test_el_informe_de_radiologia_pide_el_acceso_de_su_pantalla_y_queda_a_nombre_de_quien_lo_pide(): void
    {
        $estudio = $this->estudio();
        $url = "/api/internal/voice/radiology-uploads/{$estudio->id}/ai-report";

        // La asistente del equipo ve al paciente por el scope, pero no es personal clínico para el servicio de voz
        // (A1, 2026-11-29): 404, sin delatar el estudio. Antes la frenaba ensure.patient.access con 403.
        $asistente = $this->delEquipoDe($this->medicoA, 'Asistente');
        $this->postJson($url, $this->informe($asistente), $this->token($asistente))->assertNotFound();

        // El médico no firma a nombre de otro.
        $this->postJson($url, $this->informe($asistente), $this->token($this->medicoA))
            ->assertUnprocessable()->assertJsonValidationErrors('requested_by_user_id');
        $this->assertSame(0, RadiologyAiReport::query()->where('radiology_upload_id', $estudio->id)->count());

        $this->postJson($url, $this->informe($this->medicoA), $this->token($this->medicoA))->assertOk();
        $this->assertSame([$this->medicoA->id], RadiologyAiReport::query()->where('radiology_upload_id', $estudio->id)
            ->pluck('requested_by_user_id')->map(fn ($v) => (int) $v)->all());
    }
}

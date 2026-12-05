<?php

namespace Tests\Feature\Security;

use App\Ai\Agents\AcompanantePsicologico;
use App\Ai\Agents\ClasificadorRiesgo;
use App\Ai\Agents\MipPaciente;
use App\Ai\Agents\ResidenteConsultorio;
use App\Models\AiWalletTransaction;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PsychCrisisFlag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\ConversationStore;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Pláticas con los asistentes IA: solo su dueño las continúa.
 *
 * Un conversation_id ajeno (o inexistente) en el chat responde 404 antes de
 * leer o escribir mensajes de esa plática y antes de llamar a cualquier
 * modelo. Sin esto, el agente cargaba el historial ajeno como memoria y
 * agregaba los mensajes del intruso a la plática de otra persona.
 *
 * Sin red: agentes con fake de laravel/ai y Http::preventStrayRequests().
 * Solo datos ficticios.
 */
class ConversacionAjenaTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    /** @var list<int> */
    private array $piloto = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'scout.driver' => 'null',
            'ai.providers.vertex-anthropic.project' => null,
            'services.anthropic.api_key' => null,
        ]);
        AcompanantePsicologico::fake(['respuesta ficticia del acompañante']);
        ClasificadorRiesgo::fake(['none']);
        MipPaciente::fake(['respuesta ficticia del MIP']);
        ResidenteConsultorio::fake(['respuesta ficticia del Residente']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }

        $this->org = Organization::create(['name' => 'Org Ficticia', 'slug' => 'org-ficticia-'.uniqid(), 'status' => 'active']);
    }

    /** Paciente del piloto del Acompañante, con consentimiento vigente. */
    private function pacientePiloto(): User
    {
        $user = User::factory()->create([
            'current_organization_id' => $this->org->id,
            'password_changed_at' => now(),
            'is_active' => true,
        ]);
        $user->assignRole('Paciente');
        $patient = Patient::factory()->create(['organization_id' => $this->org->id, 'user_id' => $user->id]);

        $this->piloto[] = $patient->id;
        config(['psych_support.pilot_patient_ids' => $this->piloto]);

        $this->actingAs($user, 'sanctum')->postJson('/api/patient/acompanante/consent')->assertOk();

        return $user;
    }

    /** Plática existente de $dueno con un mensaje ficticio. */
    private function platicaDe(User $dueno, string $titulo = 'Acompañante'): string
    {
        $cid = resolve(ConversationStore::class)->storeConversation($dueno->id, $titulo);

        DB::table('agent_conversation_messages')->insert([
            'id' => (string) Str::uuid7(),
            'conversation_id' => $cid,
            'user_id' => $dueno->id,
            'agent' => AcompanantePsicologico::class,
            'role' => 'user',
            'content' => 'texto ficticio de la dueña',
            'attachments' => '[]',
            'tool_calls' => '[]',
            'tool_results' => '[]',
            'usage' => '[]',
            'meta' => '[]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $cid;
    }

    /** Cuántas consultas SQL tocan la tabla de mensajes mientras corre $fn. */
    private function consultasAMensajes(callable $fn): int
    {
        $n = 0;
        DB::listen(function ($q) use (&$n) {
            if (str_contains($q->sql, 'agent_conversation_messages')) {
                $n++;
            }
        });
        $fn();

        return $n;
    }

    // ── App móvil: /api/patient/acompanante/chat ─────────────────────────

    public function test_api_platica_ajena_da_404_sin_leerla_ni_escribirla_ni_llamar_al_modelo(): void
    {
        $duena = $this->pacientePiloto();
        $intruso = $this->pacientePiloto();
        $cid = $this->platicaDe($duena);

        $tocadas = $this->consultasAMensajes(function () use ($intruso, $cid) {
            $this->actingAs($intruso, 'sanctum')
                ->postJson('/api/patient/acompanante/chat', ['message' => 'hola, ¿cómo vas?', 'conversation_id' => $cid])
                ->assertNotFound();
        });

        $this->assertSame(0, $tocadas, 'No debe leer ni escribir mensajes de una plática ajena.');
        $this->assertSame(1, DB::table('agent_conversation_messages')->where('conversation_id', $cid)->count());
        $this->assertSame(0, DB::table('agent_conversation_messages')->where('user_id', $intruso->id)->count());
        $this->assertSame(0, AiWalletTransaction::query()->where('reference_type', 'acompanante')->count());
        AcompanantePsicologico::assertNeverPrompted();
        ClasificadorRiesgo::assertNeverPrompted();
    }

    public function test_api_platica_inexistente_da_404_sin_mensajes_huerfanos(): void
    {
        $paciente = $this->pacientePiloto();
        $inventada = (string) Str::uuid7();

        $this->actingAs($paciente, 'sanctum')
            ->postJson('/api/patient/acompanante/chat', ['message' => 'hola', 'conversation_id' => $inventada])
            ->assertNotFound();

        $this->assertSame(0, DB::table('agent_conversation_messages')->count());
        AcompanantePsicologico::assertNeverPrompted();
    }

    public function test_api_la_duena_sigue_su_propia_platica(): void
    {
        $duena = $this->pacientePiloto();
        $cid = $this->platicaDe($duena);

        $this->actingAs($duena, 'sanctum')
            ->postJson('/api/patient/acompanante/chat', ['message' => 'hola otra vez', 'conversation_id' => $cid])
            ->assertOk()
            ->assertJsonPath('conversation_id', $cid)
            ->assertJsonPath('crisis', false);

        AcompanantePsicologico::assertPrompted('hola otra vez');
        $this->assertSame(3, DB::table('agent_conversation_messages')->where('conversation_id', $cid)->count());
        $this->assertSame(0, DB::table('agent_conversation_messages')->where('conversation_id', $cid)
            ->where('user_id', '!=', $duena->id)->count());
    }

    public function test_api_sin_conversation_id_abre_platica_nueva_del_usuario(): void
    {
        $paciente = $this->pacientePiloto();

        $cid = $this->actingAs($paciente, 'sanctum')
            ->postJson('/api/patient/acompanante/chat', ['message' => 'hola'])
            ->assertOk()
            ->json('conversation_id');

        $this->assertDatabaseHas('agent_conversations', ['id' => $cid, 'user_id' => $paciente->id, 'title' => 'Acompañante']);
    }

    // ── Web: Acompañante en /v2/residente/chat (scope psicologico) ─────────

    public function test_web_acompanante_platica_ajena_da_404_sin_leerla_ni_escribirla(): void
    {
        $duena = $this->pacientePiloto();
        $intruso = $this->pacientePiloto();
        $cid = $this->platicaDe($duena);

        $tocadas = $this->consultasAMensajes(function () use ($intruso, $cid) {
            $this->actingAs($intruso)
                ->postJson('/v2/residente/chat', ['message' => 'hola, ¿cómo vas?', 'scope' => 'psicologico', 'conversation_id' => $cid])
                ->assertNotFound();
        });

        $this->assertSame(0, $tocadas, 'No debe leer ni escribir mensajes de una plática ajena.');
        $this->assertSame(1, DB::table('agent_conversation_messages')->where('conversation_id', $cid)->count());
        $this->assertSame(0, AiWalletTransaction::query()->where('reference_type', 'acompanante')->count());
        AcompanantePsicologico::assertNeverPrompted();
        ClasificadorRiesgo::assertNeverPrompted();
    }

    public function test_web_acompanante_crisis_en_platica_ajena_tambien_da_404(): void
    {
        // La ruta de crisis es síncrona y escribe bandera: tampoco se salta al dueño.
        $duena = $this->pacientePiloto();
        $intruso = $this->pacientePiloto();
        $cid = $this->platicaDe($duena);

        $this->actingAs($intruso)
            ->postJson('/v2/residente/chat', ['message' => 'quiero quitarme la vida', 'scope' => 'psicologico', 'conversation_id' => $cid])
            ->assertNotFound();

        $this->assertSame(1, DB::table('agent_conversation_messages')->where('conversation_id', $cid)->count());
        $this->assertSame(0, PsychCrisisFlag::query()->count());
        AcompanantePsicologico::assertNeverPrompted();
    }

    public function test_web_acompanante_la_duena_sigue_su_propia_platica(): void
    {
        $duena = $this->pacientePiloto();
        $cid = $this->platicaDe($duena);

        $resp = $this->actingAs($duena)
            ->postJson('/v2/residente/chat', ['message' => 'hola otra vez', 'scope' => 'psicologico', 'conversation_id' => $cid])
            ->assertOk()
            ->assertHeader('X-Conversation-Id', $cid);
        $resp->streamedContent();

        AcompanantePsicologico::assertPrompted('hola otra vez');
        $this->assertSame(3, DB::table('agent_conversation_messages')->where('conversation_id', $cid)->count());
    }

    // ── Web: Residente y MIP en /v2/residente/chat ─────────────────────────

    private function medico(): User
    {
        $user = User::factory()->create([
            'is_onboarding_complete' => true,
            'is_active' => true,
            'current_organization_id' => $this->org->id,
        ]);
        $user->assignRole('Médico');

        return $user;
    }

    public function test_mip_platica_ajena_da_404_sin_leerla_ni_escribirla(): void
    {
        $duena = $this->pacientePiloto();
        $intruso = $this->pacientePiloto();
        $cid = $this->platicaDe($duena, 'MIP · Mi expediente');

        $tocadas = $this->consultasAMensajes(function () use ($intruso, $cid) {
            $this->actingAs($intruso)
                ->postJson('/v2/residente/chat', ['message' => '¿qué me dijeron la vez pasada?', 'scope' => 'mip', 'conversation_id' => $cid])
                ->assertNotFound();
        });

        $this->assertSame(0, $tocadas, 'No debe leer ni escribir mensajes de una plática ajena.');
        $this->assertSame(1, DB::table('agent_conversation_messages')->where('conversation_id', $cid)->count());
        MipPaciente::assertNeverPrompted();
    }

    public function test_medico_no_continua_platicas_del_paciente_ni_de_otro_medico(): void
    {
        // El médico ve los ids de las pláticas MIP del paciente en
        // Transcripciones IA; con ellos no puede escribirles ni cargarlas.
        $medico = $this->medico();
        $paciente = $this->pacientePiloto();
        $ajenas = [
            $this->platicaDe($paciente, 'MIP · Mi expediente'),
            $this->platicaDe($paciente, 'Acompañante'),
            $this->platicaDe($this->medico(), 'Residente · Consultorio'),
        ];

        foreach ($ajenas as $cid) {
            $tocadas = $this->consultasAMensajes(function () use ($medico, $cid) {
                $this->actingAs($medico)
                    ->postJson('/v2/residente/chat', ['message' => 'resume lo anterior', 'scope' => 'consultorio', 'conversation_id' => $cid])
                    ->assertNotFound()
                    // El cajón del Residente muestra este texto: en una compu
                    // compartida (sessionStorage sin usuario) dice qué hacer.
                    ->assertJsonPath('message', 'Esa conversación no existe o no es tuya. Empieza una nueva con el botón +.');
            });
            $this->assertSame(0, $tocadas);
            $this->assertSame(1, DB::table('agent_conversation_messages')->where('conversation_id', $cid)->count());
        }

        ResidenteConsultorio::assertNeverPrompted();
    }

    public function test_residente_el_medico_sigue_su_propia_platica(): void
    {
        $medico = $this->medico();
        $cid = $this->platicaDe($medico, 'Residente · Consultorio');

        $resp = $this->actingAs($medico)
            ->postJson('/v2/residente/chat', ['message' => 'sigamos', 'scope' => 'consultorio', 'conversation_id' => $cid])
            ->assertOk()
            ->assertHeader('X-Conversation-Id', $cid);
        $resp->streamedContent();

        ResidenteConsultorio::assertPrompted('sigamos');
        $this->assertSame(3, DB::table('agent_conversation_messages')->where('conversation_id', $cid)->count());
    }
}

<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Services\ClinicalAiAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A2 de la segunda vuelta (2026-11-29): leer las pláticas del asistente del paciente (MIP) también es IA clínica. Antes
 * cualquier Administrador las listaba y leía, y el binding del paciente no filtraba establecimiento: un Administrador de
 * otro establecimiento leía las del paciente. Regla: rol clínico (antes del binding) y mismo establecimiento.
 */
class AccesoIaTranscripcionesTest extends AccesoIaClinicaTestCase
{
    private const MENSAJE = 'MENSAJE-FICTICIO-DEL-PACIENTE';

    private string $conversacion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->conversacion = (string) Str::uuid();
        DB::table('agent_conversations')->insert([
            'id' => $this->conversacion, 'user_id' => $this->pacienteUser->id, 'title' => 'MIP · Mi expediente',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('agent_conversation_messages')->insert([
            'id' => (string) Str::uuid(), 'conversation_id' => $this->conversacion, 'user_id' => $this->pacienteUser->id,
            'agent' => 'MipPaciente', 'role' => 'user', 'content' => self::MENSAJE, 'attachments' => '[]',
            'tool_calls' => '[]', 'tool_results' => '[]', 'usage' => '[]', 'meta' => '[]',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a2_sin_rol_clinico_no_lista_ni_lee_las_platicas_del_paciente(): void
    {
        foreach ([$this->adminA, $this->asistenteA, $this->adminZ] as $u) {
            $this->actingAs($u)->getJson(route('v2.ai-transcripts.index', $this->paciente))
                ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);
            $this->actingAs($u)->getJson(route('v2.ai-transcripts.show', [$this->paciente, $this->conversacion]))
                ->assertForbidden()->assertDontSee(self::MENSAJE);
        }
    }

    public function test_a2_con_rol_clinico_de_otro_establecimiento_no_las_ve(): void
    {
        $adminMedicoZ = $this->usuario('admin-medico-z', 'Administrador', $this->orgZ);
        $adminMedicoZ->assignRole('Médico');

        $this->actingAs($adminMedicoZ)->getJson(route('v2.ai-transcripts.index', $this->paciente))->assertNotFound();
        $this->actingAs($adminMedicoZ)->getJson(route('v2.ai-transcripts.show', [$this->paciente, $this->conversacion]))
            ->assertNotFound()->assertDontSee(self::MENSAJE);
    }

    public function test_a2_la_titular_sigue_leyendolas(): void
    {
        $this->actingAs($this->medicaA)->get(route('v2.ai-transcripts.index', $this->paciente))->assertOk();
        $this->actingAs($this->medicaA)->get(route('v2.ai-transcripts.show', [$this->paciente, $this->conversacion]))
            ->assertOk()->assertSee(self::MENSAJE);
    }
}

<?php

namespace Tests\Feature\Security;

use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\CreateConsultationTool;
use App\Mcp\Tools\Emr\UpdateConsultationTool;
use App\Models\Consultation;
use App\Models\Doctor;
use Illuminate\Support\Carbon;

/**
 * Herramientas MCP create-consultation y update-consultation (defecto del 2026-11-29). Datos ficticios.
 *
 * $request->string() devuelve un Stringable: «! empty($x)» era siempre verdadero y «(float) $x» lanzaba un aviso que la
 * herramienta convertía en error, así que las dos fallaban en cualquier llamada. Por la misma causa el motivo vacío
 * pasaba la validación de obligatorios. Al revivir las herramientas también se cuida: la hora de la consulta es la del
 * consultorio (consulted_at es hora de pared) y editar por MCP no cambia al médico titular.
 */
class McpConsultaArgumentosTest extends AccesoConsultasTestCase
{
    public function test_crea_la_consulta_con_signos_vitales_en_texto(): void
    {
        EmrServer::actingAs($this->medicaA)
            ->tool(CreateConsultationTool::class, [
                'patient_id' => $this->paciente->id, 'reason' => 'MOTIVO-FICTICIO', 'plan' => 'PLAN-MCP',
                'temperature_c' => '36.5', 'weight_kg' => '70.5', 'height_m' => '1.75', 'pulse' => 72,
            ])
            ->assertOk()
            ->assertHasNoErrors();

        $nueva = $this->ultimaConsultaNueva();
        $this->assertSame('MOTIVO-FICTICIO', $nueva->reason);
        $this->assertSame('PLAN-MCP', $nueva->plan);
        $this->assertEqualsWithDelta(36.5, (float) $nueva->temperature_c, 0.001);
        $this->assertEqualsWithDelta(70.5, (float) $nueva->weight_kg, 0.001);
        $this->assertEqualsWithDelta(1.75, (float) $nueva->height_m, 0.001);
        $this->assertEqualsWithDelta(23.0, (float) $nueva->bmi, 0.05);
        $this->assertSame(72, (int) $nueva->pulse);
        $this->assertSame((int) $this->doctorA->id, (int) $nueva->doctor_id);
    }

    public function test_crea_la_consulta_sin_signos_vitales(): void
    {
        EmrServer::actingAs($this->medicaA)
            ->tool(CreateConsultationTool::class, ['patient_id' => $this->paciente->id, 'reason' => 'MOTIVO-FICTICIO'])
            ->assertHasNoErrors();

        $nueva = $this->ultimaConsultaNueva();
        $this->assertNull($nueva->temperature_c);
        $this->assertNull($nueva->weight_kg);
        $this->assertNull($nueva->subjective);
        $this->assertNotSame('', (string) $nueva->visit_kind);
    }

    public function test_la_hora_de_la_consulta_es_la_del_consultorio(): void
    {
        $this->orgA->forceFill(['timezone' => 'America/Mexico_City'])->save();

        EmrServer::actingAs($this->medicaA)
            ->tool(CreateConsultationTool::class, ['patient_id' => $this->paciente->id, 'reason' => 'MOTIVO-FICTICIO'])
            ->assertHasNoErrors();

        $pared = Carbon::now('America/Mexico_City')->format('Y-m-d H:i:s');
        $guardada = $this->ultimaConsultaNueva()->consulted_at->format('Y-m-d H:i:s');
        $this->assertLessThan(120, abs(strtotime($pared) - strtotime($guardada)), "consulted_at={$guardada}, hora de pared={$pared}");
    }

    public function test_sin_motivo_no_crea_consulta(): void
    {
        $antes = Consultation::withoutGlobalScopes()->count();

        EmrServer::actingAs($this->medicaA)
            ->tool(CreateConsultationTool::class, ['patient_id' => $this->paciente->id, 'reason' => '   '])
            ->assertHasErrors(['obligatorios']);
        EmrServer::actingAs($this->medicaA)
            ->tool(CreateConsultationTool::class, ['patient_id' => $this->paciente->id])
            ->assertHasErrors(['obligatorios']);

        $this->assertSame($antes, Consultation::withoutGlobalScopes()->count());
    }

    public function test_un_signo_vital_que_no_es_numero_se_rechaza_sin_guardar(): void
    {
        $antes = Consultation::withoutGlobalScopes()->count();

        EmrServer::actingAs($this->medicaA)
            ->tool(CreateConsultationTool::class, ['patient_id' => $this->paciente->id, 'reason' => 'MOTIVO-FICTICIO', 'temperature_c' => 'fiebre'])
            ->assertHasErrors(['temperature_c']);

        $this->assertSame($antes, Consultation::withoutGlobalScopes()->count());
    }

    public function test_acepta_coma_decimal(): void
    {
        EmrServer::actingAs($this->medicaA)
            ->tool(CreateConsultationTool::class, ['patient_id' => $this->paciente->id, 'reason' => 'MOTIVO-FICTICIO', 'temperature_c' => '37,2'])
            ->assertHasNoErrors();

        $this->assertEqualsWithDelta(37.2, (float) $this->ultimaConsultaNueva()->temperature_c, 0.001);
    }

    public function test_edita_solo_lo_que_se_manda_y_guarda_la_version(): void
    {
        EmrServer::actingAs($this->medicaA)
            ->tool(UpdateConsultationTool::class, ['consultation_id' => $this->consulta->id, 'plan' => 'PLAN POR MCP', 'weight_kg' => '80', 'height_m' => '1.80'])
            ->assertOk()
            ->assertHasNoErrors();

        $c = $this->fresca();
        $this->assertSame('PLAN POR MCP', $c->plan);
        $this->assertSame(self::SOAP, $c->subjective, 'Lo que no se mandó no cambia.');
        $this->assertEqualsWithDelta(80.0, (float) $c->weight_kg, 0.001);
        $this->assertEqualsWithDelta(24.7, (float) $c->bmi, 0.05); // 80 / 1.80²
        $this->assertDatabaseHas('consultation_versions', ['consultation_id' => $this->consulta->id]);
    }

    public function test_editar_sin_signos_vitales_conserva_los_guardados(): void
    {
        Consultation::withoutGlobalScopes()->whereKey($this->consulta->id)->update(['temperature_c' => 36.8, 'weight_kg' => 65.0]);

        EmrServer::actingAs($this->medicaA)
            ->tool(UpdateConsultationTool::class, ['consultation_id' => $this->consulta->id, 'assessment' => 'IMPRESION-MCP'])
            ->assertHasNoErrors();

        $c = $this->fresca();
        $this->assertSame('IMPRESION-MCP', $c->assessment);
        $this->assertEqualsWithDelta(36.8, (float) $c->temperature_c, 0.001);
        $this->assertEqualsWithDelta(65.0, (float) $c->weight_kg, 0.001);
        $this->assertSame('PLAN ORIGINAL', $c->plan);
    }

    public function test_editar_por_mcp_no_cambia_al_medico_titular(): void
    {
        // B escribió la consulta y la titular es A (residente que escribe por su adscrita). B tiene ficha de médico.
        Doctor::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $this->medicoB->id]);
        $deB = $this->nuevaConsulta($this->medicoB, $this->doctorA, ['plan' => 'PLAN DE B']);

        EmrServer::actingAs($this->medicoB)
            ->tool(UpdateConsultationTool::class, ['consultation_id' => $deB->id, 'plan' => 'PLAN DE B CORREGIDO'])
            ->assertHasNoErrors();

        $c = $this->fresca($deB);
        $this->assertSame('PLAN DE B CORREGIDO', $c->plan);
        $this->assertSame((int) $this->doctorA->id, (int) $c->doctor_id);
    }

    public function test_un_signo_vital_que_no_es_numero_no_edita(): void
    {
        EmrServer::actingAs($this->medicaA)
            ->tool(UpdateConsultationTool::class, ['consultation_id' => $this->consulta->id, 'plan' => 'PLAN POR MCP', 'height_m' => 'alto'])
            ->assertHasErrors(['height_m']);

        $this->assertSame('PLAN ORIGINAL', $this->fresca()->plan);
        $this->assertDatabaseMissing('consultation_versions', ['consultation_id' => $this->consulta->id]);
    }

    private function ultimaConsultaNueva(): Consultation
    {
        return Consultation::withoutGlobalScopes()->whereKeyNot($this->consulta->id)->latest('id')->firstOrFail();
    }
}

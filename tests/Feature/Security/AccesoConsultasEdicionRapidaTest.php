<?php

namespace Tests\Feature\Security;

use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\UpdateConsultationTool;

/**
 * H3 (verificación de acceso a consultas, 2026-11-28): el editor rápido de la lista de consultas del paciente
 * (PUT /v2/patients/{p}/consultations/{c}) y la herramienta MCP update-consultation editaban sin pasar por
 * ConsultationPolicy::update ni guardar el motivo del cambio. Regla vigente (decisión de producto, 2026-10-02): edita el creador o
 * el médico titular; cada edición guarda la versión previa, el motivo pasadas 24 h y bitácora en audit_logs.
 */
class AccesoConsultasEdicionRapidaTest extends AccesoConsultasTestCase
{
    private function editarRapido($usuario, array $datos = [])
    {
        return $this->actingAs($usuario)->put(route('v2.patients.consultations.update', [$this->paciente, $this->consulta]), $datos + [
            'plan' => 'PLAN CAMBIADO',
        ]);
    }

    public function test_h3_medico_invitado_no_edita_la_consulta_ajena_por_el_editor_rapido(): void
    {
        $this->editarRapido($this->medicoB)->assertForbidden();

        $this->assertSame('PLAN ORIGINAL', $this->fresca()->plan);
        $this->assertDatabaseMissing('consultation_versions', ['consultation_id' => $this->consulta->id]);
    }

    public function test_h3_el_403_del_editor_rapido_dice_en_espanol_por_que(): void
    {
        $this->actingAs($this->medicoB)
            ->putJson(route('v2.patients.consultations.update', [$this->paciente, $this->consulta]), ['plan' => 'PLAN CAMBIADO'])
            ->assertForbidden()
            ->assertJsonPath('message', \App\Policies\ConsultationPolicy::MSG_EDITAR);
    }

    public function test_h3_recepcion_del_equipo_no_edita_la_consulta_por_el_editor_rapido(): void
    {
        $recepcion = $this->usuario('recepcion-a', 'Asistente', $this->orgA);
        $this->alEquipoDe($this->medicaA, $recepcion, $this->orgA);

        $this->editarRapido($recepcion)->assertForbidden();

        $this->assertSame('PLAN ORIGINAL', $this->fresca()->plan);
    }

    public function test_h3_la_ruta_v1_del_editor_rapido_tambien_pasa_por_la_politica(): void
    {
        $this->actingAs($this->medicoB)
            ->put(route('clinical.patients.consultations.update', [$this->paciente, $this->consulta]), ['plan' => 'PLAN CAMBIADO'])
            ->assertForbidden();

        $this->assertSame('PLAN ORIGINAL', $this->fresca()->plan);
    }

    public function test_h3_la_autora_edita_pasadas_24_horas_con_motivo_version_y_bitacora(): void
    {
        $this->envejecer($this->consulta, '-3 days');

        $this->editarRapido($this->medicaA, [
            'plan' => 'PLAN CORREGIDO', 'edit_reason' => 'Corrección de dosis transcrita',
        ])->assertRedirect(route('v2.patients.consultations.index', $this->paciente));

        $this->assertSame('PLAN CORREGIDO', $this->fresca()->plan);
        $this->assertDatabaseHas('consultation_versions', [
            'consultation_id' => $this->consulta->id, 'edit_reason' => 'Corrección de dosis transcrita',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'consultation.updated', 'entity_type' => 'Consultation', 'entity_id' => $this->consulta->id,
            'actor_user_id' => $this->medicaA->id,
        ]);
    }

    public function test_h3_pasadas_24_horas_sin_motivo_el_editor_rapido_no_guarda(): void
    {
        $this->envejecer($this->consulta, '-3 days');

        $this->editarRapido($this->medicaA)->assertSessionHasErrors('edit_reason');

        $this->assertSame('PLAN ORIGINAL', $this->fresca()->plan);
    }

    public function test_h3_el_medico_titular_que_no_es_autor_si_edita(): void
    {
        $enfermera = $this->usuario('enfermera-a', 'Enfermería', $this->orgA);
        $this->consulta = $this->nuevaConsulta($enfermera, $this->doctorA, ['plan' => 'PLAN ORIGINAL']);

        $this->editarRapido($this->medicaA)->assertRedirect();

        $this->assertSame('PLAN CAMBIADO', $this->fresca()->plan);
    }

    /**
     * Hoy la herramienta falla en cualquier llamada antes de guardar ((float) sobre un Stringable al armar el DTO), así
     * que B no logra editar; la prueba exige que el rechazo sea por la regla de edición y no por ese error.
     */
    public function test_h3_mcp_update_consultation_rechaza_a_quien_no_es_autor_ni_titular(): void
    {
        EmrServer::actingAs($this->medicoB)
            ->tool(UpdateConsultationTool::class, ['consultation_id' => $this->consulta->id, 'plan' => 'PLAN CAMBIADO POR MCP'])
            ->assertHasErrors(['Solo el autor de la consulta o el médico titular']);

        $this->assertSame('PLAN ORIGINAL', $this->fresca()->plan);
        $this->assertDatabaseMissing('consultation_versions', ['consultation_id' => $this->consulta->id]);
    }

    public function test_h3_mcp_pide_motivo_pasadas_24_horas(): void
    {
        $this->envejecer($this->consulta, '-3 days');

        EmrServer::actingAs($this->medicaA)
            ->tool(UpdateConsultationTool::class, ['consultation_id' => $this->consulta->id, 'plan' => 'PLAN POR MCP'])
            ->assertHasErrors(['motivo']);

        $this->assertSame('PLAN ORIGINAL', $this->fresca()->plan);
    }
}

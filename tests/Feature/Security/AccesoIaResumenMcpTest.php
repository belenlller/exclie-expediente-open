<?php

namespace Tests\Feature\Security;

use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\GenerateAiSummaryTool;

/**
 * M1 de la segunda vuelta (2026-11-29): la herramienta MCP generate-ai-summary compilaba la valoración y el plan de
 * las 10 consultas más recientes del paciente, también las que el médico sin view_all_consultations no ve en pantalla.
 */
class AccesoIaResumenMcpTest extends AccesoIaClinicaTestCase
{
    public function test_m1_el_resumen_mcp_no_trae_la_valoracion_ni_el_plan_de_consultas_ocultas(): void
    {
        $this->consultaDeB();

        EmrServer::actingAs($this->medicoB)
            ->tool(GenerateAiSummaryTool::class, ['patient_id' => $this->paciente->id])
            ->assertHasNoErrors()
            ->assertSee('MOTIVO-PROPIO-DE-B')
            ->assertDontSee(self::ANALISIS)
            ->assertDontSee('PLAN ORIGINAL');
    }

    public function test_m1_la_titular_sigue_recibiendo_todo(): void
    {
        EmrServer::actingAs($this->medicaA)
            ->tool(GenerateAiSummaryTool::class, ['patient_id' => $this->paciente->id])
            ->assertSee(self::ANALISIS)
            ->assertSee('PLAN ORIGINAL');
    }
}

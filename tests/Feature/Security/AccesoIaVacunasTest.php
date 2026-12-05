<?php

namespace Tests\Feature\Security;

use App\Ai\Tools\PatientContextTool;
use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\GetPatientTimelineTool;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request as ToolRequest;

/**
 * B1 de la segunda vuelta (2026-11-29): las vacunas cuelgan de una consulta y el Residente y la línea de tiempo MCP las
 * entregaban de todas, también de las consultas que el médico sin view_all_consultations no ve en pantalla.
 */
class AccesoIaVacunasTest extends AccesoIaClinicaTestCase
{
    private const VACUNA_A = 'VACUNA-FICTICIA-DE-A';

    private const VACUNA_B = 'VACUNA-FICTICIA-DE-B';

    protected function setUp(): void
    {
        parent::setUp();
        $deB = $this->consultaDeB();
        foreach ([[$this->consulta->id, self::VACUNA_A], [$deB->id, self::VACUNA_B]] as [$consultaId, $nombre]) {
            DB::table('consultation_vaccines')->insert([
                'consultation_id' => $consultaId, 'vaccine_name' => $nombre, 'dose_type' => 'Refuerzo',
                'application_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function test_b1_el_residente_no_entrega_vacunas_de_consultas_ocultas(): void
    {
        $this->actingAs($this->medicoB);
        $out = (new PatientContextTool($this->paciente, $this->medicoB))->handle(new ToolRequest(['section' => 'vacunas']));

        $this->assertStringNotContainsString(self::VACUNA_A, $out);
        $this->assertStringContainsString(self::VACUNA_B, $out);

        $this->actingAs($this->medicaA);
        $out = (new PatientContextTool($this->paciente, $this->medicaA))->handle(new ToolRequest(['section' => 'vacunas']));
        $this->assertStringContainsString(self::VACUNA_A, $out);
    }

    public function test_b1_el_mip_del_paciente_sigue_viendo_todas_sus_vacunas(): void
    {
        $this->actingAs($this->pacienteUser);
        $out = (new PatientContextTool($this->paciente, $this->pacienteUser, forPatient: true))
            ->handle(new ToolRequest(['section' => 'vacunas']));

        $this->assertStringContainsString(self::VACUNA_A, $out);
        $this->assertStringContainsString(self::VACUNA_B, $out);
    }

    public function test_b1_la_linea_de_tiempo_mcp_no_entrega_vacunas_de_consultas_ocultas(): void
    {
        EmrServer::actingAs($this->medicoB)
            ->tool(GetPatientTimelineTool::class, ['patient_id' => $this->paciente->id])
            ->assertHasNoErrors()->assertDontSee(self::VACUNA_A)->assertSee(self::VACUNA_B);

        EmrServer::actingAs($this->medicaA)
            ->tool(GetPatientTimelineTool::class, ['patient_id' => $this->paciente->id])
            ->assertSee(self::VACUNA_A);
    }
}

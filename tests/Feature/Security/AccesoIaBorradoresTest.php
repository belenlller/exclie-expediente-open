<?php

namespace Tests\Feature\Security;

use App\Ai\Tools\PrescriptionDraftTool;
use App\Ai\Tools\StudyOrderDraftTool;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request as ToolRequest;

/**
 * B2 de la segunda vuelta (2026-11-29): los borradores de receta y de orden del Residente buscaban la consulta por id
 * entre todas las del paciente y la tarjeta mostraba su fecha y 60 caracteres del motivo; con el id de una consulta
 * que el médico no ve en pantalla, la revelaban. Ahora una consulta oculta responde igual que una que no existe.
 */
class AccesoIaBorradoresTest extends AccesoIaClinicaTestCase
{
    private const MOTIVO_A = 'MOTIVO-FICTICIO-DE-A';

    private const NO_EXISTE = 'Esa consulta no existe en el expediente de este paciente.';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('consultations')->where('id', $this->consulta->id)->update(['reason' => self::MOTIVO_A]);
    }

    private function receta(): ToolRequest
    {
        return new ToolRequest(['consultation_id' => $this->consulta->id, 'prescriptions' => [
            ['medication' => 'Medicamento ficticio', 'dosage' => '1 tableta', 'frequency' => 'c/8 h', 'duration' => '3 días'],
        ]]);
    }

    private function orden(): ToolRequest
    {
        return new ToolRequest(['consultation_id' => $this->consulta->id, 'study_orders' => [['study_name' => 'Estudio ficticio']]]);
    }

    public function test_b2_con_el_id_de_una_consulta_oculta_los_borradores_no_revelan_fecha_ni_motivo(): void
    {
        $this->actingAs($this->medicoB);

        foreach ([
            (new PrescriptionDraftTool($this->medicoB, $this->paciente))->handle($this->receta()),
            (new StudyOrderDraftTool($this->medicoB, $this->paciente))->handle($this->orden()),
        ] as $out) {
            $this->assertStringContainsString(self::NO_EXISTE, $out);
            $this->assertStringNotContainsString(self::MOTIVO_A, $out);
        }
    }

    public function test_b2_la_titular_sigue_preparando_borradores_sobre_su_consulta(): void
    {
        $this->actingAs($this->medicaA);

        foreach ([
            (new PrescriptionDraftTool($this->medicaA, $this->paciente))->handle($this->receta()),
            (new StudyOrderDraftTool($this->medicaA, $this->paciente))->handle($this->orden()),
        ] as $out) {
            $this->assertStringNotContainsString(self::NO_EXISTE, $out);
            $this->assertStringContainsString(self::MOTIVO_A, $out);
        }
    }
}

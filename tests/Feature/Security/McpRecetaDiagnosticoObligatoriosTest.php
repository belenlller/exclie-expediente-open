<?php

namespace Tests\Feature\Security;

use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\AddDiagnosisTool;
use App\Mcp\Tools\Emr\CreatePrescriptionTool;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationPrescription;

/**
 * Obligatorios de create-prescription y add-diagnosis (revisión del 2026-11-29). Datos ficticios. Con
 * $request->string() la comprobación de obligatorios nunca fallaba: una receta con solo el medicamento se guardaba con
 * dosis, frecuencia y duración vacías, y un diagnóstico sin código ni descripción se guardaba vacío. Los opcionales
 * vacíos se guardaban como texto vacío; ahora quedan nulos.
 */
class McpRecetaDiagnosticoObligatoriosTest extends AccesoConsultasTestCase
{
    private const RECETA = [
        'medication' => 'MEDICAMENTO-FICTICIO', 'dosage' => '1 tableta', 'frequency' => 'cada 8 horas', 'duration' => '7 días',
    ];

    public function test_una_receta_sin_dosis_frecuencia_o_duracion_no_se_guarda(): void
    {
        foreach (['dosage', 'frequency', 'duration', 'medication'] as $falta) {
            foreach ([null, '', '   '] as $vacio) {
                $args = self::RECETA + ['consultation_id' => $this->consulta->id];
                if ($vacio === null) {
                    unset($args[$falta]);
                } else {
                    $args[$falta] = $vacio;
                }

                EmrServer::actingAs($this->medicaA)->tool(CreatePrescriptionTool::class, $args)->assertHasErrors(['obligatorios']);
            }
        }

        $this->assertSame(0, ConsultationPrescription::query()->count());
    }

    public function test_una_receta_completa_se_guarda_y_los_opcionales_vacios_quedan_nulos(): void
    {
        EmrServer::actingAs($this->medicaA)
            ->tool(CreatePrescriptionTool::class, self::RECETA + [
                'consultation_id' => $this->consulta->id, 'route' => '', 'presentation' => '  ', 'medication' => '  MEDICAMENTO-FICTICIO ',
            ])
            ->assertHasNoErrors();

        $receta = ConsultationPrescription::query()->sole();
        $this->assertSame('MEDICAMENTO-FICTICIO', $receta->medication);
        $this->assertSame('cada 8 horas', $receta->frequency);
        $this->assertNull($receta->route);
        $this->assertNull($receta->presentation);
        $this->assertNull($receta->notes);
    }

    public function test_un_campo_mas_largo_que_su_columna_se_rechaza_antes_de_la_base(): void
    {
        EmrServer::actingAs($this->medicaA)
            ->tool(CreatePrescriptionTool::class, ['dosage' => str_repeat('d', 501), 'consultation_id' => $this->consulta->id] + self::RECETA)
            ->assertHasErrors(['dosage', 'máximo 500']);

        $this->assertSame(0, ConsultationPrescription::query()->count());

        // dosage, frequency, duration, route y presentation son VARCHAR(500) desde 2026_05_25_180000: 500 sí cabe.
        EmrServer::actingAs($this->medicaA)
            ->tool(CreatePrescriptionTool::class, ['dosage' => str_repeat('d', 500), 'consultation_id' => $this->consulta->id] + self::RECETA)
            ->assertHasNoErrors();

        $this->assertSame(500, mb_strlen(ConsultationPrescription::query()->sole()->dosage));
    }

    public function test_un_diagnostico_sin_codigo_o_descripcion_no_se_guarda(): void
    {
        $casos = [
            ['description' => 'DIAGNOSTICO-FICTICIO'],
            ['code' => 'ZZ9', 'description' => '   '],
            ['code' => '', 'description' => 'DIAGNOSTICO-FICTICIO'],
            [],
        ];

        foreach ($casos as $args) {
            EmrServer::actingAs($this->medicaA)
                ->tool(AddDiagnosisTool::class, $args + ['consultation_id' => $this->consulta->id])
                ->assertHasErrors(['obligatorios']);
        }

        $this->assertSame(0, ConsultationDiagnosis::query()->count());
    }

    public function test_un_diagnostico_completo_se_guarda_y_las_notas_vacias_quedan_nulas(): void
    {
        EmrServer::actingAs($this->medicaA)
            ->tool(AddDiagnosisTool::class, ['consultation_id' => $this->consulta->id, 'code' => 'ZZ9', 'description' => 'DIAGNOSTICO-FICTICIO', 'notes' => ' '])
            ->assertHasNoErrors();

        $dx = ConsultationDiagnosis::query()->sole();
        $this->assertSame('ZZ9', $dx->code);
        $this->assertSame('DIAGNOSTICO-FICTICIO', $dx->description);
        $this->assertNull($dx->notes);
    }
}

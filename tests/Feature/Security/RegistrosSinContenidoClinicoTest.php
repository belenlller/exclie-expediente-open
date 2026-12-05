<?php

namespace Tests\Feature\Security;

use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\AddDiagnosisTool;
use App\Mcp\Tools\Emr\CreateConsultationTool;
use App\Mcp\Tools\Emr\CreatePrescriptionTool;
use App\Models\McpAuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

/**
 * Contenido clínico fuera de su lugar (defecto del 2026-11-29). Datos ficticios. Los registros guardan qué se hizo y
 * sobre qué registro, no el contenido clínico:
 *  - ClinicalPhotoController::store mandaba al registro del servidor el texto de las notas de la foto y el nombre
 *    original del archivo (que suele llevar el nombre del paciente);
 *  - mcp_audit_logs.input guardaba medicamento, dosis, frecuencia y duración (create-prescription), código y
 *    descripción del diagnóstico (add-diagnosis) y el motivo de consulta (create-consultation).
 */
class RegistrosSinContenidoClinicoTest extends AccesoConsultasTestCase
{
    public function test_subir_una_foto_no_manda_notas_ni_nombre_del_archivo_al_registro(): void
    {
        Storage::fake('public');
        $registros = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$registros) {
            $registros[] = $e->message.' '.json_encode($e->context, JSON_UNESCAPED_UNICODE);
        });

        $this->actingAs($this->medicaA)
            ->postJson(route('clinical.consultations.photos.store', $this->consulta), [
                'image' => UploadedFile::fake()->image('Paciente-Ficticio-Rodilla.jpg'),
                'notes' => 'NOTA-CLINICA-FICTICIA',
            ])
            ->assertOk();

        $todo = implode("\n", $registros);
        $this->assertStringContainsString('Image upload attempted', $todo, 'Se sigue registrando qué se hizo.');
        $this->assertStringContainsString('"consultation_id":'.$this->consulta->id, $todo, 'Y sobre qué consulta.');
        $this->assertStringNotContainsString('NOTA-CLINICA-FICTICIA', $todo);
        $this->assertStringNotContainsString('Paciente-Ficticio', $todo);

        // La nota sí se guarda en su lugar: la foto.
        $this->assertDatabaseHas('consultation_images', ['consultation_id' => $this->consulta->id, 'notes' => 'NOTA-CLINICA-FICTICIA']);
    }

    public function test_la_bitacora_mcp_de_una_receta_no_guarda_el_medicamento(): void
    {
        EmrServer::actingAs($this->medicaA)->tool(CreatePrescriptionTool::class, [
            'consultation_id' => $this->consulta->id, 'medication' => 'MEDICAMENTO-FICTICIO', 'dosage' => 'DOSIS-FICTICIA',
            'frequency' => 'FRECUENCIA-FICTICIA', 'duration' => 'DURACION-FICTICIA',
        ]);

        $input = $this->entradaAuditada('create-prescription');
        $this->assertStringContainsString((string) $this->consulta->id, $input);
        foreach (['MEDICAMENTO-FICTICIO', 'DOSIS-FICTICIA', 'FRECUENCIA-FICTICIA', 'DURACION-FICTICIA'] as $clinico) {
            $this->assertStringNotContainsString($clinico, $input);
        }
    }

    public function test_la_bitacora_mcp_de_un_diagnostico_no_guarda_codigo_ni_descripcion(): void
    {
        EmrServer::actingAs($this->medicaA)->tool(AddDiagnosisTool::class, [
            'consultation_id' => $this->consulta->id, 'code' => 'ZZ9.FICTICIO', 'description' => 'DIAGNOSTICO-FICTICIO',
        ]);

        $input = $this->entradaAuditada('add-diagnosis');
        $this->assertStringContainsString((string) $this->consulta->id, $input);
        $this->assertStringNotContainsString('ZZ9.FICTICIO', $input);
        $this->assertStringNotContainsString('DIAGNOSTICO-FICTICIO', $input);
    }

    public function test_la_bitacora_mcp_de_una_consulta_nueva_no_guarda_el_motivo(): void
    {
        EmrServer::actingAs($this->medicaA)->tool(CreateConsultationTool::class, [
            'patient_id' => $this->paciente->id, 'reason' => 'MOTIVO-FICTICIO',
        ]);

        $input = $this->entradaAuditada('create-consultation');
        $this->assertStringContainsString((string) $this->paciente->id, $input);
        $this->assertStringNotContainsString('MOTIVO-FICTICIO', $input);
    }

    private function entradaAuditada(string $tool): string
    {
        $fila = McpAuditLog::query()->where('tool', $tool)->latest('id')->first();
        $this->assertNotNull($fila, "La herramienta {$tool} debe dejar su fila en mcp_audit_logs.");

        return (string) json_encode($fila->input, JSON_UNESCAPED_UNICODE);
    }
}

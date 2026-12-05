<?php

namespace Tests\Feature\Security;

use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\CreateConsultationTool;
use App\Mcp\Tools\Emr\UpdateConsultationTool;
use App\Models\Consultation;
use App\Models\McpAuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use PDOException;

/**
 * Errores de las herramientas MCP sin contenido clínico (revisión del 2026-11-29). Datos ficticios.
 *
 * Al revivir create-consultation y update-consultation, un error de base (p. ej. la talla en centímetros, fuera del
 * rango de la columna) guardaba en mcp_audit_logs.error_message el SQL con sus valores (motivo, subjetivo) y lo
 * devolvía al cliente. Ahora: rangos del formulario web antes de llegar a la base; bitácora y cliente con clase y
 * código del error; el detalle sin contenido, al registro del servidor (AuditsToolUsage::toolFailure).
 */
class McpErroresSinContenidoTest extends AccesoConsultasTestCase
{
    private const CLINICO = ['MOTIVO-FICTICIO', 'SUBJETIVO-FICTICIO', 'insert into', 'update `consultations`'];

    public function test_la_talla_en_centimetros_se_rechaza_antes_de_la_base_al_crear(): void
    {
        $antes = Consultation::withoutGlobalScopes()->count();

        $respuesta = EmrServer::actingAs($this->medicaA)->tool(CreateConsultationTool::class, [
            'patient_id' => $this->paciente->id, 'reason' => 'MOTIVO-FICTICIO', 'subjective' => 'SUBJETIVO-FICTICIO', 'height_m' => '175',
        ]);

        $respuesta->assertHasErrors(['height_m', 'fuera de rango']);
        $this->assertSinContenido($this->errores($respuesta));
        $this->assertSame('ToolArgumentException', $this->ultimaFalla('create-consultation'));
        $this->assertSame($antes, Consultation::withoutGlobalScopes()->count());
    }

    public function test_la_talla_en_centimetros_se_rechaza_antes_de_la_base_al_editar(): void
    {
        $respuesta = EmrServer::actingAs($this->medicaA)->tool(UpdateConsultationTool::class, [
            'consultation_id' => $this->consulta->id, 'subjective' => 'SUBJETIVO-FICTICIO', 'height_m' => '175',
        ]);

        $respuesta->assertHasErrors(['height_m', 'fuera de rango']);
        $this->assertSinContenido($this->errores($respuesta));
        $this->assertSame('ToolArgumentException', $this->ultimaFalla('update-consultation'));
        $this->assertSame(self::SOAP, $this->fresca()->subjective);
        $this->assertDatabaseMissing('consultation_versions', ['consultation_id' => $this->consulta->id]);
    }

    public function test_rangos_del_formulario_web(): void
    {
        $casos = [
            ['pulse' => 400], ['bp_diastolic' => 250], ['temperature_c' => '50'], ['oxygen_saturation' => 101],
            ['glucose_mg_dl' => 2000], ['weight_kg' => '600'], ['pulse' => '72.5'], ['visit_kind' => 'URGENCIA'],
            ['weight_kg' => '200', 'height_m' => '1.0'], // IMC 200
            ['reason' => str_repeat('m', 2001)],
        ];
        $antes = Consultation::withoutGlobalScopes()->count();

        foreach ($casos as $caso) {
            $respuesta = EmrServer::actingAs($this->medicaA)
                ->tool(CreateConsultationTool::class, $caso + ['patient_id' => $this->paciente->id, 'reason' => 'MOTIVO-FICTICIO']);
            $this->assertNotEmpty($this->errores($respuesta), 'Debió rechazarse: '.json_encode(array_keys($caso)));
        }

        $this->assertSame($antes, Consultation::withoutGlobalScopes()->count());

        // Dentro de rango sí guarda.
        EmrServer::actingAs($this->medicaA)->tool(CreateConsultationTool::class, [
            'patient_id' => $this->paciente->id, 'reason' => 'MOTIVO-FICTICIO', 'pulse' => 300, 'oxygen_saturation' => 100,
            'temperature_c' => '45', 'visit_kind' => 'subsecuente',
        ])->assertHasNoErrors();
        $this->assertSame('SUBSECUENTE', Consultation::withoutGlobalScopes()->latest('id')->first()->visit_kind);
    }

    public function test_un_error_de_base_al_crear_no_sale_con_sql_ni_valores(): void
    {
        $registros = $this->capturarRegistros();
        $this->fallarAlEscribir('insert into `consultations`');

        $respuesta = EmrServer::actingAs($this->medicaA)->tool(CreateConsultationTool::class, [
            'patient_id' => $this->paciente->id, 'reason' => 'MOTIVO-FICTICIO', 'subjective' => 'SUBJETIVO-FICTICIO',
        ]);

        $respuesta->assertHasErrors(['QueryException SQLSTATE 22003/1264']);
        $this->assertSinContenido($this->errores($respuesta));
        $this->assertSame('QueryException SQLSTATE 22003/1264', $this->ultimaFalla('create-consultation'));

        $todo = implode("\n", $registros->getArrayCopy());
        $this->assertStringContainsString('Herramienta MCP falló', $todo, 'El detalle va al registro del servidor.');
        $this->assertStringContainsString('create-consultation', $todo);
        $this->assertSinContenido([$todo]);
    }

    public function test_un_error_de_base_al_editar_no_sale_con_sql_ni_valores(): void
    {
        $registros = $this->capturarRegistros();
        $this->fallarAlEscribir('update `consultations`');

        $respuesta = EmrServer::actingAs($this->medicaA)->tool(UpdateConsultationTool::class, [
            'consultation_id' => $this->consulta->id, 'subjective' => 'SUBJETIVO-FICTICIO',
        ]);

        $respuesta->assertHasErrors(['QueryException SQLSTATE 22003/1264']);
        $this->assertSinContenido($this->errores($respuesta));
        $this->assertSame('QueryException SQLSTATE 22003/1264', $this->ultimaFalla('update-consultation'));
        $this->assertSinContenido([implode("\n", $registros->getArrayCopy())]);
    }

    public function test_ninguna_herramienta_manda_el_mensaje_de_una_excepcion_a_la_bitacora_ni_al_cliente(): void
    {
        $culpables = [];
        foreach (File::allFiles(app_path('Mcp/Tools')) as $archivo) {
            if (str_contains($archivo->getContents(), 'getMessage()')) {
                $culpables[] = $archivo->getRelativePathname();
            }
        }

        $this->assertSame([], $culpables, 'Las fallas van por AuditsToolUsage::toolFailure.');
    }

    // ── Ayudantes ───────────────────────────────────────────────────────────

    /** Un error de base como el de la talla en centímetros, con el SQL y los valores en el mensaje. */
    private function fallarAlEscribir(string $inicioSql): void
    {
        DB::connection()->beforeExecuting(function (string $query, array $bindings) use ($inicioSql) {
            if (str_starts_with($query, $inicioSql)) {
                $pdo = new PDOException("SQLSTATE[22003]: Numeric value out of range: 1264 Out of range value for column 'height_m'");
                $pdo->errorInfo = ['22003', 1264, "Out of range value for column 'height_m'"];

                throw new QueryException('mysql', $query, $bindings, $pdo);
            }
        });
    }

    private function capturarRegistros(): \ArrayObject
    {
        $registros = new \ArrayObject;
        Event::listen(MessageLogged::class, function (MessageLogged $e) use ($registros) {
            $registros[] = $e->message.' '.json_encode($e->context, JSON_UNESCAPED_UNICODE);
        });

        return $registros;
    }

    /** @param array<int, string> $textos */
    private function assertSinContenido(array $textos): void
    {
        $todo = implode("\n", $textos);
        foreach (self::CLINICO as $clinico) {
            $this->assertStringNotContainsString($clinico, $todo);
        }
    }

    private function ultimaFalla(string $tool): ?string
    {
        $fila = McpAuditLog::query()->where('tool', $tool)->where('success', false)->latest('id')->first();
        $this->assertNotNull($fila, "Falta la fila de {$tool} en mcp_audit_logs.");
        $this->assertSinContenido([(string) $fila->error_message, (string) json_encode($fila->input)]);

        return $fila->error_message;
    }

    /** @return array<int, string> */
    private function errores(\Laravel\Mcp\Server\Testing\TestResponse $respuesta): array
    {
        return (fn () => $this->errors())->call($respuesta);
    }
}

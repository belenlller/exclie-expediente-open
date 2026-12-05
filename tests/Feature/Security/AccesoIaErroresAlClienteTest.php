<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Actions\SynthesizeRadiologyComboAction;
use App\Domain\Clinical\Services\ClinicalAiAccess;
use App\Domain\Clinical\Services\DermatomeAiService;
use App\Domain\Clinical\Services\LabResultAiService;
use App\Domain\Clinical\Services\MedGemaService;
use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\GetPatientConsultationsTool;
use App\Models\ClinicalResult;
use App\Models\DermatomeAssessment;
use App\Support\SafeClientError;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * B5 de la segunda vuelta (2026-11-29): el texto de una excepción llegaba al cliente. Puede llevar el SQL con sus
 * valores (aquí, una CURP ficticia) o la dirección y el proyecto del proveedor de IA. Ahora al cliente solo llegan los
 * mensajes escritos para el usuario; el resto recibe un mensaje genérico y el detalle va al registro del servidor, con
 * el SQL sin valores.
 */
class AccesoIaErroresAlClienteTest extends AccesoIaClinicaTestCase
{
    private const CURP = 'CURPFICTICIA000001';

    private const PROVEEDOR = 'https://us-central1-aiplatform.googleapis.com/v1/projects/proyecto-ficticio-123';

    private function falloDeBase(): QueryException
    {
        return new QueryException('mysql', 'select * from patients where curp = ?', [self::CURP], new \PDOException('SQLSTATE[HY000]: fallo ficticio'));
    }

    private function falloDelProveedor(): \RuntimeException
    {
        return new \RuntimeException('Vertex respondió 500 en '.self::PROVEEDOR);
    }

    private function sinSecretos($respuesta): void
    {
        $respuesta->assertDontSee(self::CURP)->assertDontSee('proyecto-ficticio-123')->assertDontSee('aiplatform.googleapis.com');
    }

    public function test_b5_resumen_e_interpretacion_de_resultado_no_devuelven_el_texto_de_la_excepcion(): void
    {
        $this->mock(LabResultAiService::class, fn ($m) => $m->shouldReceive('summarize')->andThrow($this->falloDeBase()));
        $resultado = ClinicalResult::withoutGlobalScopes()->create([
            'organization_id' => $this->orgA->id, 'patient_id' => $this->paciente->id, 'title' => 'Resultado ficticio',
            'result_text' => 'Texto ficticio', 'observed_at' => now(), 'created_by_user_id' => $this->medicaA->id,
        ]);

        $this->sinSecretos($this->actingAs($this->medicaA)->postJson(route('clinical.results.ai-summary', $resultado))
            ->assertStatus(422)->assertJsonPath('error', 'No se pudo generar el resumen con IA. Intenta de nuevo más tarde.'));
        $this->sinSecretos($this->actingAs($this->medicaA)->postJson(route('v2.residente.result.interpret'), ['result_id' => $resultado->id])
            ->assertStatus(503));
    }

    public function test_b5_dermatomas_combinado_de_radiologia_y_medgema_no_devuelven_el_texto_de_la_excepcion(): void
    {
        $evaluacion = DermatomeAssessment::create([
            'patient_id' => $this->paciente->id, 'doctor_id' => $this->medicaA->id, 'organization_id' => $this->orgA->id,
            'figure' => 'male', 'event_label' => 'Exploración ficticia', 'source_type' => 'native', 'immutable' => false,
        ]);
        $this->mock(DermatomeAiService::class, fn ($m) => $m->shouldReceive('summarize')->andThrow($this->falloDelProveedor()));
        $this->sinSecretos($this->actingAs($this->medicaA)->postJson(route('v2.dermatome-assessments.ai-summary', $evaluacion))
            ->assertStatus(422));

        $this->mock(SynthesizeRadiologyComboAction::class, fn ($m) => $m->shouldReceive('execute')->andThrow($this->falloDeBase()));
        $this->sinSecretos($this->actingAs($this->medicaA)->postJson(route('clinical.patients.radiology-reports.combo', $this->paciente), [])
            ->assertStatus(503));

        $this->mock(MedGemaService::class, function ($m) {
            $m->shouldReceive('analyze')->andReturn(['success' => false, 'error' => 'Error al procesar el análisis: '.self::PROVEEDOR]);
            $m->shouldReceive('getLastUsage')->andReturn(null);
        });
        $this->sinSecretos($this->actingAs($this->medicaA)->postJson('/medgema/analyze', ['reason' => 'Dolor ficticio'])->assertStatus(500));
    }

    public function test_b5_una_herramienta_mcp_no_devuelve_el_sql_ni_lo_guarda_con_valores_en_su_bitacora(): void
    {
        // ClinicalAiAccess es final: en su lugar, un doble que falla como fallaría la base de datos.
        $fallo = $this->falloDeBase();
        $this->app->instance(ClinicalAiAccess::class, new class($fallo)
        {
            public function __construct(private \Throwable $fallo) {}

            public function consultationOwnerFilter(): never
            {
                throw $this->fallo;
            }
        });

        EmrServer::actingAs($this->medicaA)
            ->tool(GetPatientConsultationsTool::class, ['patient_id' => $this->paciente->id])
            ->assertHasErrors([SafeClientError::GENERIC])
            ->assertDontSee(self::CURP);

        $bitacora = DB::table('mcp_audit_logs')->where('tool', 'get-patient-consultations')->latest('id')->value('error_message');
        $this->assertStringContainsString('QueryException', (string) $bitacora);
        $this->assertStringNotContainsString(self::CURP, (string) $bitacora);
    }

    public function test_b5_los_mensajes_escritos_para_el_usuario_si_llegan(): void
    {
        $this->assertSame('Falta el motivo del cambio.', SafeClientError::message(ValidationException::withMessages(['edit_reason' => 'Falta el motivo del cambio.'])));
        $this->assertSame(SafeClientError::GENERIC, SafeClientError::message($this->falloDeBase()));
        $this->assertSame(SafeClientError::GENERIC, SafeClientError::message($this->falloDelProveedor()));
        $this->assertStringNotContainsString(self::CURP, (string) SafeClientError::logContext($this->falloDeBase())['detail']);
    }
}

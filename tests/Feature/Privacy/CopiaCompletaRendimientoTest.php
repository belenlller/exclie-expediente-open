<?php

namespace Tests\Feature\Privacy;

use App\Jobs\Privacy\FullRecordExport\StartFullRecordExportJob;
use App\Jobs\Privacy\FullRecordExport\WriteFullRecordExportBatchJob;
use App\Models\FullRecordExport;
use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * H4 (2026-11-29): la copia de un médico grande no terminaba (440 ms y 93 consultas SQL por paciente; un médico
 * grande tiene decenas de miles de pacientes). Esta prueba arma 40 pacientes ficticios con 3 consultas y sus hijos, mide la fase que
 * escribe los expedientes (los lotes, que es lo que crece con el número de pacientes) y deja los números en
 * storage/logs/rendimiento-copia.txt. El tope es por paciente.
 */
class CopiaCompletaRendimientoTest extends TestCase
{
    use CopiaCompletaEscenario;
    use RefreshDatabase;

    private const PACIENTES = 40;

    private const TOPE_CONSULTAS_SQL_POR_PACIENTE = 8;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
    }

    protected function tearDown(): void
    {
        $this->limpiarEscenario();
        parent::tearDown();
    }

    public function test_consultas_sql_por_paciente_acotadas(): void
    {
        $t = ['created_at' => now(), 'updated_at' => now()];
        for ($i = 0; $i < self::PACIENTES; $i++) {
            $p = $this->pacienteCopia($this->orgA, $this->medicaA);
            DB::table('patient_antecedents')->insert(['organization_id' => $this->orgA->id, 'patient_id' => $p->id, 'antecedent_type' => 'PATOLOGICO', 'description' => 'Antecedente ficticio'] + $t);
            DB::table('patient_allergies')->insert(['organization_id' => $this->orgA->id, 'patient_id' => $p->id, 'allergy_type' => 'OTRO', 'allergen' => 'Ficticio'] + $t);
            DB::table('appointments')->insert(['user_id' => $this->medicaA->id, 'doctor_id' => $this->doctorA, 'patient_id' => $p->id, 'title' => 'Cita', 'start' => now(), 'end' => now()->addHour(), 'status' => 'scheduled'] + $t);
            // La mitad con lecturas en la bitácora (como en producción, muchos pacientes importados nunca se abrieron).
            if ($i % 2 === 0) {
                DB::table('patient_record_views')->insert(['patient_id' => $p->id, 'user_id' => $this->medicaA->id, 'organization_id' => $this->orgA->id, 'action' => 'view_expediente', 'created_at' => now()]);
            }
            for ($c = 0; $c < 3; $c++) {
                $consulta = $this->consulta($p, $this->medicaA, $this->doctorA, 'Consulta ficticia '.$c);
                DB::table('consultation_diagnoses')->insert(['consultation_id' => $consulta->id, 'code' => 'Z00', 'description' => 'Dx ficticio'] + $t);
                DB::table('consultation_prescriptions')->insert(['consultation_id' => $consulta->id, 'medication' => 'Medicamento ficticio'] + $t);
                DB::table('consultation_study_orders')->insert(['consultation_id' => $consulta->id, 'study_name' => 'Estudio ficticio'] + $t);
            }
        }
        $pacientes = Patient::withoutGlobalScopes()->where('organization_id', $this->orgA->id)->count();
        // Los valores de producción (el escenario usa lotes de 2 para ejercitar la reanudación).
        config(['copia-completa.batch_patients' => 500, 'copia-completa.chunk_patients' => 25]);

        Bus::fake();
        $this->pedirCopia($this->medicaA)->assertSessionHasNoErrors();
        $copia = $this->ultimaCopia($this->medicaA);
        app()->call([new StartFullRecordExportJob($copia->id), 'handle']);

        $consultasSql = 0;
        $patrones = [];
        DB::listen(function ($q) use (&$consultasSql, &$patrones) {
            $consultasSql++;
            $patron = mb_substr(preg_replace('/\d+/', 'N', $q->sql), 0, 90);
            $patrones[$patron] = ($patrones[$patron] ?? 0) + 1;
        });
        $inicio = microtime(true);
        $lotes = 0;
        do {
            app()->call([new WriteFullRecordExportBatchJob($copia->id), 'handle']);
            $copia->refresh();
            $lotes++;
        } while ($copia->status === FullRecordExport::STATUS_BUILDING && $copia->patients_done < $copia->patients_total && $lotes < 50);
        $ms = (microtime(true) - $inicio) * 1000;

        $this->assertSame(FullRecordExport::STATUS_BUILDING, $copia->status, (string) $copia->error);
        $this->assertSame($copia->patients_total, $copia->patients_done);
        $this->assertGreaterThanOrEqual(self::PACIENTES, $copia->patients_total);
        $porPaciente = $consultasSql / max(1, $copia->patients_total);
        @mkdir(storage_path('logs'), 0755, true);
        file_put_contents(storage_path('logs/rendimiento-copia.txt'), sprintf(
            "[%s] escritura: pacientes=%d (en el establecimiento %d) lotes=%d consultas_sql=%d por_paciente=%.1f ms_total=%.0f ms_por_paciente=%.1f\n",
            now()->toDateTimeString(), $copia->patients_total, $pacientes, $lotes, $consultasSql, $porPaciente, $ms, $ms / max(1, $copia->patients_total),
        ), FILE_APPEND);
        arsort($patrones);
        foreach (array_slice($patrones, 0, 12, true) as $patron => $veces) {
            file_put_contents(storage_path('logs/rendimiento-copia.txt'), "  {$veces} × {$patron}\n", FILE_APPEND);
        }

        $this->assertLessThanOrEqual(self::TOPE_CONSULTAS_SQL_POR_PACIENTE, $porPaciente, sprintf('%.1f consultas SQL por paciente', $porPaciente));
    }
}

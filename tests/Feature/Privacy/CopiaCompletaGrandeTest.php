<?php

namespace Tests\Feature\Privacy;

use App\Domain\Privacy\Services\FullRecordExport\ExportScope;
use App\Domain\Privacy\Services\FullRecordExport\PackagePassword;
use App\Jobs\Privacy\FullRecordExport\StartFullRecordExportJob;
use App\Jobs\Privacy\FullRecordExport\WriteFullRecordExportBatchJob;
use App\Models\FullRecordExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * H4 (2026-11-29): copias grandes. La contraseña se revisa antes de escribir cada bloque y, si caducó, se borra lo
 * escrito; el estimado cuenta los archivos del sistema anterior; y una copia que no cabe sale por partes. Datos
 * ficticios.
 */
class CopiaCompletaGrandeTest extends TestCase
{
    use CopiaCompletaEscenario;
    use RefreshDatabase;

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

    public function test_si_la_contrasena_caduca_a_media_copia_falla_y_borra_lo_escrito(): void
    {
        config(['copia-completa.batch_patients' => 1, 'copia-completa.chunk_patients' => 1]);
        Bus::fake();
        $this->pedirCopia($this->adminA)->assertSessionHasNoErrors();
        $copia = $this->ultimaCopia($this->adminA);

        app()->call([new StartFullRecordExportJob($copia->id), 'handle']);
        app()->call([new WriteFullRecordExportBatchJob($copia->id), 'handle']);
        $copia->refresh();
        $this->assertSame(1, $copia->patients_done);
        $this->assertFileExists($copia->workDir().'/staging/pacientes/00001/expediente.json', 'El primer lote escribió un paciente');

        PackagePassword::forget($copia);
        app()->call([new WriteFullRecordExportBatchJob($copia->id), 'handle']);

        $copia->refresh();
        $this->assertSame(FullRecordExport::STATUS_FAILED, $copia->status);
        $this->assertStringContainsString('contraseña', (string) $copia->error);
        $this->assertDirectoryDoesNotExist($copia->workDir(), 'Quedaron expedientes en claro tras caducar la contraseña');
    }

    public function test_el_lote_renueva_la_contrasena_mientras_avanza(): void
    {
        config(['copia-completa.idle_hours' => 1]);
        Bus::fake();
        $this->pedirCopia($this->medicaA);
        $copia = $this->ultimaCopia($this->medicaA);
        app()->call([new StartFullRecordExportJob($copia->id), 'handle']);

        $this->travel(50)->minutes();
        app()->call([new WriteFullRecordExportBatchJob($copia->id), 'handle']);
        $this->travel(50)->minutes();

        $this->assertNotNull(PackagePassword::get($copia), 'El avance debe renovar la contraseña');
    }

    public function test_el_estimado_cuenta_los_archivos_del_sistema_anterior(): void
    {
        Storage::disk('legacy_v1')->put('archivos/777001/lab-legacy.pdf', str_repeat('x', 3_000_000));
        Bus::fake();
        $this->pedirCopia($this->medicaA);
        $copia = $this->ultimaCopia($this->medicaA);
        app()->call([new StartFullRecordExportJob($copia->id), 'handle']);

        $this->assertGreaterThanOrEqual(3_000_000, $copia->fresh()->estimated_bytes);
    }

    public function test_una_copia_que_no_cabe_sale_por_partes(): void
    {
        $this->aligerarPacienteCompleto();
        // El paciente de B declara un archivo grande: juntos pasan del tope y se parten en dos bloques.
        DB::table('consultation_files')->insert(['consultation_id' => null, 'patient_id' => $this->pacienteB->id, 'file_path' => 'consultations/declarado.pdf',
            'file_name' => 'declarado.pdf', 'file_type' => 'application/pdf', 'file_size' => 150_000, 'created_at' => now(), 'updated_at' => now()]);
        config(['copia-completa.max_package_gb' => 240_000 / 1073741824]);

        $this->pedirCopia($this->adminA)->assertSessionHasNoErrors();
        $primera = $this->ultimaCopia($this->adminA);
        $this->assertSame(FullRecordExport::STATUS_READY, $primera->status, (string) $primera->error);
        $this->assertSame([1, 2], [$primera->part, $primera->parts_total]);
        $this->assertStringContainsString('parte-1-de-2', $primera->downloadName());

        $this->actingAs($this->adminA)->post(route('v2.copia-completa.store'), [
            'password' => self::CLAVE, 'password_confirmation' => self::CLAVE, 'consent' => true, 'parte' => 2,
        ])->assertSessionHasNoErrors();
        $segunda = $this->ultimaCopia($this->adminA);
        $this->assertSame(FullRecordExport::STATUS_READY, $segunda->status, (string) $segunda->error);
        $this->assertSame([2, 2], [$segunda->part, $segunda->parts_total]);

        $enLaPrimera = collect($this->indice($this->abrirZip($primera))['pacientes'])->pluck('nombre')->all();
        $enLaSegunda = collect($this->indice($this->abrirZip($segunda))['pacientes'])->pluck('nombre')->all();
        $this->assertSame([], array_intersect($enLaPrimera, $enLaSegunda), 'Un paciente salió en dos partes');
        $this->assertContains('Paciente Completo Ficticio', array_merge($enLaPrimera, $enLaSegunda));
        $this->assertContains('Paciente DeOtro Medico', array_merge($enLaPrimera, $enLaSegunda));

        // No hay parte 3: se rechaza al pedirla, sin armar nada.
        $antes = FullRecordExport::query()->count();
        $this->actingAs($this->adminA)->post(route('v2.copia-completa.store'), [
            'password' => self::CLAVE, 'password_confirmation' => self::CLAVE, 'consent' => true, 'parte' => 3,
        ])->assertSessionHasErrors('export');
        $this->assertSame($antes, FullRecordExport::query()->count());
    }

    public function test_la_parte_siguiente_empieza_despues_de_la_anterior_aunque_cambien_los_pesos(): void
    {
        $this->aligerarPacienteCompleto();
        // Ocho pacientes ligeros (~40 KB estimados cada uno) con un tope de ~216 KB por parte: partes de varios.
        for ($i = 0; $i < 8; $i++) {
            $this->pacienteCopia($this->orgA, $this->medicaA);
        }
        config(['copia-completa.max_package_gb' => 240_000 / 1073741824]);

        // Se piden partes hasta dar con una de varios pacientes que no sea la última.
        $anterior = null;
        for ($parte = 1; $parte <= 6; $parte++) {
            $this->actingAs($this->adminA)->post(route('v2.copia-completa.store'), [
                'password' => self::CLAVE, 'password_confirmation' => self::CLAVE, 'consent' => true, 'parte' => $parte,
            ])->assertSessionHasNoErrors();
            $anterior = $this->ultimaCopia($this->adminA);
            $this->assertSame(FullRecordExport::STATUS_READY, $anterior->status, (string) $anterior->error);
            if ($anterior->patients_total >= 2 && $anterior->part < $anterior->parts_total) {
                break;
            }
        }
        $this->assertGreaterThanOrEqual(2, $anterior->patients_total, 'Ninguna parte llevó varios pacientes');
        $this->assertLessThan($anterior->parts_total, $anterior->part);

        // Entre una parte y otra crece el primer paciente de la anterior: si las partes se recalcularan desde cero, el
        // corte se movería y la parte siguiente repetiría pacientes de la anterior.
        DB::table('consultation_files')->insert(['consultation_id' => null, 'patient_id' => (int) $anterior->part_first_patient_id, 'file_path' => 'consultations/nuevo.pdf',
            'file_name' => 'nuevo.pdf', 'file_type' => 'application/pdf', 'file_size' => 200_000, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->adminA)->post(route('v2.copia-completa.store'), [
            'password' => self::CLAVE, 'password_confirmation' => self::CLAVE, 'consent' => true, 'parte' => $anterior->part + 1,
        ])->assertSessionHasNoErrors();
        $siguiente = $this->ultimaCopia($this->adminA);
        $this->assertSame(FullRecordExport::STATUS_READY, $siguiente->status, (string) $siguiente->error);
        $this->assertSame($anterior->part + 1, $siguiente->part);
        $this->assertGreaterThan((int) $anterior->part_last_patient_id, (int) $siguiente->part_first_patient_id, 'La parte siguiente repitió pacientes');

        // Lleva exactamente a los pacientes que siguen a la anterior, hasta su propio corte.
        $entre = ExportScope::for($this->adminA)->patientsQuery()
            ->where('patients.id', '>', (int) $anterior->part_last_patient_id)
            ->where('patients.id', '<=', (int) $siguiente->part_last_patient_id)->count();
        $this->assertSame($entre, $siguiente->patients_total, 'Entre las dos partes falta o sobra un paciente');
    }

    public function test_la_parte_2_sin_la_parte_1_se_rechaza(): void
    {
        $this->actingAs($this->medicaA)->post(route('v2.copia-completa.store'), [
            'password' => self::CLAVE, 'password_confirmation' => self::CLAVE, 'consent' => true, 'parte' => 2,
        ])->assertSessionHasErrors('export');
        $this->assertSame(0, FullRecordExport::query()->where('user_id', $this->medicaA->id)->count());
    }

    public function test_el_plazo_se_revisa_por_paciente_y_el_bloque_sigue_en_el_siguiente_trabajo(): void
    {
        // Plazo vencido desde el primer paciente: cada trabajo escribe uno solo aunque el bloque sea de 25.
        config(['copia-completa.batch_seconds' => 0, 'copia-completa.batch_patients' => 500, 'copia-completa.chunk_patients' => 25]);
        Bus::fake();
        $this->pedirCopia($this->adminA)->assertSessionHasNoErrors();
        $copia = $this->ultimaCopia($this->adminA);
        app()->call([new StartFullRecordExportJob($copia->id), 'handle']);
        $total = $copia->fresh()->patients_total;
        $this->assertGreaterThanOrEqual(2, $total);

        app()->call([new WriteFullRecordExportBatchJob($copia->id), 'handle']);
        $this->assertSame(1, $copia->fresh()->patients_done, 'El bloque no se detuvo al vencer el plazo');
        Bus::assertDispatched(WriteFullRecordExportBatchJob::class);

        for ($i = 1; $i < $total; $i++) {
            app()->call([new WriteFullRecordExportBatchJob($copia->id), 'handle']);
        }
        $copia->refresh();
        $this->assertSame($total, $copia->patients_done);
        $carpetas = glob($copia->workDir().'/staging/pacientes/*', GLOB_ONLYDIR);
        $this->assertCount($total, $carpetas, 'Se saltó o se repitió un paciente al partir el bloque');
    }

    public function test_el_estimado_cuenta_pdf_emitidos_e_imagenes(): void
    {
        Bus::fake();
        $estimado = function (): int {
            $this->pedirCopia($this->medicaA)->assertSessionHasNoErrors();
            $copia = $this->ultimaCopia($this->medicaA);
            app()->call([new StartFullRecordExportJob($copia->id), 'handle']);
            $copia->refresh();
            $copia->forceFill(['status' => FullRecordExport::STATUS_FAILED])->save(); // deja pedir la siguiente

            return (int) $copia->estimated_bytes;
        };

        $con = $estimado();
        // El paciente completo trae un documento emitido, una imagen de consulta (además de una del sistema anterior) y foto.
        DB::table('issued_documents')->where('patient_id', $this->pacienteA->id)->delete();
        DB::table('consultation_images')->where('path', 'not like', 'legacy/%')->delete();
        DB::table('patients')->where('id', $this->pacienteA->id)->update(['profile_photo_path' => null]);
        $sin = $estimado();

        $this->assertSame(StartFullRecordExportJob::BYTES_PER_ISSUED_PDF + 2 * StartFullRecordExportJob::BYTES_PER_IMAGE, $con - $sin);
    }

    public function test_sin_espacio_libre_a_media_escritura_falla_y_borra_lo_escrito(): void
    {
        config(['copia-completa.batch_patients' => 1, 'copia-completa.chunk_patients' => 1]);
        Bus::fake();
        $this->pedirCopia($this->adminA)->assertSessionHasNoErrors();
        $copia = $this->ultimaCopia($this->adminA);
        app()->call([new StartFullRecordExportJob($copia->id), 'handle']);
        app()->call([new WriteFullRecordExportBatchJob($copia->id), 'handle']);
        $this->assertSame(1, $copia->fresh()->patients_done);

        // Ya no queda la reserva libre (se exige más de lo que tiene cualquier disco).
        config(['copia-completa.min_free_gb' => 1_000_000_000]);
        app()->call([new WriteFullRecordExportBatchJob($copia->id), 'handle']);

        $copia->refresh();
        $this->assertSame(FullRecordExport::STATUS_FAILED, $copia->status);
        $this->assertStringContainsString('espacio libre', (string) $copia->error);
        $this->assertSame(1, $copia->patients_done);
        $this->assertDirectoryDoesNotExist($copia->workDir());
    }

    /** Sin su PDF emitido, su imagen de consulta y su foto, el paciente completo cabe en los topes chicos de estas pruebas. */
    private function aligerarPacienteCompleto(): void
    {
        DB::table('issued_documents')->where('patient_id', $this->pacienteA->id)->delete();
        DB::table('consultation_images')->where('path', 'not like', 'legacy/%')->delete();
        DB::table('patients')->where('id', $this->pacienteA->id)->update(['profile_photo_path' => null]);
    }
}

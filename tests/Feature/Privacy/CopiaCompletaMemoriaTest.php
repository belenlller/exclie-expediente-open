<?php

namespace Tests\Feature\Privacy;

use App\Models\FullRecordExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Un paciente con muchos archivos no agota la memoria: 1,500 adjuntos chicos y 3 de 40 MB (120 MB) pasan por la
 * copia sin que PHP cargue ninguno completo. Si el código leyera los archivos a memoria, el pico subiría por encima de
 * los 120 MB; el tope de la prueba es 64 MB. (La memoria propia de libzip no la ve PHP; se midió aparte con el
 * proceso completo, ver informe.) Datos ficticios.
 */
class CopiaCompletaMemoriaTest extends TestCase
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

    public function test_un_paciente_con_muchos_archivos_no_agota_la_memoria(): void
    {
        $disco = Storage::disk('public');
        $filas = [];
        for ($i = 1; $i <= 1500; $i++) {
            $ruta = sprintf('consultations/muchos/%04d.txt', $i);
            $disco->put($ruta, str_repeat("renglon ficticio {$i}\n", 60));
            $filas[] = ['consultation_id' => $this->consultaA->id, 'patient_id' => $this->pacienteA->id, 'file_path' => $ruta,
                'file_name' => "adjunto-{$i}.txt", 'file_type' => 'text/plain', 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($filas, 500) as $lote) {
            DB::table('consultation_files')->insert($lote);
        }
        $bloque = str_repeat(random_bytes(1024 * 1024), 1);
        for ($i = 1; $i <= 3; $i++) {
            $ruta = "consultations/grandes/estudio-{$i}.bin";
            $abs = $disco->path($ruta);
            @mkdir(dirname($abs), 0700, true);
            $h = fopen($abs, 'wb');
            for ($mb = 0; $mb < 40; $mb++) {
                fwrite($h, $bloque);
            }
            fclose($h);
            DB::table('consultation_files')->insert(['consultation_id' => $this->consultaA->id, 'patient_id' => $this->pacienteA->id, 'file_path' => $ruta,
                'file_name' => "estudio-{$i}.bin", 'file_type' => 'application/octet-stream', 'created_at' => now(), 'updated_at' => now()]);
        }
        unset($bloque, $filas);

        gc_collect_cycles();
        $antes = memory_get_usage(true);
        memory_reset_peak_usage();

        $this->pedirCopia($this->medicaA)->assertSessionHasNoErrors();

        $pico = memory_get_peak_usage(true) - $antes;
        $copia = $this->ultimaCopia($this->medicaA);
        $this->assertSame(FullRecordExport::STATUS_READY, $copia->status, (string) $copia->error);
        $this->assertLessThan(64 * 1024 * 1024, $pico, sprintf('Pico de memoria de PHP durante la copia: %.1f MB', $pico / 1048576));

        $zip = $this->abrirZip($copia);
        $e = $this->expedienteDe($zip, $this->pacienteA);
        $adjuntos = collect($e['archivos_de_consulta']);
        $this->assertSame(1500 + 3 + 3, $adjuntos->count());
        $grande = $adjuntos->firstWhere('file_name', 'estudio-2.bin')['archivo'];
        $this->assertTrue($grande['disponible']);
        $this->assertSame(40 * 1024 * 1024, $grande['bytes']);
        $this->assertSame(40 * 1024 * 1024, $zip->statName($grande['ruta'])['size']);
        $this->assertGreaterThan(120 * 1024 * 1024, $copia->bytes_total);
    }
}

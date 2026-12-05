<?php

namespace Tests\Feature\Datos;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** exclie:datos:limpiar-legacy — datos ficticios. */
class LimpiarLegacyTest extends TestCase
{
    use DatosFixtures;
    use RefreshDatabase;

    public function test_ensayo_no_escribe_y_reporta(): void
    {
        $p = $this->patient(['legacy_id' => 1, 'blood_type' => 'Desco', 'birth_date' => '1969-12-31']);
        $c = $this->consultation($p, ['weight_kg' => 0, 'oxygen_saturation' => 37, 'pulse' => 72]);

        $dir = $this->outDir();
        $this->artisan('exclie:datos:limpiar-legacy', ['--dir' => $dir])->assertSuccessful();

        $this->assertSame('Desco', DB::table('patients')->where('id', $p)->value('blood_type'));
        $this->assertSame('1969-12-31', DB::table('patients')->where('id', $p)->value('birth_date'));
        $this->assertEquals(0, DB::table('consultations')->where('id', $c)->value('weight_kg'));
        $this->assertFileDoesNotExist("$dir/respaldo.jsonl");

        $r = json_decode(file_get_contents("$dir/reporte.json"), true);
        $this->assertSame('ENSAYO', $r['modo']);
        $this->assertSame(1, $r['vitales']['weight_kg']['cero']);
        $this->assertSame(1, $r['vitales']['oxygen_saturation']['fuera_de_rango']);
        $this->assertSame(1, $r['sangre']['a_null']['Desco']);
        $this->assertSame(1, $r['nacimiento']['a_null']['1969-12-31_importados']);
    }

    public function test_apply_limpia_respalda_y_es_idempotente(): void
    {
        $legacy = $this->patient(['legacy_id' => 1, 'blood_type' => 'Desco', 'birth_date' => '1969-12-31']);
        $nativo = $this->patient(['legacy_id' => null, 'blood_type' => 'O+', 'birth_date' => '1969-12-31']);
        $futuro = $this->patient(['legacy_id' => 2, 'created_at' => now()->addYear()]);
        $c = $this->consultation($legacy, ['weight_kg' => 0, 'height_m' => 1.60, 'bp_systolic' => 10, 'pulse' => 72, 'oxygen_saturation' => 37]);
        $ok = $this->consultation($legacy, ['weight_kg' => 65.5, 'pulse' => 80]);
        $borrada = $this->consultation($legacy, ['deleted_at' => now()]);

        $dir = $this->outDir();
        $this->artisan('exclie:datos:limpiar-legacy', ['--apply' => true, '--dir' => $dir])->assertSuccessful();

        $row = DB::table('consultations')->where('id', $c)->first();
        $this->assertNull($row->weight_kg);
        $this->assertNull($row->bp_systolic);
        $this->assertNull($row->oxygen_saturation);
        $this->assertEquals(1.60, $row->height_m);
        $this->assertEquals(72, $row->pulse);
        $this->assertEquals(65.5, DB::table('consultations')->where('id', $ok)->value('weight_kg'));

        $this->assertNull(DB::table('patients')->where('id', $legacy)->value('blood_type'));
        $this->assertNull(DB::table('patients')->where('id', $legacy)->value('birth_date'));
        // Nativo: 1969-12-31 no se toca (puede ser real); tipo de sangre válido intacto.
        $this->assertSame('1969-12-31', DB::table('patients')->where('id', $nativo)->value('birth_date'));
        $this->assertSame('O+', DB::table('patients')->where('id', $nativo)->value('blood_type'));
        // La consulta borrada sin motivo NO se modifica.
        $this->assertNull(DB::table('consultations')->where('id', $borrada)->value('deleted_reason'));

        // Respaldo: id + columna + valor anterior, nada más.
        $lines = array_map(fn ($l) => json_decode($l, true), file("$dir/respaldo.jsonl", FILE_IGNORE_NEW_LINES));
        $this->assertContains(['t' => 'consultations', 'id' => $c, 'c' => 'weight_kg', 'v' => '0.00'], $lines);
        $this->assertContains(['t' => 'patients', 'id' => $legacy, 'c' => 'blood_type', 'v' => 'Desco'], $lines);
        $this->assertContains(['t' => 'patients', 'id' => $legacy, 'c' => 'birth_date', 'v' => '1969-12-31'], $lines);
        foreach ($lines as $l) {
            $this->assertSame(['t', 'id', 'c', 'v'], array_keys($l));
        }

        $r = json_decode(file_get_contents("$dir/reporte.json"), true);
        $this->assertSame([$futuro], $r['solo_reporte']['pacientes_created_at_futuro']);
        $this->assertSame(1, $r['solo_reporte']['consultas_borradas_sin_motivo']);
        $this->assertTrue(DB::table('audit_logs')->where('action', 'data_fix.limpiar_legacy')->exists());

        // Segunda corrida: nada que cambiar.
        $dir2 = $this->outDir();
        $this->artisan('exclie:datos:limpiar-legacy', ['--apply' => true, '--dir' => $dir2])->assertSuccessful();
        $r2 = json_decode(file_get_contents("$dir2/reporte.json"), true);
        $this->assertSame(0, array_sum(array_map('array_sum', $r2['vitales'])));
        $this->assertSame(0, $r2['sangre']['a_null']['Desco']);
        $this->assertSame(0, $r2['nacimiento']['a_null']['1969-12-31_importados']);
        $this->assertFileDoesNotExist("$dir2/respaldo.jsonl");
    }
}

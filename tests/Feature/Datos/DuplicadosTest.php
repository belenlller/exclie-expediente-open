<?php

namespace Tests\Feature\Datos;

use App\Domain\Identity\Services\PatientDuplicateDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Detección de duplicados: aviso en el alta V2 y reporte. Datos ficticios. */
class DuplicadosTest extends TestCase
{
    use DatosFixtures;
    use RefreshDatabase;

    public function test_normalizacion(): void
    {
        $this->assertSame('JOSE MARIA PENA', PatientDuplicateDetector::normalize("  José  maría\tPeña. "));
        $this->assertNull(PatientDuplicateDetector::usableBirthDate('1969-12-31'));
        $this->assertNull(PatientDuplicateDetector::usableBirthDate(null));
        $this->assertNull(PatientDuplicateDetector::usableBirthDate(now()->addYear()->toDateString()));
        $this->assertSame('1980-05-02', PatientDuplicateDetector::usableBirthDate('1980-05-02'));
    }

    public function test_aviso_en_el_alta_respeta_visibilidad(): void
    {
        $mio = $this->patient(['first_name' => 'José María', 'paternal_last_name' => 'Peña', 'maternal_last_name' => 'López', 'birth_date' => '1980-05-02']);
        $this->link($mio, $this->doctorUser->id);
        [$otroMedico] = $this->makeDoctor();
        $ajeno = $this->patient(['first_name' => 'JOSE MARIA', 'paternal_last_name' => 'PENA', 'maternal_last_name' => 'LOPEZ', 'birth_date' => '1980-05-02', 'created_by_user_id' => $otroMedico->id]);
        $this->link($ajeno, $otroMedico->id);
        // Fecha distinta y fecha basura: no son duplicado.
        $this->patient(['first_name' => 'JOSE MARIA', 'paternal_last_name' => 'PENA', 'maternal_last_name' => 'LOPEZ', 'birth_date' => '1981-05-02']);

        $res = $this->actingAs($this->doctorUser)->postJson(route('v2.patients.check-duplicates'), [
            'first_name' => 'jose maria', 'paternal_last_name' => 'PEÑA', 'maternal_last_name' => 'lópez', 'birth_date' => '1980-05-02',
        ])->assertOk()->json();

        $this->assertCount(1, $res['visibles']);
        $this->assertSame($mio, $res['visibles'][0]['id']);
        $this->assertSame('nombre_fecha', $res['visibles'][0]['coincide_por']);
        $this->assertSame(1, $res['ocultos']);
        $this->assertStringNotContainsString((string) $ajeno, json_encode(array_column($res['visibles'], 'id')));

        // Fecha basura: no hay aviso aunque el nombre coincida.
        $this->patient(['first_name' => 'LUIS', 'paternal_last_name' => 'RAMOS', 'birth_date' => '1969-12-31']);
        $this->actingAs($this->doctorUser)->postJson(route('v2.patients.check-duplicates'), [
            'first_name' => 'Luis', 'paternal_last_name' => 'Ramos', 'birth_date' => '1969-12-31',
        ])->assertOk()->assertExactJson(['visibles' => [], 'ocultos' => 0]);
    }

    public function test_aviso_por_curp(): void
    {
        $p = $this->patient(['first_name' => 'ANA', 'paternal_last_name' => 'RUIZ', 'curp' => 'RUAA800502MCHZNN09']);
        $this->link($p, $this->doctorUser->id);

        $res = $this->actingAs($this->doctorUser)->postJson(route('v2.patients.check-duplicates'), [
            'first_name' => 'Anita', 'paternal_last_name' => 'Ruiz', 'curp' => 'ruaa800502mchznn09',
        ])->assertOk()->json();
        $this->assertSame('curp', $res['visibles'][0]['coincide_por']);
    }

    public function test_reporte_de_grupos_solo_ids_y_sin_fechas_basura(): void
    {
        $a = $this->patient(['legacy_id' => 10, 'first_name' => 'Ana', 'paternal_last_name' => 'Pérez', 'birth_date' => '1990-01-01']);
        $b = $this->patient(['first_name' => 'ANA', 'paternal_last_name' => 'PEREZ', 'birth_date' => '1990-01-01']);
        $this->patient(['legacy_id' => 11, 'first_name' => 'X', 'paternal_last_name' => 'Y', 'birth_date' => '1969-12-31']);
        $this->patient(['legacy_id' => 12, 'first_name' => 'X', 'paternal_last_name' => 'Y', 'birth_date' => '1969-12-31']);

        $dir = $this->outDir();
        $this->artisan('exclie:datos:duplicados', ['--org' => $this->org->id, '--dir' => $dir])->assertSuccessful();
        $raw = file_get_contents("$dir/reporte.json");
        $r = json_decode($raw, true)['organizaciones'][$this->org->id];

        $this->assertSame(1, $r['grupos']);
        $this->assertSame([$a, $b], $r['detalle'][0]['ids']);
        $this->assertSame(1, $r['grupos_mixtos_nativo_legacy']);
        $this->assertSame(2, $r['excluidos_por_fecha_basura']);
        $this->assertStringNotContainsStringIgnoringCase('PEREZ', $raw);
    }
}

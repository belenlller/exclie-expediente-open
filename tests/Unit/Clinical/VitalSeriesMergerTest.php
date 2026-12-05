<?php

namespace Tests\Unit\Clinical;

use App\Domain\Clinical\Services\VitalSeriesMerger;
use App\Models\Consultation;
use App\Models\PatientAnthropometric;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Reglas de VitalSeriesMerger (consultas + patient_anthropometrics). Sin base de datos; datos ficticios.
 */
class VitalSeriesMergerTest extends TestCase
{
    private function anthro(string $when, array $attrs): PatientAnthropometric
    {
        return (new PatientAnthropometric)->forceFill(['recorded_at' => Carbon::parse($when)] + $attrs);
    }

    private function consult(string $when, array $attrs = []): Consultation
    {
        return (new Consultation)->forceFill(['consulted_at' => Carbon::parse($when)] + $attrs);
    }

    public function test_solo_antropometria_hace_la_serie_de_peso_y_deriva_el_imc(): void
    {
        $s = (new VitalSeriesMerger)->merge([], [
            $this->anthro('2026-06-10 09:00', ['weight_kg' => 90, 'bmi' => 27.8]),
            $this->anthro('2026-01-10 09:00', ['weight_kg' => 100, 'height_cm' => 180]),
            $this->anthro('2026-03-10 09:00', ['weight_kg' => 95]),
        ]);

        $this->assertSame(['2026-01-10', '2026-03-10', '2026-06-10'], array_column($s['weight'], 'date'));
        $this->assertSame([100.0, 95.0, 90.0], array_column($s['weight'], 'value'));
        $this->assertSame('antropometria', $s['weight'][0]['source']);
        $this->assertSame(1.8, VitalSeriesMerger::latest($s['height'])['value']);

        // IMC: el registrado manda; donde falta se calcula con la talla y se marca derived.
        $bmi = array_column($s['bmi'], null, 'date');
        $this->assertSame(27.8, $bmi['2026-06-10']['value']);
        $this->assertArrayNotHasKey('derived', $bmi['2026-06-10']);
        $this->assertSame(29.3, $bmi['2026-03-10']['value']);
        $this->assertTrue($bmi['2026-03-10']['derived']);
    }

    public function test_el_mismo_dia_gana_la_consulta_pero_un_nulo_no_borra_la_antropometria(): void
    {
        $s = (new VitalSeriesMerger)->merge(
            [
                $this->consult('2026-04-01 17:30', ['weight_kg' => 85.5, 'bp_systolic' => 120, 'bp_diastolic' => 80]),
                $this->consult('2026-05-01 10:00', ['weight_kg' => null, 'pulse' => 70]),
            ],
            [
                $this->anthro('2026-04-01 09:00', ['weight_kg' => 86.0, 'waist_cm' => 96]),
                $this->anthro('2026-05-01 09:00', ['weight_kg' => 84.0]),
            ],
        );

        $weight = array_column($s['weight'], null, 'date');
        $this->assertCount(2, $s['weight'], 'un punto por fecha, sin duplicar');
        $this->assertSame(85.5, $weight['2026-04-01']['value']);
        $this->assertSame('consulta', $weight['2026-04-01']['source']);
        $this->assertSame(84.0, $weight['2026-05-01']['value']);
        $this->assertSame('antropometria', $weight['2026-05-01']['source']);
        $this->assertSame(96.0, $s['waist'][0]['value']);
        $this->assertSame(['date' => '2026-04-01', 'value' => 120.0, 'value2' => 80.0, 'source' => 'consulta'], $s['bp'][0]);
        $this->assertSame(84.0, VitalSeriesMerger::latest($s['weight'])['value']);
    }

    public function test_valores_vacios_o_no_positivos_se_ignoran_y_se_respeta_el_limite(): void
    {
        $anthro = [];
        for ($i = 1; $i <= 70; $i++) {
            $anthro[] = $this->anthro(sprintf('2026-01-01 08:00 +%d days', $i), ['weight_kg' => 60 + $i / 10]);
        }
        $anthro[] = $this->anthro('2027-01-01 08:00', ['weight_kg' => 0, 'height_cm' => '']);

        $s = (new VitalSeriesMerger)->merge([], $anthro, 60);

        $this->assertCount(60, $s['weight']);
        $this->assertSame(67.0, VitalSeriesMerger::latest($s['weight'])['value'], 'el 0 no entra y el recorte deja lo más reciente');
        $this->assertSame([], $s['height']);
        $this->assertNull(VitalSeriesMerger::latest($s['height']));
    }
}

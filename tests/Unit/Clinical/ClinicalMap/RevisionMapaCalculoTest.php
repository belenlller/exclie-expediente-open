<?php

namespace Tests\Unit\Clinical\ClinicalMap;

use App\Domain\Clinical\Services\ClinicalMap\ClinicalMapBuilder;
use App\Domain\Clinical\Services\ClinicalMap\MedicationNameNormalizer;
use App\Domain\Clinical\Services\ClinicalMap\PrescriptionDurationParser;
use App\Domain\Clinical\Services\ClinicalMap\ReferenceRangeFlag;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationPrescription;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Casos de la revisión independiente del mapa clínico (28-nov-2026, `revisiones/mapa-clinico.md`), convertidos en
 * pruebas del comportamiento correcto: B-1 (firme), B-2 (tramos), B-3 (decimales), N-2 (mismo día y otra línea de
 * atención), N-3 (cambio de dosis), N-4 (rangos compuestos), duraciones y fechas. Datos ficticios, sin base de datos.
 */
class RevisionMapaCalculoTest extends TestCase
{
    private int $seq = 0;

    /** @param list<array{0:string,1?:?string,2?:?string}> $rx [medicamento, duración, dosis] */
    private function consulta(string $when, array $dx = [], array $rx = [], array $attrs = []): Consultation
    {
        $c = (new Consultation)->forceFill($attrs + ['id' => ++$this->seq, 'consulted_at' => Carbon::parse($when), 'visit_kind' => 'SUBSECUENTE']);
        $c->setRelation('diagnoses', new Collection(array_map(
            fn ($d) => (new ConsultationDiagnosis)->forceFill(['code_system' => $d[0], 'code' => $d[1], 'description' => $d[2]]),
            $dx
        )));
        $c->setRelation('prescriptions', new Collection(array_map(
            fn ($r) => (new ConsultationPrescription)->forceFill(['medication' => $r[0], 'duration' => $r[1] ?? null, 'dosage' => $r[2] ?? '1 tab', 'frequency' => 'c/24 h']),
            $rx
        )));
        $c->setRelation('studyOrders', new Collection);
        $c->setRelation('orders', new Collection);
        $c->setRelation('doctor', null);

        return $c;
    }

    private function armar(array $consultas, array $resultados = []): array
    {
        return (new ClinicalMapBuilder)->build($consultas, $resultados, [], [], [], '2026-11-28', 'America/Chihuahua', false);
    }

    private function fila(array $rows, string $key): array
    {
        foreach ($rows as $r) {
            if ($r['key'] === $key) {
                return $r;
            }
        }
        $this->fail("No hay renglón {$key}: ".implode(', ', array_column($rows, 'key')));
    }

    private function enlace(array $m, string $from, string $to): array
    {
        $l = collect($m['links'])->first(fn ($l) => $l['from'] === $from && $l['to'] === $to);
        $this->assertNotNull($l, "{$from} > {$to}");

        return $l;
    }

    // ── B-2. Tramos ──────────────────────────────────────────────────────

    /** «Uso continuo» después de un tramo de 30 días: el tramo termina donde dice su receta y la otra queda como marca. */
    public function test_uso_continuo_tras_un_tramo_queda_como_marca_y_no_cierra_el_tramo(): void
    {
        $b = new ClinicalMapBuilder;
        $m = $this->armar([
            $this->consulta('2026-01-01 10:00', rx: [['Metformina 850 mg', '30 días']]),
            $this->consulta('2026-02-05 10:00', rx: [['Metformina 850 mg', 'Uso continuo']]),
        ]);

        $this->assertSame([
            ['start' => '2026-01-01', 'end' => '2026-01-30', 'kind' => 'duration', 'visits' => [1]],
            ['start' => '2026-02-05', 'end' => '2026-02-05', 'kind' => 'mark', 'visits' => [2]],
        ], $this->fila($m['treatment'], 'tx:metformina 850 mg')['segments']);
        $this->assertSame(
            ['2026-01-01 a 2026-01-30 (duración escrita)', '2026-02-05 (duración sin leer)'],
            $b->summarize($m)['medicamentos'][0]['tramos']
        );
    }

    /** Receta sin duración legible dentro de un tramo: sigue siendo su marca y el tramo no cambia. */
    public function test_marca_dentro_del_tramo_no_se_pierde(): void
    {
        $m = $this->armar([
            $this->consulta('2026-01-01 10:00', rx: [['Losartán 50 mg', '30 días']]),
            $this->consulta('2026-01-20 10:00', rx: [['Losartán 50 mg', 'Uso continuo']]),
        ]);
        $this->assertSame([
            ['start' => '2026-01-01', 'end' => '2026-01-30', 'kind' => 'duration', 'visits' => [1]],
            ['start' => '2026-01-20', 'end' => '2026-01-20', 'kind' => 'mark', 'visits' => [2]],
        ], $this->fila($m['treatment'], 'tx:losartan 50 mg')['segments']);
    }

    /** Dos tramos con hasta 7 días sin cobertura se unen y el segmento dice cuántas recetas lleva; con 8, no. */
    public function test_tramos_con_hueco_corto_se_unen_y_lo_dicen(): void
    {
        $m = $this->armar([
            $this->consulta('2026-01-01 10:00', rx: [['Losartán 50 mg', '30 días']]), // último día: 30 ene
            $this->consulta('2026-02-07 10:00', rx: [['Losartán 50 mg', '30 días']]), // 31 ene a 6 feb sin cobertura: 7 días
        ]);
        $this->assertSame([['start' => '2026-01-01', 'end' => '2026-03-08', 'kind' => 'duration', 'visits' => [1, 2]]],
            $this->fila($m['treatment'], 'tx:losartan 50 mg')['segments']);
        $this->assertSame(['2026-01-01 a 2026-03-08 (duración escrita de 2 recetas unidas)'], (new ClinicalMapBuilder)->summarize($m)['medicamentos'][0]['tramos']);

        $m2 = $this->armar([
            $this->consulta('2026-01-01 10:00', rx: [['Losartán 50 mg', '30 días']]),
            $this->consulta('2026-02-08 10:00', rx: [['Losartán 50 mg', '30 días']]), // 8 días sin cobertura
        ]);
        $this->assertCount(2, $this->fila($m2['treatment'], 'tx:losartan 50 mg')['segments']);
    }

    // ── B-3. Agrupación de medicamentos ──────────────────────────────────

    /** «.5 mg» y «,5 mg» son 0.5 mg: no se juntan con 5 mg. */
    public function test_decimal_sin_cero_inicial_no_junta_dosis_distintas(): void
    {
        $n = new MedicationNameNormalizer;
        $this->assertSame('clonazepam 0.5 mg', $n->key('Clonazepam .5 mg'));
        $this->assertSame('clonazepam 0.5 mg', $n->key('Clonazepam ,5 mg'));
        $this->assertSame($n->key('Clonazepam 0.5 mg'), $n->key('Clonazepam .5 mg'));
        $this->assertNotSame($n->key('Clonazepam 5 mg'), $n->key('Clonazepam .5 mg'));
        $this->assertNotSame($n->key('Clorhexidina 12%'), $n->key('Clorhexidina .12%'));

        $m = $this->armar([
            $this->consulta('2026-03-01 10:00', rx: [['Clonazepam .5 mg', 'Uso continuo']]),
            $this->consulta('2026-04-01 10:00', rx: [['Clonazepam 5 mg', 'Uso continuo']]),
        ]);
        $this->assertCount(2, $m['treatment']);
        $c = $m['visits'][1]['changes'];
        $this->assertSame([], $c['rx_same']);
        $this->assertSame(['tx:clonazepam 5 mg'], $c['rx_new']);
        $this->assertSame(['tx:clonazepam 0.5 mg'], $c['rx_gone']);
    }

    /** Lo mismo escrito con otro orden o sin unidad queda en renglones distintos (separa de más, no junta de más). */
    public function test_separa_el_mismo_farmaco_escrito_distinto(): void
    {
        $n = new MedicationNameNormalizer;
        $this->assertNotSame($n->key('Metformina 850 mg'), $n->key('Metformina 850'));
        $this->assertNotSame($n->key('Metformina 850 mg'), $n->key('850 mg de metformina'));
        $this->assertNotSame($n->key('Metformina 850 mg'), $n->key('Metformina 0.85 g'));
        $this->assertNotSame($n->key('Insulina glargina 100 UI/ml'), $n->key('Insulina lispro 100 UI/ml'));
    }

    // ── N-3. Cambio de dosis o frecuencia en sus campos ───────────────────

    public function test_cambio_de_dosis_en_el_campo_dosis_se_dice(): void
    {
        $m = $this->armar([
            $this->consulta('2026-03-01 10:00', rx: [['Losartán', 'Uso continuo', '50 mg']]),
            $this->consulta('2026-04-01 10:00', rx: [['Losartán', 'Uso continuo', '100 mg']]),
            $this->consulta('2026-05-01 10:00', rx: [['Losartán', 'Uso continuo', '100 mg']]),
        ]);
        $this->assertCount(1, $m['treatment']);
        $c = $m['visits'][1]['changes'];
        $this->assertSame([['key' => 'tx:losartan', 'before' => '50 mg · c/24 h', 'after' => '100 mg · c/24 h']], $c['rx_changed']);
        $this->assertSame([], $c['rx_same']);
        $this->assertSame([], $c['rx_new']);
        $this->assertSame([], $c['rx_gone']);
        // Sin cambio, «sigue igual».
        $this->assertSame(['tx:losartan'], $m['visits'][2]['changes']['rx_same']);
        $this->assertSame([], $m['visits'][2]['changes']['rx_changed']);
    }

    // ── Duraciones ───────────────────────────────────────────────────────

    public function test_duraciones_ambiguas_no_dibujan_tramo(): void
    {
        $p = new PrescriptionDurationParser;
        foreach (['c/8h por 5 días', '5 días c/8h', 'Uso continuo', 'Según indicación', 'Dosis única', '1.5 días', '1 mes y medio', 'por 7-10 días', 'veintiún días', 'indefinido', '7 dosis'] as $t) {
            $this->assertNull($p->parse($t), $t);
        }
        $this->assertSame(30, $p->parse('1 mes')['days']);
        $this->assertSame(14, $p->parse('dos semanas')['days']);
        // «7 días» que empieza el 1: el último día es el 7 (fin inclusivo).
        $this->assertSame('2026-01-07', $p->endDate('2026-01-01', $p->parse('7 días')));
    }

    // ── N-2. Qué cambió: por día y contra la misma línea de atención ──────

    /** Dos consultas el mismo día: la segunda no dice que lo de la primera «ya no está», y la siguiente no dice «vuelve». */
    public function test_dos_consultas_el_mismo_dia_no_sugieren_suspension(): void
    {
        $m = $this->armar([
            $this->consulta('2026-05-10 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial']], rx: [['Losartán 50 mg', 'Uso continuo']]),
            $this->consulta('2026-05-10 10:30', dx: [['icd10', 'L30.9', 'Dermatitis']], rx: [['Hidrocortisona crema 1%', '7 días']]),
            $this->consulta('2026-06-10 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial']], rx: [['Losartán 50 mg', 'Uso continuo']]),
        ]);
        [$v1, $v2, $v3] = $m['visits'];
        $this->assertSame($v1['date'], $v2['date']);
        $this->assertSame([], $v2['changes']['rx_gone']);
        $this->assertNull($v2['changes']['previous_rx_visit_id']);
        $this->assertSame(['tx:hidrocortisona crema 1 %'], $v2['changes']['rx_new']);
        // La tercera se compara con todo lo del 10 de mayo: el losartán sigue; nada «vuelve».
        $this->assertSame(['tx:losartan 50 mg'], $v3['changes']['rx_same']);
        $this->assertSame([], $v3['changes']['rx_back']);
        $this->assertSame('2026-05-10', $v3['changes']['previous_rx_date']);
    }

    /** Otro médico u otra especialidad en otro día: su receta no hace que lo del médico de cabecera «ya no esté». */
    public function test_otra_linea_de_atencion_no_sugiere_suspension(): void
    {
        $m = $this->armar([
            $this->consulta('2026-05-10 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial']], rx: [['Losartán 50 mg', 'Uso continuo']], attrs: ['doctor_id' => 7]),
            $this->consulta('2026-05-20 10:00', dx: [['icd10', 'L30.9', 'Dermatitis']], rx: [['Hidrocortisona crema 1%', '7 días']], attrs: ['doctor_id' => 8]),
            $this->consulta('2026-05-25 10:00', dx: [['icd10', 'N76.0', 'Vaginitis']], rx: [['Losartán 50 mg', 'Uso continuo']], attrs: ['doctor_id' => 7, 'specialty_code' => 'gyn']),
            $this->consulta('2026-06-10 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial']], rx: [['Losartán 50 mg', 'Uso continuo']], attrs: ['doctor_id' => 7]),
        ]);
        [, $v2, $v3, $v4] = $m['visits'];
        $this->assertSame([], $v2['changes']['rx_gone']);
        $this->assertSame([], $v2['changes']['rx_back']);
        // Misma médica pero en ginecología: primera receta de esa línea; el losartán «ya se había recetado».
        $this->assertSame(['tx:losartan 50 mg'], $v3['changes']['rx_seen']);
        $this->assertSame(' (Ginecológica)', substr($v3['title'], -strlen(' (Ginecológica)')));
        $this->assertSame(['tx:losartan 50 mg'], $v4['changes']['rx_same']);
        $this->assertSame([], $v4['changes']['rx_back']);
        $this->assertSame('2026-05-10', $v4['changes']['previous_rx_date']);
    }

    // ── B-1. Firmeza de las relaciones ────────────────────────────────────

    /** Una consulta aislada con un solo diagnóstico no vuelve firme una relación que siempre fue dudosa. */
    public function test_una_consulta_aislada_no_vuelve_firme_la_relacion(): void
    {
        $cs = [];
        for ($i = 1; $i <= 6; $i++) {
            $cs[] = $this->consulta(sprintf('2026-0%d-05 10:00', $i), dx: [['icd10', 'E11.9', 'Diabetes tipo 2'], ['icd10', 'I10', 'Hipertensión arterial']], rx: [['Metformina 850 mg', 'Uso continuo'], ['Losartán 50 mg', 'Uso continuo']]);
        }
        $cs[] = $this->consulta('2026-07-05 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial']], rx: [['Metformina 850 mg', 'Uso continuo'], ['Losartán 50 mg', 'Uso continuo']]);
        $m = $this->armar($cs);

        $l = $this->enlace($m, 'dx:icd10:I10', 'tx:metformina 850 mg');
        $this->assertSame('doubtful', $l['strength']);
        $this->assertSame(1, $l['firm_visits']);
        $this->assertSame(6, $l['doubtful_visits']);
        $this->assertSame('doubtful', $this->enlace($m, 'dx:icd10:E11.9', 'tx:metformina 850 mg')['strength']);
        // Ninguna relación queda firme con esa historia.
        $this->assertSame([], array_values(array_filter($m['links'], fn ($l) => $l['strength'] === 'firm')));
    }

    /** Firme solo con al menos dos consultas de diagnóstico único y que sean la mayoría de las que los anotan juntos. */
    public function test_regla_de_firmeza(): void
    {
        $this->assertSame('doubtful', ClinicalMapBuilder::strength(1, 0));
        $this->assertSame('firm', ClinicalMapBuilder::strength(2, 0));
        $this->assertSame('firm', ClinicalMapBuilder::strength(3, 2));
        $this->assertSame('doubtful', ClinicalMapBuilder::strength(3, 3));
        $this->assertSame('doubtful', ClinicalMapBuilder::strength(5, 6));
        $this->assertSame('doubtful', ClinicalMapBuilder::strength(0, 9));

        $m = $this->armar([
            $this->consulta('2026-01-05 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial']], rx: [['Losartán 50 mg', 'Uso continuo']]),
            $this->consulta('2026-02-05 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial']], rx: [['Losartán 50 mg', 'Uso continuo']]),
            $this->consulta('2026-03-05 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial'], ['icd10', 'J06.9', 'Infección respiratoria']], rx: [['Losartán 50 mg', 'Uso continuo']]),
        ]);
        $l = $this->enlace($m, 'dx:icd10:I10', 'tx:losartan 50 mg');
        $this->assertSame('firm', $l['strength']);
        $this->assertSame([2, 1], [$l['firm_visits'], $l['doubtful_visits']]);
        $this->assertSame('doubtful', $this->enlace($m, 'dx:icd10:J06.9', 'tx:losartan 50 mg')['strength']);
        $this->assertStringStartsWith('firme: único diagnóstico en 2 de 3 consultas', (new ClinicalMapBuilder)->summarize($m)['relaciones_deducidas'][0]['firmeza']);
    }

    // ── N-4. Fuera de rango ──────────────────────────────────────────────

    public function test_rango_compuesto_no_afirma_fuera_de_rango(): void
    {
        $f = new ReferenceRangeFlag;
        $this->assertNull($f->flag(95, 'Óptimo <100, Limítrofe 130-159, Alto 160-189'));
        $this->assertNull($f->flag(12.8, 'Hombres 13.5-17.5 / Mujeres 12.0-15.5'));
        $this->assertNull($f->flag(90, 'Adultos 18 a 60 años: 70-100'));
        $this->assertNull($f->flag(150, '13.5-17.5 hombres, 12-15.5 mujeres'));
        // Los simples, con o sin unidad, sí.
        $this->assertSame('alto', $f->flag(182, '70-100 mg/dL'));
        $this->assertSame('alto', $f->flag(150, '<130 mg/dL'));
        $this->assertSame('bajo', $f->flag(35, '> 40'));
        $this->assertNull($f->flag(85, '70 a 100'));
    }

    // ── Fechas ───────────────────────────────────────────────────────────

    public function test_consulted_at_no_se_convierte_de_zona(): void
    {
        // 23:30 hora de pared: la fecha es ese día, no el siguiente.
        $m = $this->armar([$this->consulta('2026-05-10 23:30', dx: [['icd10', 'I10', 'Hipertensión arterial']])]);
        $this->assertSame('2026-05-10', $m['visits'][0]['date']);
        $this->assertSame('23:30', $m['visits'][0]['time']);
    }

    /** Resultado con observed_at: se toma su fecha tal cual (escrita por el médico como hora de pared). */
    public function test_resultado_toma_observed_at_tal_cual(): void
    {
        $r = (new ClinicalResult)->forceFill(['id' => 1, 'title' => 'Glucosa', 'observed_at' => Carbon::parse('2026-05-10 23:30'), 'created_at' => Carbon::parse('2026-05-11 05:30'), 'consultation_id' => null]);
        $m = $this->armar([], [$r]);
        $this->assertSame('2026-05-10', $m['studies'][0]['date']);
    }
}

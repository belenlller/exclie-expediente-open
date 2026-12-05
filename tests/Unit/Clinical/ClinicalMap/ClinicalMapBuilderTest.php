<?php

namespace Tests\Unit\Clinical\ClinicalMap;

use App\Domain\Clinical\Services\ClinicalMap\ClinicalMapBuilder;
use App\Models\BiosignalStudy;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationOrder;
use App\Models\ConsultationPrescription;
use App\Models\ConsultationStudyOrder;
use App\Models\PatientAnthropometric;
use App\Models\RadiologyUpload;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Cálculo del mapa clínico con datos fabricados en memoria (sin base de datos, sin datos de pacientes).
 */
class ClinicalMapBuilderTest extends TestCase
{
    private int $seq = 0;

    /**
     * @param  list<array{0: ?string, 1: ?string, 2: string}>  $dx  [sistema, código, descripción]
     * @param  list<array{0: string, 1?: ?string}>  $rx  [medicamento, duración]
     */
    private function consulta(string $when, array $dx = [], array $rx = [], array $attrs = [], array $studyOrders = [], array $orders = []): Consultation
    {
        $c = (new Consultation)->forceFill($attrs + ['id' => ++$this->seq, 'consulted_at' => Carbon::parse($when), 'visit_kind' => 'SUBSECUENTE']);
        $c->setRelation('diagnoses', new Collection(array_map(
            fn ($d) => (new ConsultationDiagnosis)->forceFill(['code_system' => $d[0], 'code' => $d[1], 'description' => $d[2]]),
            $dx
        )));
        $c->setRelation('prescriptions', new Collection(array_map(
            fn ($r) => (new ConsultationPrescription)->forceFill(['medication' => $r[0], 'duration' => $r[1] ?? null, 'dosage' => '1 tab', 'frequency' => 'c/24 h']),
            $rx
        )));
        $c->setRelation('studyOrders', new Collection(array_map(fn ($n) => (new ConsultationStudyOrder)->forceFill(['study_name' => $n]), $studyOrders)));
        $c->setRelation('orders', new Collection(array_map(fn ($t) => (new ConsultationOrder)->forceFill(['type' => $t]), $orders)));
        $c->setRelation('doctor', null);

        return $c;
    }

    private function resultado(int $id, string $observed, ?int $consultationId = null, array $attrs = []): ClinicalResult
    {
        return (new ClinicalResult)->forceFill($attrs + ['id' => $id, 'title' => 'Química sanguínea', 'observed_at' => Carbon::parse($observed), 'consultation_id' => $consultationId, 'created_at' => Carbon::parse($observed)]);
    }

    private function armar(array $consultas, array $resultados = [], array $bio = [], array $rad = [], array $antro = []): array
    {
        return (new ClinicalMapBuilder)->build($consultas, $resultados, $bio, $rad, $antro, '2026-11-28', 'America/Chihuahua', false);
    }

    private function fila(array $rows, string $key): array
    {
        foreach ($rows as $r) {
            if ($r['key'] === $key) {
                return $r;
            }
        }
        $this->fail("No hay renglón {$key}");
    }

    public function test_un_medicamento_escrito_de_varias_formas_es_un_solo_renglon(): void
    {
        $m = $this->armar([
            $this->consulta('2026-01-10 10:00', rx: [['Metformina 850 mg', '30 días']]),
            $this->consulta('2026-02-12 10:00', rx: [['metformina 850mg', '30 dias']]),
            $this->consulta('2026-03-20 10:00', rx: [['METFORMINA 850 MG tabletas', '30 días'], ['Losartán 50 mg', '30 días']]),
        ]);

        $this->assertCount(2, $m['treatment']);
        $met = $this->fila($m['treatment'], 'tx:metformina 850 mg');
        $this->assertCount(3, $met['variants']);
        $this->assertCount(3, $met['prescriptions']);
        $this->assertSame('METFORMINA 850 MG tabletas', $met['label']); // la escritura más reciente
        $this->assertTrue($met['deduced']);
    }

    public function test_tramos_por_duracion_marcas_sin_duracion_y_union_de_tramos_seguidos(): void
    {
        $m = $this->armar([
            // 10 ene + 30 días: último día 8 feb; la siguiente receta llega el 12 feb (3 días sin cobertura): se une.
            $this->consulta('2026-01-10 10:00', rx: [['Metformina 850 mg', '30 días']]),
            $this->consulta('2026-02-12 10:00', rx: [['Metformina 850 mg', '30 días']]),
            // 14 mar fin; la siguiente es el 1 jun: tramo aparte, y sin duración legible es marca.
            $this->consulta('2026-06-01 10:00', rx: [['Metformina 850 mg', 'indefinido']]),
            $this->consulta('2026-08-01 10:00', rx: [['Metformina 850 mg', 'continuar']]),
        ]);

        $segs = $this->fila($m['treatment'], 'tx:metformina 850 mg')['segments'];
        $this->assertSame([
            ['start' => '2026-01-10', 'end' => '2026-03-13', 'kind' => 'duration', 'visits' => [1, 2]],
            ['start' => '2026-06-01', 'end' => '2026-06-01', 'kind' => 'mark', 'visits' => [3]],
            ['start' => '2026-08-01', 'end' => '2026-08-01', 'kind' => 'mark', 'visits' => [4]],
        ], $segs);
        $this->assertSame('2026-08-01', $this->fila($m['treatment'], 'tx:metformina 850 mg')['last_prescribed']);
    }

    public function test_una_marca_nunca_se_une_a_un_tramo_y_el_hueco_largo_separa(): void
    {
        $b = new ClinicalMapBuilder;
        $segs = $b->segments([
            ['visit_id' => 1, 'date' => '2026-01-01', 'end' => '2026-03-01'],
            ['visit_id' => 2, 'date' => '2026-02-01', 'end' => null],       // dentro del tramo: sigue siendo su marca
            ['visit_id' => 3, 'date' => '2026-03-05', 'end' => null],       // 4 días después: no alarga el tramo
            ['visit_id' => 5, 'date' => '2026-03-05', 'end' => null],       // otra el mismo día: una sola marca
            ['visit_id' => 4, 'date' => '2026-03-20', 'end' => '2026-04-19'], // 19 días sin cobertura: otro tramo
        ]);

        $this->assertSame([
            ['start' => '2026-01-01', 'end' => '2026-03-01', 'kind' => 'duration', 'visits' => [1]],
            ['start' => '2026-02-01', 'end' => '2026-02-01', 'kind' => 'mark', 'visits' => [2]],
            ['start' => '2026-03-05', 'end' => '2026-03-05', 'kind' => 'mark', 'visits' => [3, 5]],
            ['start' => '2026-03-20', 'end' => '2026-04-19', 'kind' => 'duration', 'visits' => [4]],
        ], $segs);
    }

    public function test_barras_de_diagnostico_por_codigo_o_por_nombre_normalizado(): void
    {
        $m = $this->armar([
            $this->consulta('2025-03-01 09:00', dx: [['icd10', 'E11.9', 'Diabetes mellitus tipo 2'], ['custom', 'PERSONAL', 'Lumbalgia mecánica']]),
            $this->consulta('2025-09-15 09:00', dx: [['ICD10', ' e11.9 ', 'Diabetes mellitus tipo 2 sin complicaciones']]),
            $this->consulta('2026-02-01 09:00', dx: [['custom', 'PERSONAL', 'lumbalgia  mecanica.']]),
        ]);

        $this->assertCount(2, $m['diagnoses']);
        $dm = $this->fila($m['diagnoses'], 'dx:icd10:E11.9');
        $this->assertSame('2025-03-01', $dm['start']);
        $this->assertSame('2025-09-15', $dm['end']);
        $this->assertSame('last_noted', $dm['end_kind']);
        $this->assertSame('E11.9', $dm['code']);
        $this->assertSame('Diabetes mellitus tipo 2 sin complicaciones', $dm['label']);
        $this->assertSame([1, 2], $dm['visits']);

        $lum = $this->fila($m['diagnoses'], 'dx:txt:lumbalgia mecanica');
        $this->assertSame(['2025-03-01', '2026-02-01'], $lum['dates']);
        $this->assertNull($lum['code']);
        // El más reciente va primero.
        $this->assertSame('dx:txt:lumbalgia mecanica', $m['diagnoses'][0]['key']);
    }

    public function test_que_cambio_en_cada_visita(): void
    {
        $m = $this->armar(
            [
                $this->consulta('2026-03-03 10:00', dx: [['icd10', 'E11.9', 'Diabetes tipo 2']], rx: [['Metformina 850 mg', '30 días'], ['Glibenclamida 5 mg', '30 días']], attrs: ['weight_kg' => 84, 'visit_kind' => 'PRIMERA_VEZ']),
                // Sin receta: no se dice que algo «deja de aparecer».
                $this->consulta('2026-05-10 10:00', dx: [['icd10', 'E11.9', 'Diabetes tipo 2']], studyOrders: ['Hemoglobina glucosilada'], orders: ['Laboratorio']),
                $this->consulta('2026-10-14 10:00', dx: [['icd10', 'E11.9', 'Diabetes tipo 2'], ['icd10', 'E78.5', 'Dislipidemia']], rx: [['metformina 850mg', '30 días'], ['Atorvastatina 20 mg', '30 días']], attrs: ['weight_kg' => 80]),
                $this->consulta('2026-11-26 10:00', rx: [['Metformina 850 mg', '30 días'], ['Glibenclamida 5 mg', '30 días']], attrs: ['weight_kg' => 78.5]),
            ],
            [$this->resultado(501, '2026-10-14 08:00', 3, ['numeric_value' => 182, 'unit' => 'mg/dL', 'reference_range' => '70-100'])],
        );

        [$v1, $v2, $v3, $v4] = $m['visits'];

        $this->assertTrue($v1['first_time']);
        $this->assertSame(['dx:icd10:E11.9'], $v1['changes']['dx_new']);
        $this->assertSame(['tx:metformina 850 mg', 'tx:glibenclamida 5 mg'], $v1['changes']['rx_new']);
        $this->assertSame(['value' => 84.0, 'previous' => null, 'previous_date' => null, 'delta' => null], $v1['changes']['weight']);

        $this->assertTrue($v2['changes']['no_prescription']);
        $this->assertSame([], $v2['changes']['rx_gone']);
        $this->assertSame([], $v2['changes']['dx_new']);
        $this->assertSame(['Hemoglobina glucosilada', 'Orden de laboratorio'], $v2['orders']);
        $this->assertNull($v2['changes']['weight']);

        // Se compara con la última receta (visita 1), no con la visita 2 que no tuvo receta.
        $this->assertSame(['dx:icd10:E78.5'], $v3['changes']['dx_new']);
        $this->assertSame(['tx:metformina 850 mg'], $v3['changes']['rx_same']);
        $this->assertSame(['tx:atorvastatina 20 mg'], $v3['changes']['rx_new']);
        $this->assertSame(['tx:glibenclamida 5 mg'], $v3['changes']['rx_gone']);
        $this->assertSame(1, $v3['changes']['previous_rx_visit_id']);
        $this->assertSame(['result_501'], $v3['studies']);
        $this->assertSame(['value' => 80.0, 'previous' => 84.0, 'previous_date' => '2026-03-03', 'delta' => -4.0], $v3['changes']['weight']);

        // Vuelve un medicamento que ya se había recetado: «vuelve», no «nuevo».
        $this->assertSame(['tx:glibenclamida 5 mg'], $v4['changes']['rx_back']);
        $this->assertSame(['tx:atorvastatina 20 mg'], $v4['changes']['rx_gone']);
        $this->assertSame(-1.5, $v4['changes']['weight']['delta']);
    }

    public function test_una_orden_de_tipo_otro_o_sin_tipo_se_llama_orden_medica(): void
    {
        $m = $this->armar([
            $this->consulta('2026-11-26 10:00', orders: ['Otro', 'otro', '', 'Gabinete', 'Internamiento']),
        ]);

        // Las tres sin nombre útil son la misma «Orden médica» (el mapa no repite una orden en la misma visita).
        $this->assertSame(['Orden médica', 'Orden de gabinete', 'Orden de internamiento'], $m['visits'][0]['orders']);
    }

    public function test_relaciones_firmes_solo_con_historia_de_diagnostico_unico(): void
    {
        $m = $this->armar(
            [
                $this->consulta('2026-01-10 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial']], rx: [['Losartán 50 mg']]),
                $this->consulta('2026-02-10 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial'], ['icd10', 'J06.9', 'Infección respiratoria aguda']], rx: [['Paracetamol 500 mg', '5 días'], ['Losartán 50 mg']]),
                $this->consulta('2026-03-10 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial']], rx: [['Losartán 50 mg']]),
            ],
            [$this->resultado(700, '2026-02-10 09:00', 2)],
        );

        $links = [];
        foreach ($m['links'] as $l) {
            $links[$l['from'].'>'.$l['to']] = $l;
        }

        // Losartán: diagnóstico único en 2 de 3 consultas (al menos dos y la mayoría): firme.
        $this->assertSame('firm', $links['dx:icd10:I10>tx:losartan 50 mg']['strength']);
        $this->assertSame(2, $links['dx:icd10:I10>tx:losartan 50 mg']['firm_visits']);
        $this->assertSame(1, $links['dx:icd10:I10>tx:losartan 50 mg']['doubtful_visits']);
        // Paracetamol solo aparece con dos diagnósticos: dudoso con los dos.
        $this->assertSame('doubtful', $links['dx:icd10:I10>tx:paracetamol 500 mg']['strength']);
        $this->assertSame('doubtful', $links['dx:icd10:J06.9>tx:paracetamol 500 mg']['strength']);
        $this->assertSame('doubtful', $links['dx:icd10:J06.9>study:results']['strength']);
        // Los signos no se ligan a diagnósticos.
        foreach ($m['links'] as $l) {
            $this->assertStringStartsWith('dx:', $l['from']);
            $this->assertMatchesRegularExpression('/^(tx:|study:)/', $l['to']);
        }
    }

    public function test_fuera_de_rango_solo_con_valor_y_rango_legibles(): void
    {
        $m = $this->armar([], [
            $this->resultado(1, '2026-05-01 08:00', null, ['numeric_value' => 182, 'reference_range' => '70-100']),
            $this->resultado(2, '2026-05-02 08:00', null, ['numeric_value' => 90, 'reference_range' => '70-100']),
            $this->resultado(3, '2026-05-03 08:00', null, ['numeric_value' => null, 'reference_range' => '70-100', 'result_text' => 'Glucosa alta']),
            $this->resultado(4, '2026-05-04 08:00', null, ['numeric_value' => 182, 'reference_range' => 'ver reporte']),
        ]);

        $this->assertSame(['alto', null, null, null], array_column($m['studies'], 'out_of_range'));
    }

    public function test_estudio_ligado_a_una_consulta_que_no_se_ve_queda_sin_visita(): void
    {
        $visible = $this->consulta('2026-05-01 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial']]);
        $m = $this->armar(
            [$visible],
            [$this->resultado(10, '2026-05-01 09:00', $visible->id), $this->resultado(11, '2026-06-01 09:00', 9999)],
            [(new BiosignalStudy)->forceFill(['id' => 5, 'created_at' => Carbon::parse('2026-07-01 03:00', 'UTC'), 'consultation_id' => 9999, 'status' => 'ready', 'original_filename' => 'ecg.xml'])],
            [(new RadiologyUpload)->forceFill(['id' => 6, 'created_at' => Carbon::parse('2026-07-02 18:00', 'UTC'), 'consultation_id' => null, 'original_name' => 'tórax.zip'])],
        );

        $porRef = array_column($m['studies'], null, 'ref');
        $this->assertSame($visible->id, $porRef['result_10']['visit_id']);
        $this->assertNull($porRef['result_11']['visit_id']);
        $this->assertNull($porRef['biosignal_5']['visit_id']);
        // created_at en UTC se ve en la fecha del establecimiento (UTC-6 en Chihuahua): 1 jul 03:00 UTC = 30 jun.
        $this->assertSame('2026-06-30', $porRef['biosignal_5']['date']);
        $this->assertSame('imaging', $porRef['radiology_6']['lane']);
        // Ninguna relación apunta a lo que cuelga de la consulta invisible.
        $this->assertSame(['dx:icd10:I10>study:results'], array_map(fn ($l) => $l['from'].'>'.$l['to'], $m['links']));
    }

    public function test_signos_salen_de_consultas_y_antropometria(): void
    {
        $m = $this->armar(
            [$this->consulta('2026-04-01 17:30', attrs: ['weight_kg' => 85.5, 'bp_systolic' => 128, 'bp_diastolic' => 82])],
            [], [], [],
            [(new PatientAnthropometric)->forceFill(['recorded_at' => Carbon::parse('2026-02-01 09:00'), 'weight_kg' => 88])],
        );

        $this->assertSame(['2026-02-01', '2026-04-01'], array_column($m['vitals']['weight'], 'date'));
        $this->assertSame(128.0, $m['vitals']['bp'][0]['value']);
        $this->assertSame([128.0, 82.0], $m['visits'][0]['bp']);
        $this->assertSame(-2.5, $m['visits'][0]['changes']['weight']['delta']);
    }

    public function test_sin_datos_el_mapa_sale_vacio_pero_completo(): void
    {
        $m = $this->armar([]);

        $this->assertSame(1, $m['version']);
        $this->assertSame('2026-11-28', $m['today']);
        foreach (['visits', 'diagnoses', 'treatment', 'studies', 'links'] as $k) {
            $this->assertSame([], $m[$k], $k);
        }
        $this->assertSame([], $m['vitals']['weight']);
    }

    public function test_el_resumen_para_el_asistente_dice_que_es_deducido(): void
    {
        $b = new ClinicalMapBuilder;
        $m = $b->build([
            $this->consulta('2026-01-10 10:00', dx: [['icd10', 'I10', 'Hipertensión arterial']], rx: [['Losartán 50 mg', '30 días']]),
        ], [], [], [], [], '2026-11-28', 'UTC', true);

        $r = $b->summarize($m);
        $this->assertStringContainsString('deducidas', $r['aviso']);
        $this->assertTrue($r['solo_consultas_propias']);
        $this->assertSame('I10 Hipertensión arterial', $r['diagnosticos'][0]['diagnostico']);
        $this->assertSame(['2026-01-10 a 2026-02-08 (duración escrita)'], $r['medicamentos'][0]['tramos']);
        $this->assertSame('Losartán 50 mg', $r['relaciones_deducidas'][0]['con']);
        // Una sola consulta no basta para llamarla firme, y el texto dice en qué se basa.
        $this->assertSame('dudosa: único diagnóstico en 1 de 1 consultas en que se anotaron juntos', $r['relaciones_deducidas'][0]['firmeza']);
    }
}

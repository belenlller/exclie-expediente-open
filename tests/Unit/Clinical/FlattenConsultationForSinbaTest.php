<?php

namespace Tests\Unit\Clinical;

use App\Domain\Clinical\Actions\BuildSinbaConsultaExternaRowAction;
use App\Domain\Clinical\Actions\ExportConsultaExternaSinbaAction;
use App\Domain\Clinical\Actions\FlattenConsultationForSinbaAction;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Aplanador Consultation → contrato del mapper SINBA (GIIS-B015-04-11).
 * SIN BD: el Action es puro y lee por acceso a propiedad, así que se le pasan
 * stubs livianos. Encadena flatten → build → export para probar el pipeline
 * operable de punta a punta sin migraciones.
 */
class FlattenConsultationForSinbaTest extends TestCase
{
    private FlattenConsultationForSinbaAction $flatten;
    private BuildSinbaConsultaExternaRowAction $build;
    private ExportConsultaExternaSinbaAction $export;

    protected function setUp(): void
    {
        parent::setUp();
        $this->flatten = new FlattenConsultationForSinbaAction();
        $this->build   = new BuildSinbaConsultaExternaRowAction();
        $this->export  = new ExportConsultaExternaSinbaAction();
    }

    /** Consulta completa → línea SINBA válida de 106 campos. */
    public function test_flatten_full_consultation_produces_valid_106_field_line(): void
    {
        $consultation = $this->stubConsultation(
            patient: (object) [
                'curp'                => 'PUVL670102HOCXXX01',
                'first_name'          => 'LUIS',
                'paternal_last_name'  => 'PEREZ',
                'maternal_last_name'  => 'VELA',
                'sex'                 => 'M',
                'birth_date'          => '1967-01-02',
            ],
            doctor: (object) [
                'first_name'          => 'ANA',
                'paternal_last_name'  => 'SOTO',
                'maternal_last_name'  => 'RUIZ',
            ],
            organization: (object) ['clues' => 'ASSSA000011'],
            consulted_at: '2024-10-15',
            visit_kind: 'PRIMERA_VEZ',
            weight_kg: 70,
            height_m: 1.75,
            diagnoses: [
                (object) ['code' => 'E11', 'is_primary' => false, 'code_system' => 'icd10'],
                (object) ['code' => 'I10', 'is_primary' => true,  'code_system' => 'icd10'],
            ],
        );

        $expediente = $this->flatten->execute($consultation);
        $map        = $this->build->execute($expediente);
        $line       = $this->export->execute($map);

        // 106 campos = 105 delimitadores.
        $this->assertSame(105, substr_count($line, '|'));

        // Identidad y establecimiento.
        $this->assertSame('ASSSA000011', $map['CLUES']);
        $this->assertSame('PUVL670102HOCXXX01', $map['CURPPACIENTE']);
        $this->assertSame('LUIS', $map['NOMBRE']);
        $this->assertSame('15/10/2024', $map['FECHACONSULTA']);

        // Prestador desglosado desde el modelo Doctor (sin split de un string).
        $this->assertSame('ANA', $map['NOMBREPRESTADOR']);
        $this->assertSame('SOTO', $map['PRIMERAPELLIDOPRESTADOR']);
        $this->assertSame('RUIZ', $map['SEGUNDOAPELLIDOPRESTADOR']);

        // Somatometría: TALLA convertida de metros a cm.
        $this->assertSame('70', (string) $map['PESO']);
        $this->assertSame(175, $map['TALLA']);

        // Diagnóstico primario primero; el mapper rellena la categoría de 3
        // posiciones a 4 con 'X' (I10→I10X, E11→E11X), como exige el PEC.
        $this->assertSame('I10X', $map['CODIGOCIEDIAGNOSTICO1']);
        $this->assertSame('E11X', $map['CODIGOCIEDIAGNOSTICO2']);
    }

    /** Consulta vacía (relaciones nulas) no rompe el aplanador. */
    public function test_flatten_is_null_safe_with_empty_consultation(): void
    {
        $consultation = $this->stubConsultation();

        $expediente = $this->flatten->execute($consultation);

        $this->assertArrayHasKey('paciente', $expediente);
        $this->assertNull($expediente['paciente']['curp']);
        $this->assertNull($expediente['establecimiento']['clues']);
        $this->assertSame([], $expediente['diagnosticos']);
    }

    /** Sin CLUES el exporter rechaza la fila (var 1 es REQUIRED, bloqueante de schema). */
    public function test_missing_clues_is_rejected_by_exporter(): void
    {
        $consultation = $this->stubConsultation(
            patient: (object) ['curp' => 'PUVL670102HOCXXX01'],
            consulted_at: '2024-10-15',
            diagnoses: [(object) ['code' => 'I10', 'is_primary' => true]],
        );

        $map = $this->build->execute($this->flatten->execute($consultation));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('CLUES');
        $this->export->execute($map);
    }

    /** height_m (metros) → TALLA en centímetros. */
    public function test_height_meters_converted_to_centimeters(): void
    {
        $expediente = $this->flatten->execute($this->stubConsultation(height_m: 1.6));
        $this->assertSame(160, $expediente['somatometria']['talla_cm']);

        $sinAltura = $this->flatten->execute($this->stubConsultation());
        $this->assertNull($sinAltura['somatometria']['talla_cm']);
    }

    /** birth_date como objeto DateTime se normaliza a Y-m-d antes del mapper. */
    public function test_birth_date_datetime_is_normalized(): void
    {
        $consultation = $this->stubConsultation(
            patient: (object) ['birth_date' => new \DateTimeImmutable('1990-05-09')],
        );

        $expediente = $this->flatten->execute($consultation);
        $this->assertSame('1990-05-09', $expediente['paciente']['fecha_nacimiento']);
        $this->assertSame('09/05/1990', $this->build->execute($expediente)['FECHANACIMIENTO']);
    }

    /** Diagnósticos: el primario va primero, se descartan los sin código. */
    public function test_diagnoses_primary_first_and_empties_dropped(): void
    {
        $consultation = $this->stubConsultation(diagnoses: [
            (object) ['code' => 'E11', 'is_primary' => false],
            (object) ['code' => '',    'is_primary' => false],
            (object) ['code' => 'J45', 'is_primary' => true],
        ]);

        $dx = $this->flatten->execute($consultation)['diagnosticos'];

        $this->assertCount(2, $dx);
        $this->assertSame('J45', $dx[0]['cie10']);
        $this->assertSame('E11', $dx[1]['cie10']);
        $this->assertNull($dx[0]['confirmacion']);
    }

    /**
     * FIX DE CONSOLIDACIÓN 2026-08-27 (iter #15) — el aplanador PROPAGA `code_system`,
     * de modo que el guard CIE-11 del mapper (iter #14) protege el path de export REAL.
     *
     * Regresión que este test blinda: la versión de `meta/M-005-export-command`
     * DESCARTABA `code_system` al aplanar; encadenada con el mapper que trae el guard,
     * un dx guardado en CIE-11 se habría filtrado a `CODIGOCIEDIAGNOSTICO1..3` como si
     * fuera CIE-10 (pérdida invisible — el PEC lo aceptaría). Con el fix, el aplanador lo
     * pasa y el guard actúa. Prueba punta-a-punta flatten → build → export.
     *
     * Caso dx SECUNDARIO en CIE-11 (campo NO requerido): la fila exporta y el slot cae
     * al centinela '-1' en el TXT, mientras el dx primario CIE-10 viaja intacto.
     */
    public function test_code_system_cie11_secondary_dx_falls_to_sentinel_row_still_exports(): void
    {
        $consultation = $this->stubConsultation(
            patient: (object) ['curp' => 'PUVL670102HOCXXX01'],
            organization: (object) ['clues' => 'ASSSA000011'],
            consulted_at: '2024-10-15',
            diagnoses: [
                (object) ['code' => 'I10',  'is_primary' => true,  'code_system' => 'icd10'],
                // Secundario guardado en CIE-11 (p. ej. 5A11 = diabetes tipo 2 en CIE-11).
                (object) ['code' => '5A11', 'is_primary' => false, 'code_system' => 'icd11'],
            ],
        );

        $expediente = $this->flatten->execute($consultation);

        // 1) El aplanador ahora conserva code_system en cada slot (antes lo tiraba).
        $this->assertSame('icd10', $expediente['diagnosticos'][0]['code_system']);
        $this->assertSame('icd11', $expediente['diagnosticos'][1]['code_system']);

        // 2) El mapper: dx1 CIE-10 viaja; dx2 CIE-11 lo baja el guard a null (no lo filtra).
        $map = $this->build->execute($expediente);
        $this->assertSame('I10X', $map['CODIGOCIEDIAGNOSTICO1']);
        $this->assertNull($map['CODIGOCIEDIAGNOSTICO2']);
        $this->assertNotSame('5A11X', $map['CODIGOCIEDIAGNOSTICO2']);

        // 3) End-to-end: la fila exporta (dx1 requerido presente) y CODIGOCIEDIAGNOSTICO2
        //    (var 46, índice 0-based 45) sale como el centinela '-1'.
        $line = $this->export->execute($map);
        $cols = explode('|', $line);
        $this->assertSame('I10X', $cols[42]); // CODIGOCIEDIAGNOSTICO1
        $this->assertSame('-1',   $cols[45]); // CODIGOCIEDIAGNOSTICO2 (CIE-11 → centinela)
    }

    /**
     * Caso dx PRIMARIO en CIE-11 (campo REQUIRED): el guard lo anula → el exporter
     * RECHAZA la fila (no fabrica un CIE-10 falso ni emite un CIE-11 mal ubicado). El
     * comando aísla el error por-fila y la OMITE con warning. Fail-safe correcto: es
     * preferible saltar una consulta a cargar un diagnóstico equivocado en SINBA.
     */
    public function test_code_system_cie11_primary_dx_row_is_rejected_failsafe(): void
    {
        $consultation = $this->stubConsultation(
            patient: (object) ['curp' => 'PUVL670102HOCXXX01'],
            organization: (object) ['clues' => 'ASSSA000011'],
            consulted_at: '2024-10-15',
            diagnoses: [
                (object) ['code' => '5A11', 'is_primary' => true, 'code_system' => 'icd11'],
            ],
        );

        $map = $this->build->execute($this->flatten->execute($consultation));
        // El guard anuló el CIE-11 en el campo requerido; jamás lo dejó pasar como CIE-10.
        $this->assertNull($map['CODIGOCIEDIAGNOSTICO1']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('CODIGOCIEDIAGNOSTICO1');
        $this->export->execute($map);
    }

    /** Control: el MISMO código declarado en CIE-10 sí se normaliza y viaja. */
    public function test_code_system_icd10_primary_dx_travels_intact(): void
    {
        $consultation = $this->stubConsultation(
            patient: (object) ['curp' => 'PUVL670102HOCXXX01'],
            organization: (object) ['clues' => 'ASSSA000011'],
            consulted_at: '2024-10-15',
            diagnoses: [
                (object) ['code' => 'E11', 'is_primary' => true, 'code_system' => 'icd10'],
            ],
        );
        $map = $this->build->execute($this->flatten->execute($consultation));
        $this->assertSame('E11X', $map['CODIGOCIEDIAGNOSTICO1']);
    }

    /**
     * Arma un stub de Consultation con solo las propiedades relevantes.
     */
    /**
     * Segunda revisión de prog/normas-1 (29-nov-2026), punto 2: un borrador de CURP «por confirmar» (16 posiciones y
     * 00 o XX) no es la CURP de nadie. Va como dato faltante, igual que hoy con el campo vacío: sin CURPPACIENTE la fila
     * no sale (requerido; el comando la omite con aviso) y CURPPRESTADOR lleva el centinela -1.
     */
    public function test_un_borrador_de_curp_va_como_dato_faltante(): void
    {
        $consultation = $this->stubConsultation(
            patient: (object) ['curp' => 'FIDP900101HDFCMR00', 'first_name' => 'PRUEBA', 'paternal_last_name' => 'FICTICIO',
                'sex' => 'M', 'birth_date' => '1990-01-01'],
            doctor: (object) ['curp' => 'FIDP900101HDFCMR00', 'first_name' => 'ANA', 'paternal_last_name' => 'SOTO'],
            organization: (object) ['clues' => 'ASSSA000011'],
            consulted_at: '2024-10-15',
            diagnoses: [(object) ['code' => 'I10', 'is_primary' => true, 'code_system' => 'icd10']],
        );

        $expediente = $this->flatten->execute($consultation);
        $this->assertNull($expediente['paciente']['curp']);
        $this->assertNull($expediente['prestador']['curp']);

        $map = $this->build->execute($expediente);
        $this->assertNull($map['CURPPACIENTE']);
        $this->assertNull($map['CURPPRESTADOR']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Campo SINBA requerido vacío: CURPPACIENTE');
        $this->export->execute($map);
    }

    public function test_el_borrador_nuevo_xx_tambien_va_como_faltante(): void
    {
        $expediente = $this->flatten->execute($this->stubConsultation(
            patient: (object) ['curp' => 'FIDP900101HDFCMRXX'],
            doctor: (object) ['curp' => 'XAXX050505HNEXXXXX'],
        ));

        $this->assertNull($expediente['paciente']['curp']);
        $this->assertNull($expediente['prestador']['curp']);
    }

    public function test_una_curp_completa_sigue_saliendo_tal_cual(): void
    {
        $expediente = $this->flatten->execute($this->stubConsultation(
            patient: (object) ['curp' => 'XAXX100707HCHXXX00'],
            doctor: (object) ['curp' => 'XAXX100707XCHXXX04'],
        ));

        $this->assertSame('XAXX100707HCHXXX00', $expediente['paciente']['curp']); // termina en 00 y su dígito cuadra
        $this->assertSame('XAXX100707XCHXXX04', $expediente['prestador']['curp']);
    }

    private function stubConsultation(
        ?object $patient = null,
        ?object $doctor = null,
        ?object $organization = null,
        ?string $consulted_at = null,
        ?string $visit_kind = null,
        int|float|null $weight_kg = null,
        int|float|null $height_m = null,
        array $diagnoses = [],
    ): object {
        return (object) [
            'id'           => 1,
            'patient'      => $patient,
            'doctor'       => $doctor,
            'organization' => $organization,
            'consulted_at' => $consulted_at,
            'visit_kind'   => $visit_kind,
            'weight_kg'    => $weight_kg,
            'height_m'     => $height_m,
            'diagnoses'    => $diagnoses,
        ];
    }
}

<?php

namespace Tests\Unit\Clinical;

use App\Domain\Clinical\Actions\ExportConsultaExternaSinbaAction;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Exportador SINBA GIIS-B015-04-11 (Consulta Externa). Sin BD: el Action es un
 * transformador puro. El encabezado esperado se compara contra el ejemplo real
 * del PEC de la guía GIIS-B015.
 */
class ExportConsultaExternaSinbaTest extends TestCase
{
    private ExportConsultaExternaSinbaAction $exporter;

    /** Encabezado oficial verbatim (línea 1 del ejemplo real del PEC). */
    private const OFFICIAL_HEADER = 'CLUES|PAISNACIMIENTO|CURPPRESTADOR|NOMBREPRESTADOR|PRIMERAPELLIDOPRESTADOR|SEGUNDOAPELLIDOPRESTADOR|TIPOPERSONAL|PROGRAMASMYMG|CURPPACIENTE|NOMBRE|PRIMERAPELLIDO|SEGUNDOAPELLIDO|FECHANACIMIENTO|PAISNACPACIENTE|ENTIDADNACIMIENTO|SEXOCURP|SEXOBIOLOGICO|SEAUTODENOMINAAFROMEXICANO|SECONSIDERAINDIGENA|MIGRANTE|PAISPROCEDENCIA|GENERO|DERECHOHABIENCIA|FECHACONSULTA|SERVICIOATENCION|PESO|TALLA|CIRCUNFERENCIACINTURA|SISTOLICA|DIASTOLICA|FRECUENCIACARDIACA|FRECUENCIARESPIRATORIA|TEMPERATURA|SATURACIONOXIGENO|GLUCEMIA|TIPOMEDICION|RESULTADOOBTENIDOATRAVESDE|EMBARAZADASINDIABETES|SINTOMATICORESPIRATORIOTB|PRIMERAVEZANIO|PRIMERAVEZUNEME|RELACIONTEMPORAL|CODIGOCIEDIAGNOSTICO1|CONFIRMACIONDIAGNOSTICA1|PRIMERAVEZDIAGNOSTICO2|CODIGOCIEDIAGNOSTICO2|CONFIRMACIONDIAGNOSTICA2|PRIMERAVEZDIAGNOSTICO3|CODIGOCIEDIAGNOSTICO3|CONFIRMACIONDIAGNOSTICA3|INTERVENCIONESSMYA|ATENCIONPREGESTACIONALRT|RIESGO|RELACIONTEMPORALEMBARAZO|PLANSEGURIDAD|TRIMESTREGESTACIONAL|PRIMERAVEZALTORIESGO|COMPLICACIONPORDIABETES|COMPLICACIONPORINFURI|COMPLICACIONPORPREEECLA|COMPLICACIONPORHEMORRAGIA|SOSPECHACOVID19|COVID19CONFIRMADO|HIPERTENSIONARTPREXISTENTE|OTRASACCPRESCACIDOFOLICO|OTRASACCAPOYOTRANSLADO|OTRASACCAPOYOTRANSLADOAME|PUERPERA|INFECCIONPUERPERAL|TERAPIAHORMONAL|PERIPOSTMENOPAUSIA|ITS|PATOLOGIAMAMARIABENIGNA|CANCERMAMARIO|COLPOSCOPIA|CANCERCERVICOUTERINO|NINOSANORT|PRUEBAEDI|RESULTADOEDI|RESULTADOBATTELLE|EDASRT|EDASPLANTRATAMIENTO|RECUPERADODESHIDRATACION|NUMEROSOBRESVSOTRATAMIENTO|IRASRT|IRASPLANTRATAMIENTO|NEUMONIART|APLICACIONCEDULACANCER|INFORMAPREVENCIONACCIDENTES|SINTOMADEPRESIVA|ALTERACIONMEMORIA|AIVD_ABVD|SINDROMECAIDAS|INCONTINENCIAURINARIA|MOTRICIDAD|ASESORIANUTRICIONAL|NUMEROSOBRESVSOPROMOCION|LINEAVIDA|CARTILLASALUD|ESQUEMAVACUNACION|REFERIDOPOR|CONTRARREFERIDO|TELEMEDICINA|TELECONSULTA|ESTUDIOSTELECONSULTA|MODALIDADCONSULDIST';

    protected function setUp(): void
    {
        parent::setUp();
        $this->exporter = new ExportConsultaExternaSinbaAction();
    }

    public function test_layout_tiene_exactamente_106_variables(): void
    {
        $this->assertCount(106, ExportConsultaExternaSinbaAction::FIELDS);
    }

    public function test_header_coincide_verbatim_con_el_ejemplo_oficial_del_pec(): void
    {
        $this->assertSame(self::OFFICIAL_HEADER, $this->exporter->header());
        // Y contra 106 campos pipe-delimitados.
        $this->assertCount(106, explode('|', $this->exporter->header()));
    }

    public function test_execute_emite_106_campos_con_centinela_en_no_provistos(): void
    {
        $line = $this->exporter->execute([
            'CLUES' => 'MCIMB005225',
            'CURPPACIENTE' => 'PUVL670102HOCRSS01',
            'FECHACONSULTA' => '01/10/2024',
            'CODIGOCIEDIAGNOSTICO1' => 'R300',
        ]);

        $cols = explode('|', $line);
        $this->assertCount(106, $cols);
        // Los provistos van en su posición; el resto centinela -1.
        $this->assertSame('MCIMB005225', $cols[0]);   // CLUES
        $this->assertSame('PUVL670102HOCRSS01', $cols[8]); // CURPPACIENTE
        $this->assertSame('R300', $cols[42]);          // CODIGOCIEDIAGNOSTICO1
        $this->assertSame('-1', $cols[1]);             // PAISNACIMIENTO (no provisto)
        $this->assertSame('-1', $cols[50]);            // INTERVENCIONESSMYA (programa)
    }

    public function test_signos_vitales_se_mapean_en_su_posicion(): void
    {
        $line = $this->exporter->execute([
            'CLUES' => 'MCIMB005225',
            'CURPPACIENTE' => 'PUVL670102HOCRSS01',
            'FECHACONSULTA' => '01/10/2024',
            'CODIGOCIEDIAGNOSTICO1' => 'R300',
            'PESO' => '70.34',
            'TALLA' => '167',
            'SISTOLICA' => '100',
            'DIASTOLICA' => '60',
            'GLUCEMIA' => '97',
        ]);
        $cols = explode('|', $line);
        $this->assertSame('70.34', $cols[25]); // PESO
        $this->assertSame('167', $cols[26]);   // TALLA
        $this->assertSame('100', $cols[28]);   // SISTOLICA
        $this->assertSame('60', $cols[29]);    // DIASTOLICA
        $this->assertSame('97', $cols[34]);    // GLUCEMIA
    }

    /**
     * GIIS-B015-04-11, bloque somatometría (vars 26-35): un campo desconocido
     * NO puede emitir `-1` (queda fuera de rango → el PEC rechaza la fila).
     * peso/talla desconocidos → 999; cintura y signos vitales → 0.
     */
    public function test_somatometria_desconocida_usa_centinela_especifico_no_menos_uno(): void
    {
        // Solo los REQUIRED provistos; toda la somatometría ausente.
        $line = $this->exporter->execute([
            'CLUES' => 'MCIMB005225',
            'CURPPACIENTE' => 'PUVL670102HOCRSS01',
            'FECHACONSULTA' => '01/10/2024',
            'CODIGOCIEDIAGNOSTICO1' => 'R300',
        ]);
        $cols = explode('|', $line);

        $this->assertSame('999', $cols[25]); // PESO desconocido → 999 (no -1)
        $this->assertSame('999', $cols[26]); // TALLA desconocido → 999 (no -1)
        $this->assertSame('0', $cols[27]);   // CIRCUNFERENCIACINTURA → 0
        $this->assertSame('0', $cols[28]);   // SISTOLICA → 0
        $this->assertSame('0', $cols[29]);   // DIASTOLICA → 0
        $this->assertSame('0', $cols[30]);   // FRECUENCIACARDIACA → 0
        $this->assertSame('0', $cols[31]);   // FRECUENCIARESPIRATORIA → 0
        $this->assertSame('0', $cols[32]);   // TEMPERATURA → 0
        $this->assertSame('0', $cols[33]);   // SATURACIONOXIGENO → 0
        $this->assertSame('0', $cols[34]);   // GLUCEMIA → 0

        // TIPOMEDICION (var 36) y el resto conservan el default -1.
        $this->assertSame('-1', $cols[35]);  // TIPOMEDICION desconocido → -1
        $this->assertSame('-1', $cols[1]);   // PAISNACIMIENTO (identidad) → -1
        $this->assertSame('-1', $cols[50]);  // INTERVENCIONESSMYA (programa) → -1
    }

    /** Un valor real provisto SIEMPRE gana sobre el centinela de desconocido. */
    public function test_valor_real_de_somatometria_gana_sobre_el_centinela(): void
    {
        $line = $this->exporter->execute([
            'CLUES' => 'MCIMB005225',
            'CURPPACIENTE' => 'PUVL670102HOCRSS01',
            'FECHACONSULTA' => '01/10/2024',
            'CODIGOCIEDIAGNOSTICO1' => 'R300',
            'PESO' => '70.34',
            'TEMPERATURA' => '36.5',
        ]);
        $cols = explode('|', $line);
        $this->assertSame('70.34', $cols[25]); // PESO real
        $this->assertSame('36.5', $cols[32]);  // TEMPERATURA real
        $this->assertSame('999', $cols[26]);   // TALLA sigue desconocido → 999
    }

    public function test_lanza_si_falta_un_campo_requerido(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->exporter->execute([
            'CURPPACIENTE' => 'PUVL670102HOCRSS01',
            'FECHACONSULTA' => '01/10/2024',
            'CODIGOCIEDIAGNOSTICO1' => 'R300',
            // CLUES ausente
        ]);
    }

    public function test_lanza_si_un_valor_contiene_el_delimitador(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->exporter->execute([
            'CLUES' => 'MCIMB005225',
            'CURPPACIENTE' => 'PUVL670102HOCRSS01',
            'FECHACONSULTA' => '01/10/2024',
            'CODIGOCIEDIAGNOSTICO1' => 'R30|0', // pipe embebido
        ]);
    }

    public function test_document_incluye_encabezado_mas_una_linea_por_consulta(): void
    {
        $base = [
            'CLUES' => 'MCIMB005225',
            'CURPPACIENTE' => 'PUVL670102HOCRSS01',
            'FECHACONSULTA' => '01/10/2024',
            'CODIGOCIEDIAGNOSTICO1' => 'R300',
        ];
        $doc = $this->exporter->document([$base, $base]);
        $lines = explode("\n", trim($doc));
        $this->assertCount(3, $lines); // header + 2
        $this->assertSame(self::OFFICIAL_HEADER, $lines[0]);
    }

    // ---- telemedicina (vars 103-106): 103/104 solo admiten 0/1, nunca -1 ----

    public function test_telemedicina_y_teleconsulta_no_capturadas_van_en_cero_no_menos_uno(): void
    {
        $cols = explode('|', $this->exporter->execute($this->baseValidos()));

        $this->assertSame('0', $cols[102]);  // TELEMEDICINA → 0 – NO (fuera de dominio con -1)
        $this->assertSame('0', $cols[103]);  // TELECONSULTA → 0 – NO
        $this->assertSame('-1', $cols[104]); // ESTUDIOSTELECONSULTA → -1 (no aplica)
        $this->assertSame('-1', $cols[105]); // MODALIDADCONSULDIST → -1 (teleconsulta 0 y sin estudios)
    }

    public function test_telemedicina_y_teleconsulta_explicitas_ganan_sobre_el_centinela(): void
    {
        $cols = explode('|', $this->exporter->execute($this->baseValidos([
            'TELECONSULTA' => '1',
            'MODALIDADCONSULDIST' => '1',
        ])));

        $this->assertSame('0', $cols[102]); // TELEMEDICINA no provista → 0
        $this->assertSame('1', $cols[103]); // TELECONSULTA provista → 1
        $this->assertSame('1', $cols[105]); // MODALIDADCONSULDIST → 1 EN TIEMPO REAL
    }

    /** Las 4 columnas coinciden con una fila real del ejemplo oficial (0|0|-1|-1). */
    public function test_cola_de_telemedicina_por_defecto_coincide_con_el_ejemplo_oficial(): void
    {
        $cols = explode('|', $this->exporter->execute($this->baseValidos()));

        $this->assertSame('0|0|-1|-1', implode('|', array_slice($cols, 102, 4)));
    }

    // ---- programaSMyMG (var 8, PDF p. 15) ----

    public function test_programa_smymg_no_capturado_va_en_cero_no_menos_uno(): void
    {
        $cols = explode('|', $this->exporter->execute($this->baseValidos()));

        $this->assertSame('0', $cols[7]); // PROGRAMASMYMG → 0 – NO (-1 está fuera de dominio)
    }

    public function test_programa_smymg_sale_en_cero_desde_la_salida_real_del_mapper(): void
    {
        $mapa = (new \App\Domain\Clinical\Actions\BuildSinbaConsultaExternaRowAction())
            ->execute([
                'establecimiento' => ['clues' => 'CHSMP000001'],
                'paciente'        => ['curp' => 'PUVL670102HOCRSS01'],
                'consulta'        => ['fecha' => '2024-10-01'],
                'diagnosticos'    => [['cie10' => 'R300', 'is_primary' => true]],
            ]);

        $this->assertSame('0', explode('|', $this->exporter->execute($mapa))[7]);
    }

    /**
     * Pares CLUES (var 1) / PROGRAMASMYMG (var 8) de las 11 filas de
     * CEX-EJEMPLOS-2410.txt, copiados verbatim: todos deben pasar el guard.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function programaSmymgDelEjemploOficial(): array
    {
        return [
            'fila 2'  => ['MCIMB005225', '1'],
            'fila 3'  => ['SLSME000016', '0'],
            'fila 4'  => ['GRIMB005192', '0'],
            'fila 5'  => ['NTIMB001765', '1'],
            'fila 6'  => ['MCIMB005522', '0'],
            'fila 7'  => ['MCIMB009010', '0'],
            'fila 8'  => ['NTIMB001193', '0'],
            'fila 9'  => ['QTSSA003451', '0'],
            'fila 10' => ['VZIMB002856', '0'],
            'fila 11' => ['JCSSA005386', '1'],
            'fila 12' => ['QTSSA003451', '0'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('programaSmymgDelEjemploOficial')]
    public function test_el_programa_smymg_del_ejemplo_oficial_pasa_el_guard(string $clues, string $programa): void
    {
        $cols = explode('|', $this->exporter->execute($this->baseValidos([
            'CLUES' => $clues,
            'PROGRAMASMYMG' => $programa,
        ])));

        $this->assertSame($programa, $cols[7]);
    }

    /** @return array<string, array{0: string}> */
    public static function programaSmymgFueraDeDominio(): array
    {
        return ['menos uno' => ['-1'], 'dos' => ['2'], 'texto' => ['SI']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('programaSmymgFueraDeDominio')]
    public function test_programa_smymg_fuera_de_dominio_lanza(string $programa): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/PROGRAMASMYMG admite 0 o 1/');
        $this->exporter->execute($this->baseValidos(['PROGRAMASMYMG' => $programa]));
    }

    /** @return array<string, array{0: string}> */
    public static function cluesQueNoSonSsaNiImb(): array
    {
        return ['SME del ejemplo oficial' => ['SLSME000016'], 'privado' => ['CHSMP000001']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cluesQueNoSonSsaNiImb')]
    public function test_programa_smymg_en_uno_fuera_de_ssa_o_imb_lanza(string $clues): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/solo aplica a CLUES de SSA o IMB/');
        $this->exporter->execute($this->baseValidos(['CLUES' => $clues, 'PROGRAMASMYMG' => '1']));
    }

    // ---- referencia y contrarreferencia (vars 101-102, PDF p. 43) ----

    public function test_contrarreferido_no_capturado_va_en_cero_no_menos_uno(): void
    {
        $cols = explode('|', $this->exporter->execute($this->baseValidos()));

        $this->assertSame('-1', $cols[100]); // REFERIDOPOR → -1 (no aplica, dentro de dominio)
        $this->assertSame('0', $cols[101]);  // CONTRARREFERIDO → 0 – NO (-1 está fuera de dominio)
    }

    /**
     * Las filas de CEX-EJEMPLOS-2410.txt con su contexto (TIPOPERSONAL var 7,
     * FECHANACIMIENTO var 13, FECHACONSULTA var 24, RELACIONTEMPORALEMBARAZO
     * var 54) y cols 101-102, copiadas verbatim: todas deben pasar el guard.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
     */
    public static function referenciasDelEjemploOficial(): array
    {
        return [
            'fila 2 (sin referencia)'          => ['1', '02/01/1967', '01/10/2024', '-1', '-1', '0'],
            'fila 3 (2 sospecha cáncer, 16 a)' => ['4', '15/09/2008', '03/10/2024', '-1', '2', '0'],
            'fila 6 (contrarreferido)'         => ['2', '30/09/1952', '05/10/2024', '-1', '-1', '1'],
            'fila 8 (3 por IRAS)'              => ['2', '24/10/2022', '07/10/2024', '-1', '3', '0'],
            'fila 12 (1 embarazo alto riesgo)' => ['1', '20/09/1991', '07/10/2024', '1', '1', '0'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('referenciasDelEjemploOficial')]
    public function test_las_referencias_del_ejemplo_oficial_pasan_el_guard(
        string $tipoPersonal, string $nacimiento, string $consulta, string $relEmbarazo, string $referido, string $contra,
    ): void {
        $cols = explode('|', $this->exporter->execute($this->baseValidos([
            'TIPOPERSONAL' => $tipoPersonal,
            'FECHANACIMIENTO' => $nacimiento,
            'FECHACONSULTA' => $consulta,
            'RELACIONTEMPORALEMBARAZO' => $relEmbarazo,
            'REFERIDOPOR' => $referido,
            'CONTRARREFERIDO' => $contra,
        ])));

        $this->assertSame("{$referido}|{$contra}", implode('|', array_slice($cols, 100, 2)));
    }

    /** @return array<string, array{0: array<string, string>, 1: string}> */
    public static function referenciasIncoherentes(): array
    {
        return [
            'referido fuera de catálogo (0)'   => [['REFERIDOPOR' => '0'], 'REFERIDOPOR admite una clave del 1 al 9 o -1'],
            'referido fuera de catálogo (10)'  => [['REFERIDOPOR' => '10'], 'REFERIDOPOR admite una clave del 1 al 9 o -1'],
            'referido en texto libre'          => [['REFERIDOPOR' => 'DR. HOUSE'], 'REFERIDOPOR admite una clave del 1 al 9 o -1'],
            'contrarreferido en -1'            => [['CONTRARREFERIDO' => '-1'], 'CONTRARREFERIDO solo admite 0 o 1'],
            'contrarreferido en 2'             => [['CONTRARREFERIDO' => '2'], 'CONTRARREFERIDO solo admite 0 o 1'],
            'referido y contrarreferido a la vez' => [['REFERIDOPOR' => '5', 'CONTRARREFERIDO' => '1'], 'CONTRARREFERIDO va en 0 cuando REFERIDOPOR trae un motivo'],
            'emergencia obstétrica sin relación con embarazo' => [['REFERIDOPOR' => '8'], 'exige RELACIONTEMPORALEMBARAZO distinto de -1'],
            'sospecha de cáncer en adulto'     => [['REFERIDOPOR' => '2', 'FECHANACIMIENTO' => '02/01/1967'], 'exige una edad menor a 18'],
            'sospecha de cáncer el día que cumple 18' => [['REFERIDOPOR' => '2', 'FECHANACIMIENTO' => '01/10/2006'], 'exige una edad menor a 18'],
            'sospecha de cáncer sin fecha de nacimiento' => [['REFERIDOPOR' => '2'], 'exige una edad menor a 18'],
            'psicología con motivo distinto de 5' => [['REFERIDOPOR' => '3', 'TIPOPERSONAL' => '16'], 'solo admite REFERIDOPOR 5'],
        ];
    }

    /** @param array<string, string> $extra */
    #[\PHPUnit\Framework\Attributes\DataProvider('referenciasIncoherentes')]
    public function test_referencia_incoherente_lanza(array $extra, string $mensaje): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($mensaje);

        $this->exporter->execute($this->baseValidos($extra));
    }

    public function test_psicologia_con_motivo_otras_y_menor_un_dia_antes_de_18_pasan(): void
    {
        $psico = explode('|', $this->exporter->execute($this->baseValidos(['REFERIDOPOR' => '5', 'TIPOPERSONAL' => '15'])));
        $menor = explode('|', $this->exporter->execute($this->baseValidos(['REFERIDOPOR' => '2', 'FECHANACIMIENTO' => '02/10/2006'])));

        $this->assertSame('5|0', implode('|', array_slice($psico, 100, 2)));
        $this->assertSame('2|0', implode('|', array_slice($menor, 100, 2)));
    }

    // ---- coherencia del bloque 103-106 (validación cruzada del PDF, p. 43-44) ----

    /**
     * Las 11 filas de CEX-EJEMPLOS-2410.txt, cols 103-106, copiadas verbatim:
     * todas deben pasar el guard y salir idénticas.
     *
     * @return array<string, array{0: string}>
     */
    public static function colasTelemedicinaDelEjemploOficial(): array
    {
        return [
            'fila 2'  => ['0|0|6|2'],
            'fila 3'  => ['0|1|7|1'],
            'fila 4'  => ['0|0|-1|-1'],
            'fila 6'  => ['0|0|3&2|2'],
            'fila 8'  => ['1|0|-1|-1'],
            'fila 12' => ['0|1|-1|1'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('colasTelemedicinaDelEjemploOficial')]
    public function test_las_colas_de_telemedicina_del_ejemplo_oficial_pasan_el_guard(string $cola): void
    {
        [$tm, $tc, $est, $mod] = explode('|', $cola);
        $cols = explode('|', $this->exporter->execute($this->baseValidos([
            'TELEMEDICINA' => $tm,
            'TELECONSULTA' => $tc,
            'ESTUDIOSTELECONSULTA' => $est,
            'MODALIDADCONSULDIST' => $mod,
        ])));

        $this->assertSame($cola, implode('|', array_slice($cols, 102, 4)));
    }

    public function test_telemedicina_y_teleconsulta_ambas_en_uno_lanza(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('no pueden ir ambas en 1');

        $this->exporter->execute($this->baseValidos(['TELEMEDICINA' => '1', 'TELECONSULTA' => '1']));
    }

    public function test_telemedicina_fuera_de_dominio_lanza(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('TELEMEDICINA solo admite 0 o 1');

        $this->exporter->execute($this->baseValidos(['TELEMEDICINA' => '-1']));
    }

    public function test_teleconsulta_fuera_de_dominio_lanza(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('TELECONSULTA solo admite 0 o 1');

        $this->exporter->execute($this->baseValidos(['TELECONSULTA' => '2']));
    }

    public function test_estudios_con_telemedicina_en_uno_lanza(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('va en -1 cuando TELEMEDICINA es 1');

        $this->exporter->execute($this->baseValidos(['TELEMEDICINA' => '1', 'ESTUDIOSTELECONSULTA' => '3']));
    }

    /** @return array<string, array{0: string}> */
    public static function estudiosMalFormados(): array
    {
        return [
            'clave 0'          => ['0'],
            'clave 8'          => ['8'],
            'repetida'         => ['2&2'],
            'coma, no ampersand' => ['1,2'],
            'ampersand final'  => ['1&'],
            'texto'            => ['USG'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('estudiosMalFormados')]
    public function test_estudios_mal_formados_lanzan(string $estudios): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('ESTUDIOSTELECONSULTA admite claves 1-7');

        $this->exporter->execute($this->baseValidos(['ESTUDIOSTELECONSULTA' => $estudios]));
    }

    public function test_siete_estudios_distintos_son_validos(): void
    {
        $cols = explode('|', $this->exporter->execute($this->baseValidos([
            'ESTUDIOSTELECONSULTA' => '7&6&5&4&3&2&1',
        ])));

        $this->assertSame('7&6&5&4&3&2&1', $cols[104]);
        $this->assertSame('2', $cols[105]); // DIFERIDA
    }

    public function test_modalidad_se_calcula_si_no_se_manda(): void
    {
        $realTime = explode('|', $this->exporter->execute($this->baseValidos(['TELECONSULTA' => '1'])));
        $diferida = explode('|', $this->exporter->execute($this->baseValidos(['ESTUDIOSTELECONSULTA' => '1&4'])));

        $this->assertSame('0|1|-1|1', implode('|', array_slice($realTime, 102, 4)));
        $this->assertSame('0|0|1&4|2', implode('|', array_slice($diferida, 102, 4)));
    }

    public function test_modalidad_explicita_que_contradice_la_regla_lanza(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('contradice TELECONSULTA/ESTUDIOSTELECONSULTA');

        // teleconsulta 0 y sin estudios → la guía exige -1, no 1
        $this->exporter->execute($this->baseValidos(['MODALIDADCONSULDIST' => '1']));
    }

    // ---- iter #17: saneo de saltos de línea / caracteres de control ----
    // Un valor de texto migrado del legacy con `\n`/`\r`/`\t`/control embebido
    // NO debe corromper el layout de 106 columnas ni partir el registro.

    private function baseValidos(array $extra = []): array
    {
        return array_merge([
            'CLUES' => 'MCIMB005225',
            'CURPPACIENTE' => 'PUVL670102HOCRSS01',
            'FECHACONSULTA' => '01/10/2024',
            'CODIGOCIEDIAGNOSTICO1' => 'R300',
        ], $extra);
    }

    public function test_salto_de_linea_en_un_valor_no_parte_el_registro(): void
    {
        $line = $this->exporter->execute($this->baseValidos([
            'NOMBRE' => "JUAN\nPEREZ",       // salto de línea embebido (cruft de migración)
        ]));

        // El registro sigue siendo UNA sola línea con 106 columnas.
        $this->assertStringNotContainsString("\n", $line);
        $this->assertStringNotContainsString("\r", $line);
        $cols = explode('|', $line);
        $this->assertCount(106, $cols);
        $this->assertSame('JUAN PEREZ', $cols[9]); // NOMBRE saneado a un espacio
    }

    public function test_document_con_valor_multilinea_mantiene_una_linea_por_consulta(): void
    {
        $sucia = $this->baseValidos(['NOMBRE' => "MARIA\r\nDE LA\r\nLUZ"]);
        $limpia = $this->baseValidos(['NOMBRE' => 'PEDRO']);

        $doc = $this->exporter->document([$sucia, $limpia]);
        $lines = explode("\n", trim($doc));

        // header + 2 consultas = 3 líneas EXACTAS (el multilinea no infló el conteo).
        $this->assertCount(3, $lines);
        $this->assertCount(106, explode('|', $lines[1]));
        $this->assertCount(106, explode('|', $lines[2]));
        $this->assertSame('MARIA DE LA LUZ', explode('|', $lines[1])[9]);
    }

    public function test_tabs_y_controles_se_colapsan_a_un_espacio_y_recorta(): void
    {
        $line = $this->exporter->execute($this->baseValidos([
            'NOMBREPRESTADOR' => " DR.\tGREGORY\x00HOUSE ", // tab, NUL y espacios de borde
        ]));
        $cols = explode('|', $line);
        $this->assertSame('DR. GREGORY HOUSE', $cols[3]); // NOMBREPRESTADOR (idx 3; REFERIDOPOR es catálogo numérico, var 101)
    }

    public function test_valor_de_solo_controles_cae_al_centinela(): void
    {
        $line = $this->exporter->execute($this->baseValidos([
            'SEGUNDOAPELLIDO' => "\r\n\t", // solo cruft → equivalente a ausente
        ]));
        $cols = explode('|', $line);
        $this->assertSame('-1', $cols[11]); // SEGUNDOAPELLIDO → centinela
    }

    public function test_requerido_que_queda_vacio_tras_saneo_lanza(): void
    {
        // CLUES con solo caracteres de control → vacío tras saneo → REQUIRED vacío.
        $this->expectException(InvalidArgumentException::class);
        $this->exporter->execute($this->baseValidos(['CLUES' => "\r\n"]));
    }

    public function test_el_guard_del_delimitador_pipe_sigue_lanzando_no_lo_sanea(): void
    {
        // Regresión: el `|` NO se colapsa como whitespace; sigue siendo fail-safe.
        $this->expectException(InvalidArgumentException::class);
        $this->exporter->execute($this->baseValidos(['NOMBRE' => 'A|B']));
    }

    public function test_acentos_utf8_no_se_corrompen_al_sanear(): void
    {
        $line = $this->exporter->execute($this->baseValidos(['NOMBRE' => 'JOSÉ MARÍA']));
        $cols = explode('|', $line);
        $this->assertSame('JOSÉ MARÍA', $cols[9]); // multibyte intacto
    }

    // ---- iter #19: archivo del PEC en ANSI (Windows-1252) + CRLF ----
    // El spec GIIS-B015-04-11 (p.49) exige "código de caracteres ANSI"; el
    // ejemplo oficial viene con CRLF. document() da la forma lógica UTF-8/LF;
    // toPecFile()/toAnsiCrlf() producen los bytes fieles al cargador del PEC.

    /** Divide los bytes del PEC en renglones no vacíos (terminador CRLF). */
    private function renglonesPec(string $bytes): array
    {
        return array_values(array_filter(explode("\r\n", $bytes), fn ($l) => $l !== ''));
    }

    public function test_to_pec_file_usa_terminador_crlf_no_lf_suelto(): void
    {
        $doc = $this->exporter->toPecFile([$this->baseValidos(), $this->baseValidos()]);

        // Hay CRLF y NINGÚN LF suelto (cada \n es parte de un \r\n).
        $this->assertStringContainsString("\r\n", $doc);
        $this->assertSame(substr_count($doc, "\n"), substr_count($doc, "\r\n"));

        // header + 2 consultas = 3 renglones, cada uno con 106 columnas.
        $renglones = $this->renglonesPec($doc);
        $this->assertCount(3, $renglones);
        $this->assertSame(self::OFFICIAL_HEADER, $renglones[0]); // encabezado ASCII intacto
        $this->assertCount(106, explode('|', $renglones[1]));
        $this->assertCount(106, explode('|', $renglones[2]));
    }

    public function test_to_pec_file_codifica_acentos_en_ansi_no_utf8(): void
    {
        $doc = $this->exporter->toPecFile([$this->baseValidos([
            'NOMBRE'         => 'MARÍA JOSÉ',
            'PRIMERAPELLIDO' => 'PEÑA',
        ])]);

        // Bytes ANSI/Windows-1252 de un solo byte para Í(0xCD), É(0xC9), Ñ(0xD1).
        $this->assertStringContainsString("\xCD", $doc); // Í
        $this->assertStringContainsString("\xC9", $doc); // É
        $this->assertStringContainsString("\xD1", $doc); // Ñ

        // Y NO las secuencias UTF-8 de dos bytes (mojibake evitado).
        $this->assertStringNotContainsString("\xC3\x8D", $doc); // UTF-8 Í
        $this->assertStringNotContainsString("\xC3\x91", $doc); // UTF-8 Ñ
    }

    public function test_to_pec_file_preserva_las_106_columnas_con_acentos(): void
    {
        // La transcodificación no debe inyectar pipes ni saltos que descuadren.
        $doc = $this->exporter->toPecFile([$this->baseValidos([
            'NOMBRE'          => 'ÑOÑO ÁÉÍÓÚ',
            'PRIMERAPELLIDO'  => 'MUÑOZ',
            'SEGUNDOAPELLIDO' => 'HERNÁNDEZ',
        ])]);

        $renglones = $this->renglonesPec($doc);
        $this->assertCount(2, $renglones); // header + 1
        $this->assertCount(106, explode('|', $renglones[1]));
    }

    public function test_to_ansi_crlf_no_trunca_ante_caracter_no_representable(): void
    {
        // Guion tipográfico y comillas curvas (copy-paste): irreducibles a
        // Windows-1252 estricto. //TRANSLIT no debe abortar y truncar el archivo.
        $utf8 = $this->exporter->document([$this->baseValidos([
            'NOMBREPRESTADOR' => 'DR. «HOUSE» —CARDIO—',
        ])]);
        $doc = $this->exporter->toAnsiCrlf($utf8);

        $this->assertNotSame('', $doc);
        // La estructura de 106 columnas sobrevive (sin pipe/salto inyectado).
        $renglones = $this->renglonesPec($doc);
        $this->assertCount(2, $renglones);
        $this->assertCount(106, explode('|', $renglones[1]));
        // El em-dash UTF-8 (E2 80 94) ya no está: fue transliterado o ignorado.
        $this->assertStringNotContainsString("\xE2\x80\x94", $doc);
    }

    public function test_to_ansi_crlf_normaliza_terminadores_mixtos_sin_duplicar(): void
    {
        // Entrada con LF, CRLF y CR sueltos → salida CRLF uniforme, sin \r\r.
        $out = $this->exporter->toAnsiCrlf("A\nB\r\nC\rD\n");

        $this->assertStringNotContainsString("\r\r", $out);
        $this->assertSame(substr_count($out, "\n"), substr_count($out, "\r\n"));
        $this->assertSame(['A', 'B', 'C', 'D'], $this->renglonesPec($out));
    }

    // ---- iter #20: un carácter que TRANSCODIFICA a `|` no debe descuadrar el TXT ----
    // Verificado empíricamente (PHP 8.5.8 / glibc): iconv('UTF-8','Windows-1252//TRANSLIT', …)
    // transluce varios caracteres a la barra vertical `|` (0x7C). El guard de delimitador
    // de execute() antes solo miraba el UTF-8, así que ese `|` nacía en toAnsiCrlf()
    // DESPUÉS del layout y descuadraba en silencio las 106 columnas de la fila (misma
    // familia de fuga invisible que iter #7/#14/#16/#17/#18/#19). Ahora el guard mira
    // también la forma ANSI del valor.

    public function test_iconv_translit_realmente_transcodifica_a_pipe(): void
    {
        // Ancla de plataforma: documenta POR QUÉ existe el guard iter #20 (mismo
        // nivel de disciplina que el pin de bytes 0xCD/0xC9 de iter #19).
        $this->assertSame('|',  @iconv('UTF-8', 'Windows-1252//TRANSLIT', "\u{FF5C}")); // FULLWIDTH VERTICAL LINE
        $this->assertSame('|',  @iconv('UTF-8', 'Windows-1252//TRANSLIT', "\u{2223}")); // DIVIDES
        // U+2225 → `||` es propio de glibc (PROD, Debian). libiconv (macOS) no lo
        // translitera (devuelve false → respaldo //IGNORE lo descarta, sin `|`), así
        // que el pin solo aplica donde la plataforma realmente lo produce.
        if (ICONV_IMPL === 'glibc') {
            $this->assertSame('||', @iconv('UTF-8', 'Windows-1252//TRANSLIT', "\u{2225}")); // PARALLEL TO (¡dos!)
        }
        $this->assertSame('|',  @iconv('UTF-8', 'Windows-1252//TRANSLIT', "\u{2502}")); // BOX DRAWINGS LIGHT VERTICAL
    }

    public function test_caracter_que_transcodifica_a_pipe_es_rechazado(): void
    {
        // U+FF5C FULLWIDTH VERTICAL LINE en un nombre (copy-paste/mojibake): NO es
        // `|` en UTF-8, así que pasaba el guard viejo; iconv lo vuelve `|` en el TXT.
        $this->expectException(InvalidArgumentException::class);
        $this->exporter->execute($this->baseValidos(['NOMBRE' => "MARIA\u{FF5C}JOSE"]));
    }

    public function test_caracter_que_transcodifica_a_doble_pipe_es_rechazado(): void
    {
        // U+2225 PARALLEL TO → `||`: inyectaría DOS columnas de más (glibc/PROD).
        if (ICONV_IMPL !== 'glibc') {
            $this->markTestSkipped('Esta iconv (' . ICONV_IMPL . ') no translitera U+2225 a `||`; la invariante la cubre test_to_pec_file_nunca_gana_un_pipe_por_transcodificacion.');
        }
        $this->expectException(InvalidArgumentException::class);
        $this->exporter->execute($this->baseValidos(['NOMBREPRESTADOR' => "A\u{2225}B"]));
    }

    public function test_box_drawing_vertical_que_transcodifica_a_pipe_es_rechazado(): void
    {
        // U+2502 BOX DRAWINGS LIGHT VERTICAL: cruft típico de notas ASCII-art del legacy.
        $this->expectException(InvalidArgumentException::class);
        $this->exporter->execute($this->baseValidos(['SEGUNDOAPELLIDO' => "COL\u{2502}COL"]));
    }

    public function test_acentos_normales_no_disparan_el_guard_ansi(): void
    {
        // Regresión: el guard ANSI NO debe rechazar datos acentuados legítimos
        // (á/é/í/ó/ú/ñ NO transcodifican a `|`).
        $line = $this->exporter->execute($this->baseValidos([
            'NOMBRE'          => 'MARÍA JOSÉ',
            'PRIMERAPELLIDO'  => 'PEÑA',
            'SEGUNDOAPELLIDO' => 'MUÑOZ',
        ]));
        $this->assertCount(106, explode('|', $line));
    }

    public function test_to_pec_file_nunca_gana_un_pipe_por_transcodificacion(): void
    {
        // Prueba de fin: una fila con un carácter que translitera a `|` NUNCA llega
        // silenciosamente al archivo — el guard la rechaza antes (fail-safe por-fila;
        // el comando CLI la omite con warning). Sin el guard el TXT tendría 107 cols.
        $this->expectException(InvalidArgumentException::class);
        $this->exporter->toPecFile([$this->baseValidos(['NOMBRE' => "X\u{FF5C}Y"])]);
    }

    // Guard de clave desconocida (iter #24): una clave fuera del layout de 106
    // variables es un typo del llamador que, sin guard, dejaría el campo real
    // sin fuente y emitiría su centinela EN SILENCIO — pérdida invisible que el
    // PEC acepta callado (misma familia que #7/#14/#16/#17/#18/#19/#20).

    public function test_clave_desconocida_lanza_en_vez_de_perder_el_dato_en_silencio(): void
    {
        // Typo del llamador: 'CODIGOCIEDIAGNOSTICO_1' en vez de '...1'. Sin el
        // guard, el diagnóstico real se caería al centinela sin que nadie note
        // que se perdió. El guard lo vuelve una falla ruidosa que nombra el campo.
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/CODIGOCIEDIAGNOSTICO_1/');
        $this->exporter->execute($this->baseValidos([
            'CODIGOCIEDIAGNOSTICO_1' => 'R300',
        ]));
    }

    public function test_el_guard_de_clave_desconocida_no_muerde_la_salida_real_del_mapper(): void
    {
        // El único llamador real (BuildSinbaConsultaExternaRowAction) emite un
        // subconjunto ESTRICTO de FIELDS: el guard no debe rechazar ese path.
        // Se alimenta la salida del mapper (expediente mínimo) al exporter: sin
        // excepción y con las 106 columnas del layout (los campos que el mapper
        // no produce caen a su centinela por diseño, no por typo).
        $mapa = (new \App\Domain\Clinical\Actions\BuildSinbaConsultaExternaRowAction())
            ->execute([
                'establecimiento' => ['clues' => 'MCIMB005225'],
                'paciente'        => ['curp' => 'PUVL670102HOCRSS01'],
                'consulta'        => ['fecha' => '2024-10-01'],
                'diagnosticos'    => [['cie10' => 'R300', 'is_primary' => true]],
            ]);

        // Toda clave del mapper pertenece al layout (no dispara el guard).
        $this->assertSame(
            [],
            array_diff(array_keys($mapa), ExportConsultaExternaSinbaAction::FIELDS)
        );

        $line = $this->exporter->execute($mapa);
        $this->assertCount(106, explode('|', $line));
    }
}

<?php

namespace Tests\Unit\Clinical;

use App\Domain\Clinical\Actions\BuildSinbaConsultaExternaRowAction;
use App\Domain\Clinical\Actions\ExportConsultaExternaSinbaAction;
use PHPUnit\Framework\TestCase;

/**
 * Mapper expediente → map SINBA (GIIS-B015-04-11, Consulta Externa). Sin BD: el
 * Action es un transformador puro. Verifica las derivaciones SINBA-específicas
 * y la integración con {@see ExportConsultaExternaSinbaAction}.
 */
class BuildSinbaConsultaExternaRowTest extends TestCase
{
    private BuildSinbaConsultaExternaRowAction $mapper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mapper = new BuildSinbaConsultaExternaRowAction();
    }

    /** Expediente mínimo pero completo para los REQUIRED del layout. */
    private function expedienteBase(): array
    {
        return [
            'establecimiento' => ['clues' => 'MCIMB005225'],
            'paciente' => [
                'curp' => 'PUVL670102HOCRSS01',
                'nombre' => 'LUIS FRANCISCO',
                'primer_apellido' => 'PUERTAS',
                'segundo_apellido' => 'VASQUEZ',
                'fecha_nacimiento' => '1967-01-02',
                'sexo_biologico' => 'M',
            ],
            'consulta' => ['fecha' => '2024-10-01'],
            'diagnosticos' => [
                ['cie10' => 'R300'],
            ],
        ];
    }

    public function test_fechas_se_reformatean_a_dd_mm_aaaa(): void
    {
        $map = $this->mapper->execute($this->expedienteBase());

        $this->assertSame('02/01/1967', $map['FECHANACIMIENTO']);
        $this->assertSame('01/10/2024', $map['FECHACONSULTA']);
    }

    public function test_fecha_nacimiento_se_deriva_de_la_curp_cuando_falta_explicita(): void
    {
        // Sin fecha_nacimiento explícita: se deriva de las posiciones 5-10 de la
        // CURP. Ancla del ejemplo oficial: PUVL670102… → 02/01/1967 (siglo XX por
        // la posición 17 = '0', dígito).
        $exp = $this->expedienteBase();
        unset($exp['paciente']['fecha_nacimiento']);
        $this->assertSame('02/01/1967', $this->mapper->execute($exp)['FECHANACIMIENTO']);
    }

    public function test_fecha_nacimiento_curp_desambigua_siglo_XXI_por_la_posicion_17(): void
    {
        // Posición 17 = letra ('C') → nacido en 2000s. CURP de menor de edad:
        // MAXG080915HNERXBC2 → 15/09/2008.
        $exp = $this->expedienteBase();
        unset($exp['paciente']['fecha_nacimiento']);
        $exp['paciente']['curp'] = 'MAXG080915HNERXBC2';
        $this->assertSame('15/09/2008', $this->mapper->execute($exp)['FECHANACIMIENTO']);
    }

    public function test_fecha_nacimiento_explicita_gana_sobre_la_derivada_de_curp(): void
    {
        // El expediente base trae fecha_nacimiento '1967-01-02' y una CURP OC;
        // el valor explícito manda aunque la CURP fuera derivable.
        $map = $this->mapper->execute($this->expedienteBase());
        $this->assertSame('02/01/1967', $map['FECHANACIMIENTO']);
    }

    public function test_fecha_nacimiento_null_si_curp_corta_o_fecha_imposible(): void
    {
        // CURP sin la posición 17 → no se puede desambiguar siglo → null.
        $corta = $this->expedienteBase();
        unset($corta['paciente']['fecha_nacimiento']);
        $corta['paciente']['curp'] = 'PUVL670102HOC'; // 13 chars, sin posición 17
        $this->assertNull($this->mapper->execute($corta)['FECHANACIMIENTO']);

        // Fecha calendario imposible (mes 13) → null, no se fabrica.
        $mala = $this->expedienteBase();
        unset($mala['paciente']['fecha_nacimiento']);
        $mala['paciente']['curp'] = 'PUVL671302HOCRSS01'; // mm=13
        $this->assertNull($this->mapper->execute($mala)['FECHANACIMIENTO']);
    }

    public function test_sexocurp_se_deriva_de_la_posicion_11_de_la_curp(): void
    {
        // ...H... (Hombre) → 1
        $hombre = $this->mapper->execute($this->expedienteBase());
        $this->assertSame('1', $hombre['SEXOCURP']);

        // ...M... (Mujer) → 2
        $exp = $this->expedienteBase();
        $exp['paciente']['curp'] = 'GOMB900505MOCPNN01';
        $mujer = $this->mapper->execute($exp);
        $this->assertSame('2', $mujer['SEXOCURP']);
    }

    public function test_sexocurp_null_si_la_curp_es_corta_o_invalida(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['curp'] = 'ABC';
        $this->assertNull($this->mapper->execute($exp)['SEXOCURP']);
    }

    public function test_entidad_nacimiento_se_deriva_de_la_curp_anclas_del_ejemplo_oficial(): void
    {
        // Anclas verificadas contra CEX-EJEMPLOS-2410.txt (posiciones 12-13 → INEGI).
        $casos = [
            'PUVL670102HOCRSS01' => '20', // OC → Oaxaca
            'VXGA920313MGRRTB10' => '12', // GR → Guerrero
            'MAXG080915HNERXBC2' => '88', // NE → Nacido en el Extranjero
        ];

        foreach ($casos as $curp => $esperado) {
            $exp = $this->expedienteBase();
            $exp['paciente']['curp'] = $curp;
            $this->assertSame(
                $esperado,
                $this->mapper->execute($exp)['ENTIDADNACIMIENTO'],
                "CURP {$curp} debía mapear a entidad INEGI {$esperado}"
            );
        }
    }

    public function test_entidad_nacimiento_explicita_gana_sobre_la_derivada_de_curp(): void
    {
        $exp = $this->expedienteBase();               // CURP OC → derivaría '20'
        $exp['paciente']['entidad_nacimiento'] = '08'; // Chihuahua provisto por el llamador
        $this->assertSame('08', $this->mapper->execute($exp)['ENTIDADNACIMIENTO']);
    }

    public function test_entidad_nacimiento_null_si_curp_corta_o_codigo_desconocido(): void
    {
        $corta = $this->expedienteBase();
        $corta['paciente']['curp'] = 'PUVL670102H'; // sin posiciones 12-13
        $this->assertNull($this->mapper->execute($corta)['ENTIDADNACIMIENTO']);

        $desconocida = $this->expedienteBase();
        $desconocida['paciente']['curp'] = 'PUVL670102HZZRSS01'; // 'ZZ' no es entidad
        $this->assertNull($this->mapper->execute($desconocida)['ENTIDADNACIMIENTO']);
    }

    public function test_pais_nacimiento_nacional_se_deriva_a_mexico_142_desde_la_curp(): void
    {
        // Anclas del ejemplo oficial: toda CURP con entidad 01-32 → PAISNACPACIENTE=142.
        $casos = [
            'PUVL670102HOCRSS01', // OC (20) → nacional
            'VXGA920313MGRRTB10', // GR (12) → nacional
            'CALJ700507MNTXXX01', // NT (18) → nacional
        ];

        foreach ($casos as $curp) {
            $exp = $this->expedienteBase();
            $exp['paciente']['curp'] = $curp;
            $this->assertSame(
                '142',
                $this->mapper->execute($exp)['PAISNACPACIENTE'],
                "CURP {$curp} (entidad nacional) debía mapear a México (142)"
            );
        }
    }

    public function test_pais_nacimiento_null_si_la_curp_es_extranjera_NE(): void
    {
        // NE → ENTIDADNACIMIENTO=88; la sola CURP no dice el país (en el ejemplo
        // oficial esas filas traen 182/59). No se inventa: null → centinela -1.
        $exp = $this->expedienteBase();
        $exp['paciente']['curp'] = 'MAXG080915HNERXBC2';
        $this->assertNull($this->mapper->execute($exp)['PAISNACPACIENTE']);
    }

    public function test_pais_nacimiento_explicito_gana_sobre_la_derivada_de_curp(): void
    {
        // Paciente extranjero: el llamador resuelve el país; gana sobre el null derivado.
        $exp = $this->expedienteBase();
        $exp['paciente']['curp'] = 'MAXG080915HNERXBC2'; // NE → derivaría null
        $exp['paciente']['pais_nacimiento'] = '182';
        $this->assertSame('182', $this->mapper->execute($exp)['PAISNACPACIENTE']);
    }

    public function test_pais_nacimiento_null_si_curp_corta_o_codigo_desconocido(): void
    {
        $corta = $this->expedienteBase();
        $corta['paciente']['curp'] = 'PUVL670102H'; // sin posiciones 12-13
        $this->assertNull($this->mapper->execute($corta)['PAISNACPACIENTE']);

        $desconocida = $this->expedienteBase();
        $desconocida['paciente']['curp'] = 'PUVL670102HZZRSS01'; // 'ZZ' no es entidad
        $this->assertNull($this->mapper->execute($desconocida)['PAISNACPACIENTE']);
    }

    public function test_pais_nacimiento_prestador_nacional_se_deriva_a_mexico_142(): void
    {
        // Ancla del ejemplo oficial (fila 1): prestador LOSD900505MOCPNN01 (OC,
        // entidad 20) → PAISNACIMIENTO=142.
        $exp = $this->expedienteBase();
        $exp['prestador'] = ['curp' => 'LOSD900505MOCPNN01', 'nombre' => 'DANIELA'];
        $this->assertSame('142', $this->mapper->execute($exp)['PAISNACIMIENTO']);
    }

    public function test_pais_nacimiento_prestador_null_si_curp_extranjera_NE(): void
    {
        // Ancla del ejemplo oficial (fila 2): prestador SOXT870925MNESXR04 (NE) →
        // clave extranjera 11 NO derivable de la sola CURP → null (centinela -1);
        // el llamador puede pasar el valor explícito.
        $exp = $this->expedienteBase();
        $exp['prestador'] = ['curp' => 'SOXT870925MNESXR04'];
        $this->assertNull($this->mapper->execute($exp)['PAISNACIMIENTO']);

        $exp['prestador']['pais_nacimiento'] = '11';
        $this->assertSame('11', $this->mapper->execute($exp)['PAISNACIMIENTO']);
    }

    public function test_segundo_apellido_prestador_ausente_se_emite_como_XX(): void
    {
        // Ancla del ejemplo oficial (fila 2): prestador MA. TERESA SOSA XX.
        $exp = $this->expedienteBase();
        $exp['prestador'] = ['curp' => 'SOXT870925MNESXR04', 'nombre' => 'MA. TERESA', 'primer_apellido' => 'SOSA'];
        $this->assertSame('XX', $this->mapper->execute($exp)['SEGUNDOAPELLIDOPRESTADOR']);

        // Presente → passthrough (fila 1: LOPEZ SANCHEZ).
        $exp['prestador']['segundo_apellido'] = 'SANCHEZ';
        $this->assertSame('SANCHEZ', $this->mapper->execute($exp)['SEGUNDOAPELLIDOPRESTADOR']);
    }

    public function test_sexo_biologico_M_es_masculino_1_y_F_es_femenino_2(): void
    {
        $m = $this->mapper->execute($this->expedienteBase());
        $this->assertSame('1', $m['SEXOBIOLOGICO']); // EXCLIE M = Masculino

        $exp = $this->expedienteBase();
        $exp['paciente']['sexo_biologico'] = 'F';
        $this->assertSame('2', $this->mapper->execute($exp)['SEXOBIOLOGICO']);
    }

    public function test_sexo_biologico_ausente_hace_fallback_al_sexo_de_la_curp(): void
    {
        // Sin sexo_biologico clínico: se usa el sexo de la CURP (posición 11).
        // Ancla del ejemplo oficial: PUVL670102H… (H) → SEXOBIOLOGICO=1.
        $exp = $this->expedienteBase();
        unset($exp['paciente']['sexo_biologico']);
        $this->assertSame('1', $this->mapper->execute($exp)['SEXOBIOLOGICO']);

        // Segunda fila del ejemplo oficial: MAXG080915H… (H) → 1.
        $exp['paciente']['curp'] = 'MAXG080915HNERXBC2';
        $this->assertSame('1', $this->mapper->execute($exp)['SEXOBIOLOGICO']);

        // CURP de mujer sin dato clínico → 2.
        $exp['paciente']['curp'] = 'LOSD900505MOCPNN01';
        $this->assertSame('2', $this->mapper->execute($exp)['SEXOBIOLOGICO']);
    }

    public function test_sexo_biologico_clinico_gana_sobre_el_fallback_de_curp(): void
    {
        // CURP de hombre (H) pero dato clínico F: el valor clínico gana → 2.
        $exp = $this->expedienteBase();
        $exp['paciente']['curp'] = 'PUVL670102HOCRSS01';
        $exp['paciente']['sexo_biologico'] = 'F';
        $this->assertSame('2', $this->mapper->execute($exp)['SEXOBIOLOGICO']);
    }

    public function test_sexo_biologico_null_si_no_hay_dato_clinico_ni_curp_valida(): void
    {
        // Sin dato clínico y CURP demasiado corta para la posición 11 → null
        // (el exporter emite -1; no se arriesga una codificación de sexo).
        $exp = $this->expedienteBase();
        unset($exp['paciente']['sexo_biologico']);
        $exp['paciente']['curp'] = 'PUVL67';
        $this->assertNull($this->mapper->execute($exp)['SEXOBIOLOGICO']);
    }

    public function test_segundo_apellido_ausente_se_emite_como_XX(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['segundo_apellido'] = '';
        $this->assertSame('XX', $this->mapper->execute($exp)['SEGUNDOAPELLIDO']);

        unset($exp['paciente']['segundo_apellido']);
        $this->assertSame('XX', $this->mapper->execute($exp)['SEGUNDOAPELLIDO']);
    }

    public function test_segundo_apellido_solo_invisibles_se_emite_como_XX(): void
    {
        // iter #23: NBSP/ZWSP/BOP/soft-hyphen sueltos sobreviven a trim() y se
        // colaban al TXT en vez del centinela "XX". Ahora → "XX" (paciente y
        // prestador, vars 12 y 6). Misma familia de invisibles que iter #21/#22.
        foreach (["\u{00A0}", "\u{200B}", "\u{FEFF}", "\u{00AD}", "\u{00A0}\u{200B} \u{00A0}"] as $invisible) {
            $exp = $this->expedienteBase();
            $exp['paciente']['segundo_apellido'] = $invisible;
            $this->assertSame('XX', $this->mapper->execute($exp)['SEGUNDOAPELLIDO'], 'paciente: '.bin2hex($invisible));

            $exp2 = $this->expedienteBase();
            $exp2['prestador'] = ['curp' => 'SOXT870925MNESXR04', 'nombre' => 'MA. TERESA', 'primer_apellido' => 'SOSA', 'segundo_apellido' => $invisible];
            $this->assertSame('XX', $this->mapper->execute($exp2)['SEGUNDOAPELLIDOPRESTADOR'], 'prestador: '.bin2hex($invisible));
        }
    }

    public function test_segundo_apellido_conserva_espacios_internos_de_apellidos_compuestos(): void
    {
        // El recorte de invisibles es SOLO de los extremos: los espacios internos
        // de un apellido compuesto son legítimos y deben preservarse intactos.
        $exp = $this->expedienteBase();
        $exp['paciente']['segundo_apellido'] = 'DE LA CRUZ';
        $this->assertSame('DE LA CRUZ', $this->mapper->execute($exp)['SEGUNDOAPELLIDO']);
    }

    public function test_segundo_apellido_recorta_invisibles_de_los_extremos(): void
    {
        // Un apellido real con un invisible pegado en un extremo (copy-paste)
        // no debe arrastrar ese carácter al TXT; el valor interno queda intacto.
        $exp = $this->expedienteBase();
        $exp['paciente']['segundo_apellido'] = "\u{00A0}GARCIA\u{200B}";
        $this->assertSame('GARCIA', $this->mapper->execute($exp)['SEGUNDOAPELLIDO']);

        // Compuesto con invisibles en los extremos: extremos recortados, espacio
        // interno preservado.
        $exp['paciente']['segundo_apellido'] = "\u{FEFF}DE LA O\u{00A0}";
        $this->assertSame('DE LA O', $this->mapper->execute($exp)['SEGUNDOAPELLIDO']);
    }

    public function test_nombre_y_primer_apellido_del_paciente_recortan_invisibles_de_los_extremos(): void
    {
        // iter #26: NOMBRE/PRIMERAPELLIDO son campos de identidad REQUERIDOS que
        // se pasaban CRUDOS al map. El saneo del exporter es ASCII (controles C0 +
        // espacios), NO toca los invisibles Unicode (NBSP/ZWSP/BOM), así que un
        // invisible pegado por copy-paste o relleno CHAR del legacy se colaba al
        // TXT. Ahora se recortan los extremos preservando los espacios internos.
        $exp = $this->expedienteBase();
        $exp['paciente']['nombre'] = "\u{00A0}LUIS FRANCISCO\u{200B}";
        $exp['paciente']['primer_apellido'] = "\u{FEFF}PUERTAS\u{00A0}";
        $map = $this->mapper->execute($exp);
        $this->assertSame('LUIS FRANCISCO', $map['NOMBRE']);
        $this->assertSame('PUERTAS', $map['PRIMERAPELLIDO']);
    }

    public function test_nombre_y_primer_apellido_del_prestador_recortan_invisibles(): void
    {
        // Mismo saneo aplicado al prestador (vars 4/5); el punto y el espacio
        // internos de "MA. TERESA" son legítimos y se preservan.
        $exp = $this->expedienteBase();
        $exp['prestador'] = [
            'curp' => 'SOXT870925MNESXR04',
            'nombre' => "\u{200B}MA. TERESA\u{00A0}",
            'primer_apellido' => "\u{00A0}SOSA\u{FEFF}",
            'segundo_apellido' => 'RAMIREZ',
        ];
        $map = $this->mapper->execute($exp);
        $this->assertSame('MA. TERESA', $map['NOMBREPRESTADOR']);
        $this->assertSame('SOSA', $map['PRIMERAPELLIDOPRESTADOR']);
    }

    public function test_nombre_solo_invisibles_cae_al_centinela_no_al_txt(): void
    {
        // Un nombre que es SOLO invisibles nunca fue dato real → null → el
        // exporter emite el centinela -1, en vez de un 0xA0 pegado a un campo de
        // identidad que el PEC acepta en silencio. Discriminante: sin el guard
        // NOMBRE saldría no-null y el invisible llegaría a la línea del TXT.
        $exp = $this->expedienteBase();
        $exp['paciente']['nombre'] = "\u{00A0}\u{200B}\u{FEFF}";
        $map = $this->mapper->execute($exp);
        $this->assertNull($map['NOMBRE']);

        $line = (new ExportConsultaExternaSinbaAction())->execute($map);
        $this->assertStringNotContainsString("\u{00A0}", $line);
        $this->assertStringNotContainsString("\u{200B}", $line);
    }

    public function test_nombre_normal_pasa_intacto_con_espacios_internos(): void
    {
        // Regresión: un nombre normal (sin invisibles en los extremos) no cambia,
        // y los espacios internos de un nombre compuesto se preservan intactos.
        $exp = $this->expedienteBase();
        $exp['paciente']['nombre'] = 'MARIA DE LOS ANGELES';
        $exp['paciente']['primer_apellido'] = 'DE LA CRUZ';
        $map = $this->mapper->execute($exp);
        $this->assertSame('MARIA DE LOS ANGELES', $map['NOMBRE']);
        $this->assertSame('DE LA CRUZ', $map['PRIMERAPELLIDO']);
    }

    public function test_diagnosticos_hacen_fanout_a_tres_slots(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [
            ['cie10' => 'E119', 'confirmacion' => '1'],
            ['cie10' => 'I10X', 'confirmacion' => '2'],
        ];
        $map = $this->mapper->execute($exp);

        $this->assertSame('E119', $map['CODIGOCIEDIAGNOSTICO1']);
        $this->assertSame('1', $map['CONFIRMACIONDIAGNOSTICA1']);
        $this->assertSame('I10X', $map['CODIGOCIEDIAGNOSTICO2']);
        $this->assertSame('2', $map['CONFIRMACIONDIAGNOSTICA2']);
        // Tercer slot vacío → null (el exporter lo emite como -1).
        $this->assertNull($map['CODIGOCIEDIAGNOSTICO3']);
    }

    /**
     * Regresión de layout: el bloque de diagnósticos del GIIS-B015-04-11 es
     * ASIMÉTRICO — dx1 lleva solo CODIGO+CONFIRMACION, pero dx2 y dx3 llevan
     * ADEMÁS un flag PRIMERAVEZDIAGNOSTICO que precede a su código:
     *   idx42 CODIGOCIEDIAGNOSTICO1 · idx43 CONFIRMACIONDIAGNOSTICA1
     *   idx44 PRIMERAVEZDIAGNOSTICO2 · idx45 CODIGOCIEDIAGNOSTICO2 · idx46 CONFIRMACIONDIAGNOSTICA2
     *   idx47 PRIMERAVEZDIAGNOSTICO3 · idx48 CODIGOCIEDIAGNOSTICO3 · idx49 CONFIRMACIONDIAGNOSTICA3
     * (posiciones verificadas 106/106 contra el header oficial del PEC).
     *
     * Este es el bloque más propenso a miscableado silencioso: si el mapper o el
     * exporter corrieran una columna, la CONFIRMACION de un dx caería en la
     * casilla de otro y el envío SINBA quedaría miscodificado SIN error. El guard
     * ancla cada índice al nombre oficial en FIELDS y exige que:
     *  - cada CODIGO/CONFIRMACION aterrice en su columna oficial exacta, y
     *  - PRIMERAVEZDIAGNOSTICO2/3 (que el mapper NUNCA setea — dato no capturado)
     *    caigan al centinela -1, no al valor de una confirmación contigua.
     */
    public function test_bloque_diagnostico_asimetrico_cae_en_las_columnas_oficiales(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [
            ['cie10' => 'E119', 'confirmacion' => '1'],
            ['cie10' => 'I10X', 'confirmacion' => '0'],
            ['cie10' => 'J00X', 'confirmacion' => '1'],
        ];
        $map  = $this->mapper->execute($exp);
        $cols = explode('|', (new ExportConsultaExternaSinbaAction())->execute($map));
        $fields = ExportConsultaExternaSinbaAction::FIELDS;

        // Ancla: los índices son los del layout oficial (nombre en FIELDS).
        $this->assertSame('CODIGOCIEDIAGNOSTICO1', $fields[42]);
        $this->assertSame('CONFIRMACIONDIAGNOSTICA1', $fields[43]);
        $this->assertSame('PRIMERAVEZDIAGNOSTICO2', $fields[44]);
        $this->assertSame('CODIGOCIEDIAGNOSTICO2', $fields[45]);
        $this->assertSame('CONFIRMACIONDIAGNOSTICA2', $fields[46]);
        $this->assertSame('PRIMERAVEZDIAGNOSTICO3', $fields[47]);
        $this->assertSame('CODIGOCIEDIAGNOSTICO3', $fields[48]);
        $this->assertSame('CONFIRMACIONDIAGNOSTICA3', $fields[49]);

        // Cada código y confirmación en su casilla oficial.
        $this->assertSame('E119', $cols[42]);
        $this->assertSame('1',    $cols[43]);
        $this->assertSame('I10X', $cols[45]);
        $this->assertSame('0',    $cols[46]);
        $this->assertSame('J00X', $cols[48]);
        $this->assertSame('1',    $cols[49]);

        // El flag PRIMERAVEZDIAGNOSTICO no lo captura EXCLIE → centinela, NUNCA la
        // confirmación del dx contiguo.
        $this->assertSame('-1', $cols[44]);
        $this->assertSame('-1', $cols[47]);
    }

    public function test_somatometria_se_mapea_a_sus_variables(): void
    {
        $exp = $this->expedienteBase();
        $exp['somatometria'] = [
            'peso' => '70.34', 'talla_cm' => '167',
            'sistolica' => '100', 'diastolica' => '60', 'glucemia' => '97',
        ];
        $map = $this->mapper->execute($exp);

        $this->assertSame('70.34', $map['PESO']);
        $this->assertSame('167', $map['TALLA']);
        $this->assertSame('100', $map['SISTOLICA']);
        $this->assertSame('60', $map['DIASTOLICA']);
        $this->assertSame('97', $map['GLUCEMIA']);
    }

    /**
     * Iteración #16 (2026-08-28) — centinela numérico de somatometría.
     * Un vital numérico legítimo (int, float o string numérica) pasa INTACTO,
     * sin reformateo lossy ("explícito gana").
     */
    public function test_somatometria_valor_numerico_legitimo_pasa_intacto(): void
    {
        $exp = $this->expedienteBase();
        $exp['somatometria'] = [
            'peso' => 70.5,        // float
            'talla_cm' => 167,     // int
            'sistolica' => '120',  // string numérica: representación intacta
            'temperatura' => '36.6',
            'saturacion' => 98,
        ];
        $map = $this->mapper->execute($exp);

        $this->assertSame(70.5, $map['PESO']);
        $this->assertSame(167, $map['TALLA']);
        $this->assertSame('120', $map['SISTOLICA']);
        $this->assertSame('36.6', $map['TEMPERATURA']);
        $this->assertSame(98, $map['SATURACIONOXIGENO']);
    }

    /**
     * Iteración #16 — la basura de expedientes migrados ("N/A", "-", cadena
     * vacía) y las mediciones físicamente imposibles (negativos) NO se filtran
     * crudas: el mapper las lleva a null para que el exporter emita el centinela
     * `-1`. Sin el guard, `?? null` no atrapa `""` ni `"N/A"` (no son null) y el
     * dato basura llegaría al TXT que el PEC valida (pérdida invisible).
     */
    public function test_somatometria_no_numerica_o_negativa_cae_al_centinela(): void
    {
        $exp = $this->expedienteBase();
        $exp['somatometria'] = [
            'peso' => 'N/A',       // texto de relleno legacy
            'talla_cm' => '',      // cadena vacía: `?? null` NO la atrapa
            'sistolica' => '-',    // guion de "sin dato"
            'diastolica' => -5,    // negativo: físicamente imposible
            'glucemia' => 'SIN DATO',
            'fc' => '   ',         // solo espacios
        ];
        $map = $this->mapper->execute($exp);

        $this->assertNull($map['PESO']);
        $this->assertNull($map['TALLA']);
        $this->assertNull($map['SISTOLICA']);
        $this->assertNull($map['DIASTOLICA']);
        $this->assertNull($map['GLUCEMIA']);
        $this->assertNull($map['FRECUENCIACARDIACA']);
    }

    /**
     * Iteración #16 — verificación de que el centinela numérico ATERRIZA en el
     * TXT con el valor CORRECTO por-campo. El exporter ya mapea null/'' a su
     * centinela específico (UNKNOWN_SENTINELS: PESO/TALLA→999, vitales→0), pero
     * NO atrapa la basura no-vacía ("N/A", "-", "SIN DATO"): sin este guard esos
     * strings pasaban CRUDOS al TXT que el PEC valida. Con el guard: un peso
     * basura sale como `999` (centinela de peso del PDF, rango 1-400) — la fila
     * igual exporta, no revienta. Índice resuelto por nombre contra FIELDS.
     */
    public function test_somatometria_centinela_aterriza_en_la_columna_del_txt(): void
    {
        $idxPeso = array_search('PESO', ExportConsultaExternaSinbaAction::FIELDS, true);
        $this->assertNotFalse($idxPeso, 'PESO debe existir en el layout FIELDS');

        $exp = $this->expedienteBase();
        $exp['somatometria'] = ['peso' => 'N/A', 'talla_cm' => '170'];
        $map = $this->mapper->execute($exp);
        $cols = explode('|', (new ExportConsultaExternaSinbaAction())->execute($map));

        $this->assertCount(106, $cols);
        // Peso basura ("N/A", que el exporter NO atrapa) → null en el mapper →
        // centinela por-campo 999 en el TXT (no el string "N/A" crudo).
        $this->assertSame('999', $cols[$idxPeso]);
        // Talla numérica legítima pasa intacta a su columna.
        $idxTalla = array_search('TALLA', ExportConsultaExternaSinbaAction::FIELDS, true);
        $this->assertSame('170', $cols[$idxTalla]);
    }

    public function test_variables_de_programa_no_se_setean_quedan_para_el_centinela(): void
    {
        $map = $this->mapper->execute($this->expedienteBase());

        // El mapper NO inventa valores de Bloque 6; los deja fuera del map.
        $this->assertArrayNotHasKey('INTERVENCIONESSMYA', $map);
        $this->assertArrayNotHasKey('ESQUEMAVACUNACION', $map);
    }

    public function test_integracion_con_el_exporter_produce_linea_valida_de_106_campos(): void
    {
        $exp = $this->expedienteBase();
        $exp['prestador'] = [
            'curp' => 'LOSD900505MOCPNN01', 'nombre' => 'DANIELA',
            'primer_apellido' => 'LOPEZ', 'segundo_apellido' => 'SANCHEZ',
        ];
        $exp['consulta']['visit_kind'] = 'PRIMERA_VEZ';
        $map = $this->mapper->execute($exp);
        $line = (new ExportConsultaExternaSinbaAction())->execute($map);

        $cols = explode('|', $line);
        $this->assertCount(106, $cols);

        // Posiciones clave del layout oficial.
        $this->assertSame('MCIMB005225', $cols[0]);       // CLUES (required)
        $this->assertSame('142', $cols[1]);                // PAISNACIMIENTO (prestador OC→142 desde CURP)
        $this->assertSame('SANCHEZ', $cols[5]);            // SEGUNDOAPELLIDOPRESTADOR
        $this->assertSame('PUVL670102HOCRSS01', $cols[8]); // CURPPACIENTE (required)
        $this->assertSame('VASQUEZ', $cols[11]);           // SEGUNDOAPELLIDO
        $this->assertSame('02/01/1967', $cols[12]);        // FECHANACIMIENTO
        $this->assertSame('20', $cols[14]);                // ENTIDADNACIMIENTO (OC→Oaxaca desde CURP)
        $this->assertSame('1', $cols[15]);                 // SEXOCURP
        $this->assertSame('01/10/2024', $cols[23]);        // FECHACONSULTA (required)
        $this->assertSame('0', $cols[41]);                 // RELACIONTEMPORAL (PRIMERA_VEZ→0)
        $this->assertSame('R300', $cols[42]);              // CODIGOCIEDIAGNOSTICO1 (required)
        // Variable de programa no capturada → centinela.
        $this->assertSame('-1', $cols[50]);                // INTERVENCIONESSMYA
    }

    /**
     * Regresión: CURP con espacios de relleno (endémico en datos migrados del
     * legacy — columnas CHAR de FileMaker/MySQL). Sin el saneo, substr() leería
     * posiciones corridas y toda derivación caería a -1 en silencio.
     */
    public function test_curp_con_espacios_de_relleno_deriva_igual_que_la_limpia(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['curp'] = "  PUVL670102HOCRSS01  ";  // padding de CHAR
        // Se fuerza la derivación: sin fecha/sexo explícitos.
        unset($exp['paciente']['fecha_nacimiento'], $exp['paciente']['sexo_biologico']);
        $map = $this->mapper->execute($exp);

        $this->assertSame('02/01/1967', $map['FECHANACIMIENTO']);
        $this->assertSame('1', $map['SEXOCURP']);
        $this->assertSame('1', $map['SEXOBIOLOGICO']);        // fallback a CURP
        $this->assertSame('20', $map['ENTIDADNACIMIENTO']);   // OC → Oaxaca
        $this->assertSame('142', $map['PAISNACPACIENTE']);    // nacional
    }

    /** Regresión: CURP en minúsculas deriva igual (normalizeCurp la sube). */
    public function test_curp_en_minusculas_deriva_igual_que_en_mayusculas(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['curp'] = 'puvl670102hocrss01';
        unset($exp['paciente']['fecha_nacimiento'], $exp['paciente']['sexo_biologico']);
        $map = $this->mapper->execute($exp);

        $this->assertSame('02/01/1967', $map['FECHANACIMIENTO']);
        $this->assertSame('1', $map['SEXOCURP']);
        $this->assertSame('20', $map['ENTIDADNACIMIENTO']);
        $this->assertSame('142', $map['PAISNACPACIENTE']);
    }

    /** CURP que queda vacía tras el trim → null en todas las derivaciones. */
    public function test_curp_solo_espacios_no_deriva_nada(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['curp'] = '     ';
        unset($exp['paciente']['fecha_nacimiento'], $exp['paciente']['sexo_biologico']);
        $map = $this->mapper->execute($exp);

        $this->assertNull($map['FECHANACIMIENTO']);
        $this->assertNull($map['SEXOCURP']);
        $this->assertNull($map['SEXOBIOLOGICO']);
        $this->assertNull($map['ENTIDADNACIMIENTO']);
        $this->assertNull($map['PAISNACPACIENTE']);
    }

    /**
     * Regresión iter #21: un espacio EN MEDIO de la CURP (no solo en los
     * extremos) corría todas las posiciones de substr() y tumbaba en silencio
     * las 4 derivaciones. El saneo ahora quita TODO espacio, no solo el trim.
     */
    public function test_curp_con_espacio_interno_deriva_igual_que_la_limpia(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['curp'] = 'PUVL670102 HOCRSS01'; // espacio interno
        unset($exp['paciente']['fecha_nacimiento'], $exp['paciente']['sexo_biologico']);
        $map = $this->mapper->execute($exp);

        $this->assertSame('02/01/1967', $map['FECHANACIMIENTO']);
        $this->assertSame('1', $map['SEXOCURP']);
        $this->assertSame('1', $map['SEXOBIOLOGICO']);      // fallback a CURP
        $this->assertSame('20', $map['ENTIDADNACIMIENTO']); // OC → Oaxaca
        $this->assertSame('142', $map['PAISNACPACIENTE']);  // nacional
    }

    /**
     * Regresión iter #21: caracteres invisibles Unicode (NBSP, zero-width space)
     * en medio de la CURP —típicos de copy-paste y de exportaciones legacy— se
     * eliminan igual que un espacio ASCII; la derivación se recupera intacta.
     */
    public function test_curp_con_invisibles_unicode_internos_deriva_igual(): void
    {
        $exp = $this->expedienteBase();
        // NBSP (U+00A0) y ZERO WIDTH SPACE (U+200B) incrustados en la CURP.
        $exp['paciente']['curp'] = "PUVL\u{200B}670102HOC\u{00A0}RSS01";
        unset($exp['paciente']['fecha_nacimiento'], $exp['paciente']['sexo_biologico']);
        $map = $this->mapper->execute($exp);

        $this->assertSame('02/01/1967', $map['FECHANACIMIENTO']);
        $this->assertSame('1', $map['SEXOCURP']);
        $this->assertSame('20', $map['ENTIDADNACIMIENTO']);
        $this->assertSame('142', $map['PAISNACPACIENTE']);
    }

    /** iter #21: CURP compuesta solo de invisibles Unicode → null (como el trim). */
    public function test_curp_solo_invisibles_unicode_no_deriva_nada(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['curp'] = "\u{00A0}\u{200B}\u{FEFF}"; // NBSP + ZWSP + BOM
        unset($exp['paciente']['fecha_nacimiento'], $exp['paciente']['sexo_biologico']);
        $map = $this->mapper->execute($exp);

        $this->assertNull($map['FECHANACIMIENTO']);
        $this->assertNull($map['SEXOCURP']);
        $this->assertNull($map['ENTIDADNACIMIENTO']);
        $this->assertNull($map['PAISNACPACIENTE']);
    }

    /**
     * Regresión iter #21 (fail-safe): una CURP con un byte Latin-1 suelto (UTF-8
     * inválido, endémico en dumps legacy) haría que preg_replace('/u') devolviera
     * null. El saneo cae entonces a un strip ASCII para NO perder la CURP entera:
     * el prefijo válido de 18 posiciones sigue derivando; el byte extra se ignora.
     */
    public function test_curp_con_byte_latin1_invalido_conserva_las_derivaciones(): void
    {
        $exp = $this->expedienteBase();
        // Espacio interno (ASCII) + byte 0xF1 crudo (ñ Latin-1) => UTF-8 inválido.
        $exp['paciente']['curp'] = "PUVL670102 HOCRSS01\xF1";
        unset($exp['paciente']['fecha_nacimiento'], $exp['paciente']['sexo_biologico']);
        $map = $this->mapper->execute($exp);

        $this->assertSame('02/01/1967', $map['FECHANACIMIENTO']);
        $this->assertSame('1', $map['SEXOCURP']);
        $this->assertSame('20', $map['ENTIDADNACIMIENTO']);
        $this->assertSame('142', $map['PAISNACPACIENTE']);
    }

    /**
     * RELACIONTEMPORAL (var 42) se deriva de `consultations.visit_kind`:
     * PRIMERA_VEZ→'0', SUBSECUENTE→'1', semántica idéntica al catálogo SINBA
     * "0 – PRIMERA VEZ"/"1 – SUBSECUENTE" (spec GIIS-B015-04-11.pdf var 42).
     */
    public function test_relacion_temporal_se_deriva_del_visit_kind(): void
    {
        $exp = $this->expedienteBase();

        $exp['consulta']['visit_kind'] = 'PRIMERA_VEZ';
        $this->assertSame('0', $this->mapper->execute($exp)['RELACIONTEMPORAL']);

        $exp['consulta']['visit_kind'] = 'SUBSECUENTE';
        $this->assertSame('1', $this->mapper->execute($exp)['RELACIONTEMPORAL']);

        // Robustez ante datos migrados: minúsculas/espacios se sanean igual.
        $exp['consulta']['visit_kind'] = ' subsecuente ';
        $this->assertSame('1', $this->mapper->execute($exp)['RELACIONTEMPORAL']);
    }

    /** El valor SINBA explícito del llamador gana sobre la derivación. */
    public function test_relacion_temporal_explicita_gana_sobre_el_visit_kind(): void
    {
        $exp = $this->expedienteBase();
        $exp['consulta']['visit_kind'] = 'PRIMERA_VEZ';   // derivaría 0
        $exp['consulta']['relacion_temporal'] = '1';       // pero el llamador manda 1

        $this->assertSame('1', $this->mapper->execute($exp)['RELACIONTEMPORAL']);
    }

    /** Sin visit_kind ni valor explícito, y visit_kind desconocido → null (-1). */
    public function test_relacion_temporal_null_sin_fuente_o_valor_desconocido(): void
    {
        $exp = $this->expedienteBase();
        // consulta base no trae visit_kind.
        $this->assertNull($this->mapper->execute($exp)['RELACIONTEMPORAL']);

        $exp['consulta']['visit_kind'] = 'URGENCIA';       // fuera del ENUM
        $this->assertNull($this->mapper->execute($exp)['RELACIONTEMPORAL']);
    }

    // ---- CONFIRMACIONDIAGNOSTICA (var 44/47/50) — reglas del spec GIIS-B015 ----

    /**
     * Sin las marcas del catálogo DGIS DIAGNOSTICO_SIS (es_infantil/es_cronico),
     * la confirmación NO es derivable → null (el exporter emite -1). Es el
     * comportamiento histórico de passthrough: nada cambia para el llamador que
     * no resuelve el catálogo.
     */
    public function test_confirmacion_dx_null_sin_marcas_de_catalogo(): void
    {
        $map = $this->mapper->execute($this->expedienteBase());
        $this->assertNull($map['CONFIRMACIONDIAGNOSTICA1']);
    }

    /** El valor explícito del llamador gana sobre la regla. */
    public function test_confirmacion_dx_explicita_gana_sobre_la_regla(): void
    {
        $exp = $this->expedienteBase();
        // Marca de catálogo que derivaría '1', pero el llamador manda '0'.
        $exp['paciente']['edad'] = 10;
        $exp['diagnosticos'][0] = ['cie10' => 'E119', 'es_infantil' => true, 'confirmacion' => '0'];

        $this->assertSame('0', $this->mapper->execute($exp)['CONFIRMACIONDIAGNOSTICA1']);
    }

    /** Regla (a): menor de 18 + CIE marcado infantil → '1'. */
    public function test_confirmacion_dx_infantil_menor_de_18(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['edad'] = 5;
        $exp['diagnosticos'][0] = ['cie10' => 'A090', 'es_infantil' => true, 'es_cronico' => false];

        $this->assertSame('1', $this->mapper->execute($exp)['CONFIRMACIONDIAGNOSTICA1']);
    }

    /** Regla (a) NO aplica a los 18+: mismo dx infantil a los 18 → '0'. */
    public function test_confirmacion_dx_infantil_a_los_18_no_confirma(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['edad'] = 18;
        $exp['diagnosticos'][0] = ['cie10' => 'A090', 'es_infantil' => true, 'es_cronico' => false];

        $this->assertSame('0', $this->mapper->execute($exp)['CONFIRMACIONDIAGNOSTICA1']);
    }

    /** Regla (b): crónico + PRIMERA_VEZ (relacionTemporal 0) + edad ≥ 20 → '1'. */
    public function test_confirmacion_dx_cronico_primera_vez_mayor_de_20(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['edad'] = 55;
        $exp['consulta']['visit_kind'] = 'PRIMERA_VEZ';
        $exp['diagnosticos'][0] = ['cie10' => 'E119', 'es_infantil' => false, 'es_cronico' => true];

        $this->assertSame('1', $this->mapper->execute($exp)['CONFIRMACIONDIAGNOSTICA1']);
    }

    /** Regla (b) exige PRIMERA_VEZ: el mismo crónico SUBSECUENTE → '0'. */
    public function test_confirmacion_dx_cronico_subsecuente_no_confirma(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['edad'] = 55;
        $exp['consulta']['visit_kind'] = 'SUBSECUENTE';   // relacionTemporal 1
        $exp['diagnosticos'][0] = ['cie10' => 'E119', 'es_infantil' => false, 'es_cronico' => true];

        $this->assertSame('0', $this->mapper->execute($exp)['CONFIRMACIONDIAGNOSTICA1']);
    }

    /** Las edades 18-19 no caen en (a) ni en (b): crónico primera vez a los 19 → '0'. */
    public function test_confirmacion_dx_edad_19_no_confirma(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['edad'] = 19;
        $exp['consulta']['visit_kind'] = 'PRIMERA_VEZ';
        $exp['diagnosticos'][0] = ['cie10' => 'E119', 'es_infantil' => false, 'es_cronico' => true];

        $this->assertSame('0', $this->mapper->execute($exp)['CONFIRMACIONDIAGNOSTICA1']);
    }

    /**
     * Edad derivada de FECHANACIMIENTO + FECHACONSULTA cuando el llamador no la
     * pasa explícita: cálculo puro sobre las dos fechas SINBA ya en el map.
     * Nacido 1967-01-02, consulta 2024-10-01 → 57 años → crónico primera vez → '1'.
     */
    public function test_confirmacion_dx_usa_edad_derivada_de_las_fechas(): void
    {
        $exp = $this->expedienteBase();   // nace 1967-01-02, consulta 2024-10-01
        $exp['consulta']['visit_kind'] = 'PRIMERA_VEZ';
        $exp['diagnosticos'][0] = ['cie10' => 'E119', 'es_cronico' => true];

        $this->assertSame('1', $this->mapper->execute($exp)['CONFIRMACIONDIAGNOSTICA1']);
    }

    /** Con marcas pero sin edad resoluble (sin fechas ni edad) → null (-1). */
    public function test_confirmacion_dx_null_sin_edad_resoluble(): void
    {
        $exp = $this->expedienteBase();
        unset($exp['paciente']['fecha_nacimiento'], $exp['paciente']['curp']);
        unset($exp['consulta']['fecha']);
        $exp['diagnosticos'][0] = ['cie10' => 'E119', 'es_cronico' => true];

        $this->assertNull($this->mapper->execute($exp)['CONFIRMACIONDIAGNOSTICA1']);
    }

    // --- CODIGOCIEDIAGNOSTICO (vars 43/46/49): normalización al formato SINBA ---
    // Reglas ancladas al ejemplo oficial del PEC
    // (ejemplos de la guía GIIS-B015).

    /** Categoría CIE-10 de 3 posiciones → rellena con 'X' (R69→R69X, I10→I10X). */
    public function test_cie10_categoria_de_3_posiciones_se_rellena_con_X(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [
            ['cie10' => 'R69'],
            ['cie10' => 'I10'],
        ];

        $map = $this->mapper->execute($exp);
        $this->assertSame('R69X', $map['CODIGOCIEDIAGNOSTICO1']);
        $this->assertSame('I10X', $map['CODIGOCIEDIAGNOSTICO2']);
    }

    /** Subcategoría con punto decimal → se quita el punto (E11.9→E119). */
    public function test_cie10_se_quita_el_punto_decimal(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [
            ['cie10' => 'E11.9'],
            ['cie10' => 'M54.5'],
        ];

        $map = $this->mapper->execute($exp);
        $this->assertSame('E119', $map['CODIGOCIEDIAGNOSTICO1']);
        $this->assertSame('M545', $map['CODIGOCIEDIAGNOSTICO2']);
    }

    /** Idempotente sobre un código ya en formato SINBA (el explícito gana). */
    public function test_cie10_normalizacion_es_idempotente_sobre_formato_sinba(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [
            ['cie10' => 'R300'],   // subcategoría de 4, sin cambios
            ['cie10' => 'R69X'],   // categoría ya rellena, no se re-rellena
        ];

        $map = $this->mapper->execute($exp);
        $this->assertSame('R300', $map['CODIGOCIEDIAGNOSTICO1']);
        $this->assertSame('R69X', $map['CODIGOCIEDIAGNOSTICO2']);
    }

    /** Códigos especiales del PEC (CP13, MT01), ya de 4 posiciones, pasan tal cual. */
    public function test_cie10_codigo_especial_del_pec_pasa_tal_cual(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [
            ['cie10' => 'CP13'],
            ['cie10' => 'MT01'],
        ];

        $map = $this->mapper->execute($exp);
        $this->assertSame('CP13', $map['CODIGOCIEDIAGNOSTICO1']);
        $this->assertSame('MT01', $map['CODIGOCIEDIAGNOSTICO2']);
    }

    /** Minúsculas y espacios de relleno del EMR migrado se sanean. */
    public function test_cie10_minusculas_y_espacios_se_normalizan(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [
            ['cie10' => ' e11.9 '],
            ['cie10' => 'r69'],
        ];

        $map = $this->mapper->execute($exp);
        $this->assertSame('E119', $map['CODIGOCIEDIAGNOSTICO1']);
        $this->assertSame('R69X', $map['CODIGOCIEDIAGNOSTICO2']);
    }

    /**
     * Regresión iter #22: caracteres invisibles Unicode (NBSP, zero-width space)
     * EN MEDIO del CIE-10 —endémicos en copy-paste y en dumps del legacy— se
     * sanean igual que un espacio ASCII, para que el código no llegue malformado
     * al REQUIRED CODIGOCIEDIAGNOSTICO1 (misma pérdida invisible que la CURP).
     * El `str_replace([' ', …])` previo solo quitaba el espacio ASCII: un NBSP
     * dejaba "E11 9" (no calza categoría) y un zero-width impedía el relleno 'X'.
     */
    public function test_cie10_con_invisibles_unicode_internos_se_normaliza(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [
            ['cie10' => "E11\u{00A0}.9"], // NBSP antes del punto
            ['cie10' => "R69\u{200B}"],   // zero-width al final
        ];

        $map = $this->mapper->execute($exp);
        $this->assertSame('E119', $map['CODIGOCIEDIAGNOSTICO1']);
        $this->assertSame('R69X', $map['CODIGOCIEDIAGNOSTICO2']); // se sigue rellenando con X
    }

    /** iter #22: BOM y soft-hyphen intercalados tampoco rompen la categoría. */
    public function test_cie10_con_bom_y_soft_hyphen_intercalados_se_normaliza(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [
            ['cie10' => "\u{FEFF}I\u{00AD}10"], // BOM al inicio + soft hyphen interno
        ];

        $this->assertSame('I10X', $this->mapper->execute($exp)['CODIGOCIEDIAGNOSTICO1']);
    }

    /** Diagnóstico ausente → null (el exporter emite -1 y dispara el REQUIRED). */
    public function test_cie10_ausente_queda_null(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [];

        $this->assertNull($this->mapper->execute($exp)['CODIGOCIEDIAGNOSTICO1']);
    }

    // --- Guard CIE-11: el campo CODIGOCIEDIAGNOSTICO exige CIE-10 (Anillo 6) ---

    /**
     * Un dx guardado en CIE-11 (code_system='icd11') NO se filtra al campo
     * CIE-10: se emite el centinela (null → -1), nunca el código CIE-11.
     */
    public function test_cie10_diagnostico_en_cie11_no_se_envia_como_cie10(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [
            ['cie10' => '5A11', 'code_system' => 'icd11'],   // diabetes CIE-11
            ['cie10' => 'BA00', 'code_system' => 'ICD11'],   // hipertensión CIE-11 (mayúsc.)
        ];

        $map = $this->mapper->execute($exp);
        $this->assertNull($map['CODIGOCIEDIAGNOSTICO1']);
        $this->assertNull($map['CODIGOCIEDIAGNOSTICO2']);
    }

    /** code_system='icd10' explícito → se normaliza igual (el flag no rompe el happy path). */
    public function test_cie10_code_system_icd10_se_normaliza_normal(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [
            ['cie10' => 'E11.9', 'code_system' => 'icd10'],
            ['cie10' => 'R69', 'code_system' => 'cie10'],
        ];

        $map = $this->mapper->execute($exp);
        $this->assertSame('E119', $map['CODIGOCIEDIAGNOSTICO1']);
        $this->assertSame('R69X', $map['CODIGOCIEDIAGNOSTICO2']);
    }

    /** Guard por-slot: dx CIE-10 válido convive con dx CIE-11 vetado en la misma consulta. */
    public function test_cie10_guard_cie11_es_por_slot(): void
    {
        $exp = $this->expedienteBase();
        $exp['diagnosticos'] = [
            ['cie10' => 'E11.9'],                            // sin flag → CIE-10 histórico
            ['cie10' => '5A11', 'code_system' => 'icd11'],   // CIE-11 → centinela
        ];

        $map = $this->mapper->execute($exp);
        $this->assertSame('E119', $map['CODIGOCIEDIAGNOSTICO1']);
        $this->assertNull($map['CODIGOCIEDIAGNOSTICO2']);
    }

    // --- PAISPROCEDENCIA (var 21) derivada de MIGRANTE (var 20) ---

    /** Sin dato de migrante en el expediente → PAISPROCEDENCIA null (exporter -1). */
    public function test_pais_procedencia_null_sin_migrante(): void
    {
        $map = $this->mapper->execute($this->expedienteBase());
        $this->assertNull($map['PAISPROCEDENCIA']);
        // El passthrough de MIGRANTE también queda null (autorreporte ausente).
        $this->assertNull($map['MIGRANTE']);
    }

    /** migrante = '0' (NO) → PAISPROCEDENCIA '-1' (spec: no aplica). */
    public function test_pais_procedencia_no_migrante_es_menos_uno(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['migrante'] = '0';
        $this->assertSame('-1', $this->mapper->execute($exp)['PAISPROCEDENCIA']);
    }

    /** migrante = '-1' (desconocido) → PAISPROCEDENCIA '-1'. */
    public function test_pais_procedencia_migrante_desconocido_es_menos_uno(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['migrante'] = '-1';
        $this->assertSame('-1', $this->mapper->execute($exp)['PAISPROCEDENCIA']);
    }

    /** migrante = '1' (NACIONAL) → PAISPROCEDENCIA '142' (México), derivado. */
    public function test_pais_procedencia_nacional_es_mexico(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['migrante'] = '1';
        $this->assertSame('142', $this->mapper->execute($exp)['PAISPROCEDENCIA']);
    }

    /** migrante = '3' (RETORNADO) → PAISPROCEDENCIA '142' (México), derivado. */
    public function test_pais_procedencia_retornado_es_mexico(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['migrante'] = '3';
        $this->assertSame('142', $this->mapper->execute($exp)['PAISPROCEDENCIA']);
    }

    /** migrante = '2' (INTERNACIONAL) + país explícito != 142 → usa el país del llamador. */
    public function test_pais_procedencia_internacional_usa_pais_explicito(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['migrante'] = '2';
        $exp['paciente']['pais_procedencia'] = '840'; // EE. UU. (catálogo PAIS)
        $this->assertSame('840', $this->mapper->execute($exp)['PAISPROCEDENCIA']);
    }

    /** INTERNACIONAL sin país explícito → null (no se inventa; exporter -1). */
    public function test_pais_procedencia_internacional_sin_pais_es_null(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['migrante'] = '2';
        $this->assertNull($this->mapper->execute($exp)['PAISPROCEDENCIA']);
    }

    /** INTERNACIONAL con país explícito = 142 contradice el spec → null (no se acepta). */
    public function test_pais_procedencia_internacional_con_mexico_es_null(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['migrante'] = '2';
        $exp['paciente']['pais_procedencia'] = '142';
        $this->assertNull($this->mapper->execute($exp)['PAISPROCEDENCIA']);
    }

    /** MIGRANTE se emite como passthrough del autorreporte del llamador. */
    public function test_migrante_passthrough_del_llamador(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['migrante'] = '2';
        $this->assertSame('2', $this->mapper->execute($exp)['MIGRANTE']);
    }

    // --- Guard de calendario en toSinbaDate (iter #18) --------------------------

    /**
     * FECHACONSULTA con el zero-date de MySQL legacy ('0000-00-00') calza el
     * FORMATO Y-m-d pero no es una fecha → el mapper la lleva a `null` (checkdate),
     * NO fabrica '00/00/0000'. Antes del guard, el garbage no-vacío burlaba el
     * centinela y llegaba al TXT que el PEC valida.
     */
    public function test_fecha_consulta_cero_de_mysql_legacy_es_null(): void
    {
        $exp = $this->expedienteBase();
        $exp['consulta']['fecha'] = '0000-00-00';
        $this->assertNull($this->mapper->execute($exp)['FECHACONSULTA']);
    }

    /**
     * FECHACONSULTA (REQUIRED) con zero-date → mapper `null` → exporter emite `-1`
     * → el guard REQUIRED RECHAZA la fila (fail-safe: mejor omitir la consulta que
     * cargarla con fecha falsa; el comando la salta con warning).
     */
    public function test_fecha_consulta_cero_hace_que_el_exporter_rechace_la_fila(): void
    {
        $exp = $this->expedienteBase();
        $exp['consulta']['fecha'] = '0000-00-00';
        $map = $this->mapper->execute($exp);

        $this->expectException(\InvalidArgumentException::class);
        (new ExportConsultaExternaSinbaAction())->execute($map);
    }

    /**
     * FECHACONSULTA con fecha imposible de calendario ('2026-02-30', 30 de feb)
     * → `null`, no se reformatea a '30/02/2026'.
     */
    public function test_fecha_consulta_imposible_de_calendario_es_null(): void
    {
        $exp = $this->expedienteBase();
        $exp['consulta']['fecha'] = '2026-02-30';
        $this->assertNull($this->mapper->execute($exp)['FECHACONSULTA']);
    }

    /**
     * FECHANACIMIENTO explícita con zero-date legacy: el garbage YA NO "gana" al
     * operador `?? fechaNacimientoFromCurp()`. Con la fecha explícita en `null`,
     * el fallback deriva la fecha de la CURP (PUVL670102… → 02/01/1967). Este es
     * el caso que el bug rompía: antes del guard, '0000-00-00' → '00/00/0000' y el
     * fallback CURP quedaba muerto.
     */
    public function test_fecha_nacimiento_cero_legacy_cae_al_fallback_curp(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['fecha_nacimiento'] = '0000-00-00';
        $this->assertSame('02/01/1967', $this->mapper->execute($exp)['FECHANACIMIENTO']);
    }

    /**
     * FECHANACIMIENTO explícita imposible ('2026-02-30') también cae al fallback
     * de la CURP en vez de fabricar '30/02/2026'.
     */
    public function test_fecha_nacimiento_imposible_cae_al_fallback_curp(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['fecha_nacimiento'] = '2026-02-30';
        $this->assertSame('02/01/1967', $this->mapper->execute($exp)['FECHANACIMIENTO']);
    }

    /**
     * Regresión: una fecha válida sigue reformateándose intacta (el guard no toca
     * el camino legítimo). '2024-10-01' → '01/10/2024', conservando el cero de
     * relleno que el PEC espera.
     */
    public function test_fecha_valida_sigue_reformateandose_tras_el_guard(): void
    {
        $exp = $this->expedienteBase();
        $exp['consulta']['fecha'] = '2024-10-01';
        $this->assertSame('01/10/2024', $this->mapper->execute($exp)['FECHACONSULTA']);
    }

    /**
     * Guard iter #25: una FECHANACIMIENTO explícita POSTERIOR a la de consulta
     * (fecha de calendario válida, pero imposible en relación a la consulta:
     * '2025-01-01' > '2024-10-01') cae al fallback de la CURP en vez de emitir la
     * fecha imposible. CURP PUVL670102… → 02/01/1967 (coherente, ≤ consulta).
     */
    public function test_nacimiento_explicito_posterior_a_consulta_cae_al_fallback_curp(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['fecha_nacimiento'] = '2025-01-01';
        $this->assertSame('02/01/1967', $this->mapper->execute($exp)['FECHANACIMIENTO']);
    }

    /**
     * Guard iter #25: cuando AMBAS fuentes (explícita y CURP) dan una fecha de
     * nacimiento posterior a la consulta, FECHANACIMIENTO → null (el exporter
     * emite el centinela). CURP MAXG080915… nace 2008; consulta en 2005 y
     * explícita en 2027 son ambas posteriores → ninguna es coherente.
     */
    public function test_nacimiento_posterior_por_ambas_fuentes_es_null(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['curp'] = 'MAXG080915HNERXBC2';
        $exp['paciente']['fecha_nacimiento'] = '2027-01-01';
        $exp['consulta']['fecha'] = '2005-01-01';
        $this->assertNull($this->mapper->execute($exp)['FECHANACIMIENTO']);
    }

    /**
     * Guard iter #25: mismo día (recién nacido atendido el día de su nacimiento)
     * NO es posterior → la fecha se conserva. '2024-10-01' = '2024-10-01'.
     */
    public function test_nacimiento_el_mismo_dia_de_la_consulta_se_conserva(): void
    {
        $exp = $this->expedienteBase();
        $exp['paciente']['fecha_nacimiento'] = '2024-10-01';
        $exp['consulta']['fecha'] = '2024-10-01';
        $this->assertSame('01/10/2024', $this->mapper->execute($exp)['FECHANACIMIENTO']);
    }

    /**
     * Guard iter #25: sin fecha de consulta comparable (ausente/mal formada) NO
     * se puede probar la imposibilidad → la fecha de nacimiento pasa intacta
     * (preserva-dato, no se rechaza lo que no se puede probar imposible).
     */
    public function test_nacimiento_pasa_intacto_si_no_hay_consulta_comparable(): void
    {
        $exp = $this->expedienteBase();
        unset($exp['consulta']['fecha']);
        $this->assertSame('02/01/1967', $this->mapper->execute($exp)['FECHANACIMIENTO']);
    }
}

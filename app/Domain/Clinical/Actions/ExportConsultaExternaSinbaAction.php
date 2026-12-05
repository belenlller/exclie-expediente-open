<?php

namespace App\Domain\Clinical\Actions;

use InvalidArgumentException;

/**
 * Exportador del archivo de intercambio TXT/CIF para carga masiva SINBA
 * (GIIS-B015-04-11 · Consulta Externa). Emite una línea pipe-delimitada de
 * EXACTAMENTE 106 variables en el orden oficial del layout del PEC.
 *
 * Exportación de Consulta Externa (GIIS-B015), parte del esfuerzo para certificar ante la DGIS: el exportador
 * "no existe, construir". Este es el primer esqueleto verificable.
 *
 * DISEÑO (importante para PROD/PHI):
 *  - Transformador PURO: recibe un map campo→valor ya resuelto por el llamador
 *    y NO toca BD, modelos ni facades. Así es testeable sin migraciones y no
 *    puede filtrar PHI por sí mismo (el llamador decide qué expone).
 *  - Las variables de programa de salud pública (Bloque 6 del gap-analysis) y
 *    todo campo no provisto por EXCLIE se emiten con el centinela `-1`
 *    ("no aplica / práctica privada"), tal como aparecen en el ejemplo real del
 *    PEC (ejemplos de la guía GIIS-B015).
 *  - Integridad de layout: ningún valor puede contener el delimitador `|`
 *    NI transcodificar a él en ANSI (fail-safe: se RECHAZA la fila; iter #20 —
 *    iconv//TRANSLIT transluce p. ej. U+FF5C/U+2223/U+2225/U+2502 a `|`); los
 *    saltos de línea / tabuladores / caracteres de control se sanean a un espacio
 *    antes de emitir (un `\n` embebido partiría el registro y descuadraría TODO el
 *    TXT desde esa fila); los campos REQUIRED no pueden ir vacíos.
 *
 * CENTINELAS DE "DATO DESCONOCIDO": el bloque de somatometría/signos vitales
 * (vars 26-35) usa el centinela específico que exige el PDF GIIS-B015-04-11
 * (peso/talla → 999, cintura y vitales → 0): ver {@see self::UNKNOWN_SENTINELS}.
 * Emitir `-1` ahí saca el valor del rango válido y el PEC RECHAZA la fila.
 *
 * LIMITACIÓN CONOCIDA (no certifica todavía): el centinela por-campo de las
 * variables de PROGRAMA (Bloque 6, blanco vs `-1` vs `0`) aún debe validarse
 * contra el catálogo del PDF antes de un envío real; ahí se conserva `-1`
 * (convención documentada del gap-analysis para EMR privado).
 */
final class ExportConsultaExternaSinbaAction
{
    /** Centinela "no aplica / dato no capturado por el EMR privado". */
    public const NA = '-1';

    /**
     * Centinela de "dato desconocido" ESPECÍFICO por campo, tal como lo exige
     * el layout oficial GIIS-B015-04-11 (verificado contra el PDF, bloque
     * "CONSULTA, SOMATOMETRÍA Y OTRAS MEDICIONES", vars 26-35). Para estos
     * campos, `-1` está FUERA del rango válido del PEC y la carga SINBA
     * RECHAZA la fila; el valor de desconocido correcto es 999 (peso/talla) o
     * 0 (cintura y signos vitales). Todo campo NO listado conserva el default
     * `-1` (identidad/programa: convención documentada del gap-analysis).
     *
     * Citas del PDF de la guía GIIS-B015-04-11 (publicada por la DGIS):
     *   var 26 peso  "Si se desconoce el dato, se debe registrar el valor 999" (rango 1-400)
     *   var 27 talla "Si se desconoce el dato, se debe registrar el valor 999" (rango 30-220)
     *   var 28 circunferenciaCintura → 0 ; vars 29-35 (sistólica…glucemia) → 0
     *   var 103 telemedicina / var 104 teleconsulta: dominio {0 – NO, 1 – SI},
     *     "En caso contrario, se debe registrar el valor 0 – NO" → 0 (no hay `-1`;
     *     las 11 filas de CEX-EJEMPLOS-2410.txt traen 0/1). Vars 105/106 sí
     *     admiten `-1` y se quedan en el default.
     *   OJO: `consultations.is_telemedicine` (videollamada médico–paciente por
     *   Meet) NO es la var 103 (interconsulta a distancia a otra unidad de mayor
     *   complejidad) ni la 104 (unidad interconsultante); no se deriva de ahí.
     *   var 102 contrarreferido (p. 43): dominio {0 – NO, 1 – SI}, "En caso
     *     contrario, se debe registrar el valor 0 – NO" → 0. Antes del
     *     2026-11-02 salía `-1` en TODAS las filas (fuera de dominio); las 11
     *     filas del ejemplo oficial traen 0/1. La var 101 referidoPor sí admite
     *     `-1` ("no aplica") y se queda en el default.
     *   var 8 programaSMyMG (p. 15): dominio {0 – NO, 1 – SI}, solo si la
     *     institución del CLUES es SSA o IMB; "En caso contrario, se debe
     *     registrar el valor 0 – NO" → 0. Antes del 2026-11-06 salía `-1` en
     *     TODAS las filas (fuera de dominio); las 11 filas del ejemplo oficial
     *     traen 0/1. EXCLIE es EMR privado: su prestador no es del Programa U013.
     *
     * @var array<string, string>
     */
    public const UNKNOWN_SENTINELS = [
        'PESO'                   => '999',
        'TALLA'                  => '999',
        'CIRCUNFERENCIACINTURA'  => '0',
        'SISTOLICA'              => '0',
        'DIASTOLICA'             => '0',
        'FRECUENCIACARDIACA'     => '0',
        'FRECUENCIARESPIRATORIA' => '0',
        'TEMPERATURA'            => '0',
        'SATURACIONOXIGENO'      => '0',
        'GLUCEMIA'               => '0',
        'CONTRARREFERIDO'        => '0',
        'TELEMEDICINA'           => '0',
        'TELECONSULTA'           => '0',
        'PROGRAMASMYMG'          => '0',
    ];

    /**
     * Instituciones (posiciones 3-5 del CLUES) cuyos prestadores pueden estar
     * contratados por el Programa U013 de Servicios Médicos y Medicamentos
     * Gratuitos (GIIS-B015-04-11, var 8, p. 15: "institucion es igual a 'SSA' o
     * 'IMB'"). En las 11 filas de CEX-EJEMPLOS-2410.txt, las 3 con valor 1 son
     * CLUES `..IMB…`/`..SSA…`; la de `..SME…` trae 0.
     *
     * @var list<string>
     */
    public const PROGRAMASMYMG_INSTITUCIONES = ['SSA', 'IMB'];

    /**
     * Catálogo de la var 101 referidoPor (GIIS-B015-04-11, p. 43): motivo por el
     * que el paciente se REFIERE A UNA UNIDAD DE MAYOR COMPLEJIDAD. No es el
     * "recomendado por" de la ficha del paciente (`patients.referred_by`, texto
     * libre de quién lo mandó al consultorio): ese dato no se deriva aquí.
     *
     * @var array<string, string>
     */
    public const REFERIDOPOR_CATALOGO = [
        '1' => 'EMBARAZO ALTO RIESGO',
        '2' => 'SOSPECHA CÁNCER < 18 AÑOS',
        '3' => 'POR IRAS',
        '4' => 'POR NEUMONÍA',
        '5' => 'OTRAS',
        '6' => 'CISTICERCOSIS',
        '7' => 'EMERGENCIA OBSTÉTRICA – PREECLAMPSIA',
        '8' => 'EMERGENCIA OBSTÉTRICA – HEMORRAGIA',
        '9' => 'OTRA EMERGENCIA OBSTÉTRICA',
    ];

    /** Delimitador oficial del layout SINBA. */
    public const DELIMITER = '|';

    /**
     * Terminador de línea del archivo del PEC. El ejemplo oficial
     * (ejemplos de la guía GIIS-B015) viene con
     * CRLF; `document()` produce la forma lógica en LF (más fácil de testear),
     * y {@see self::toAnsiCrlf} la convierte a este terminador para el archivo real.
     */
    public const EOL = "\r\n";

    /**
     * Código de caracteres que EXIGE el PEC para el TXT de carga. El spec
     * GIIS-B015-04-11 (p.49, "CONFORMACIÓN DEL DOCUMENTO ELECTRÓNICO") lo dice
     * literal: «el SIRES debe generar un archivo de texto plano (.TXT) con
     * código de caracteres ANSI». "ANSI" en el mundo Windows (donde corre el
     * PEC) = code page Windows-1252, superconjunto de ISO-8859-1 y compatible
     * carácter-por-carácter con el ejemplo oficial (ISO-8859). NO es UTF-8:
     * subir UTF-8 a un cargador ANSI convierte cada nombre acentuado en mojibake
     * ("MARÍA"→"MARÃA", "PEÑA"→"PEÃ‘A") que el PEC acepta en silencio.
     */
    public const CHARSET = 'Windows-1252';

    /**
     * Las 106 variables en el orden EXACTO del encabezado oficial
     * (ejemplos de la guía GIIS-B015, línea 1).
     * Este arreglo es la fuente de verdad del orden; no reordenar.
     *
     * @var list<string>
     */
    public const FIELDS = [
        // Bloque 1 — Establecimiento y prestador (8)
        'CLUES', 'PAISNACIMIENTO', 'CURPPRESTADOR', 'NOMBREPRESTADOR',
        'PRIMERAPELLIDOPRESTADOR', 'SEGUNDOAPELLIDOPRESTADOR', 'TIPOPERSONAL', 'PROGRAMASMYMG',
        // Bloque 2 — Identidad del paciente (15)
        'CURPPACIENTE', 'NOMBRE', 'PRIMERAPELLIDO', 'SEGUNDOAPELLIDO', 'FECHANACIMIENTO',
        'PAISNACPACIENTE', 'ENTIDADNACIMIENTO', 'SEXOCURP', 'SEXOBIOLOGICO',
        'SEAUTODENOMINAAFROMEXICANO', 'SECONSIDERAINDIGENA', 'MIGRANTE', 'PAISPROCEDENCIA',
        'GENERO', 'DERECHOHABIENCIA',
        // Bloque 3 — Datos de la consulta (2)
        'FECHACONSULTA', 'SERVICIOATENCION',
        // Bloque 4 — Somatometría y signos vitales (12)
        'PESO', 'TALLA', 'CIRCUNFERENCIACINTURA', 'SISTOLICA', 'DIASTOLICA',
        'FRECUENCIACARDIACA', 'FRECUENCIARESPIRATORIA', 'TEMPERATURA', 'SATURACIONOXIGENO',
        'GLUCEMIA', 'TIPOMEDICION', 'RESULTADOOBTENIDOATRAVESDE',
        // Bloque 5 — Cribado y diagnósticos (13)
        'EMBARAZADASINDIABETES', 'SINTOMATICORESPIRATORIOTB', 'PRIMERAVEZANIO', 'PRIMERAVEZUNEME',
        'RELACIONTEMPORAL', 'CODIGOCIEDIAGNOSTICO1', 'CONFIRMACIONDIAGNOSTICA1',
        'PRIMERAVEZDIAGNOSTICO2', 'CODIGOCIEDIAGNOSTICO2', 'CONFIRMACIONDIAGNOSTICA2',
        'PRIMERAVEZDIAGNOSTICO3', 'CODIGOCIEDIAGNOSTICO3', 'CONFIRMACIONDIAGNOSTICA3',
        // Bloque 6 — Variables de programa de salud pública (50)
        'INTERVENCIONESSMYA', 'ATENCIONPREGESTACIONALRT', 'RIESGO', 'RELACIONTEMPORALEMBARAZO',
        'PLANSEGURIDAD', 'TRIMESTREGESTACIONAL', 'PRIMERAVEZALTORIESGO', 'COMPLICACIONPORDIABETES',
        'COMPLICACIONPORINFURI', 'COMPLICACIONPORPREEECLA', 'COMPLICACIONPORHEMORRAGIA',
        'SOSPECHACOVID19', 'COVID19CONFIRMADO', 'HIPERTENSIONARTPREXISTENTE',
        'OTRASACCPRESCACIDOFOLICO', 'OTRASACCAPOYOTRANSLADO', 'OTRASACCAPOYOTRANSLADOAME',
        'PUERPERA', 'INFECCIONPUERPERAL', 'TERAPIAHORMONAL', 'PERIPOSTMENOPAUSIA', 'ITS',
        'PATOLOGIAMAMARIABENIGNA', 'CANCERMAMARIO', 'COLPOSCOPIA', 'CANCERCERVICOUTERINO',
        'NINOSANORT', 'PRUEBAEDI', 'RESULTADOEDI', 'RESULTADOBATTELLE', 'EDASRT',
        'EDASPLANTRATAMIENTO', 'RECUPERADODESHIDRATACION', 'NUMEROSOBRESVSOTRATAMIENTO', 'IRASRT',
        'IRASPLANTRATAMIENTO', 'NEUMONIART', 'APLICACIONCEDULACANCER', 'INFORMAPREVENCIONACCIDENTES',
        'SINTOMADEPRESIVA', 'ALTERACIONMEMORIA', 'AIVD_ABVD', 'SINDROMECAIDAS',
        'INCONTINENCIAURINARIA', 'MOTRICIDAD', 'ASESORIANUTRICIONAL', 'NUMEROSOBRESVSOPROMOCION',
        'LINEAVIDA', 'CARTILLASALUD', 'ESQUEMAVACUNACION',
        // Bloque 7 — Referencia y telemedicina (6)
        'REFERIDOPOR', 'CONTRARREFERIDO', 'TELEMEDICINA', 'TELECONSULTA',
        'ESTUDIOSTELECONSULTA', 'MODALIDADCONSULDIST',
    ];

    /**
     * Campos sin los cuales el registro SINBA es inválido (llave de
     * establecimiento, identidad, fecha y diagnóstico principal).
     *
     * @var list<string>
     */
    public const REQUIRED = [
        'CLUES', 'CURPPACIENTE', 'FECHACONSULTA', 'CODIGOCIEDIAGNOSTICO1',
    ];

    /** Línea de encabezado oficial (106 nombres pipe-delimitados). */
    public function header(): string
    {
        return implode(self::DELIMITER, self::FIELDS);
    }

    /**
     * Construye UNA línea SINBA a partir de un map campo→valor ya resuelto.
     * Los campos ausentes/nulos toman el centinela `-1`, salvo el bloque de
     * somatometría/signos vitales, que usa su centinela específico del PDF
     * ({@see self::UNKNOWN_SENTINELS}: peso/talla → 999, cintura y vitales → 0).
     *
     * @param  array<string, scalar|null>  $values
     *
     * @throws InvalidArgumentException si un REQUIRED va vacío, un valor
     *                                  contiene (o transcodifica en ANSI a) el
     *                                  delimitador `|`, o el bloque de
     *                                  telemedicina (vars 103-106) es incoherente.
     */
    public function execute(array $values): string
    {
        // Guard de clave desconocida (iter #24): una clave presente en $values
        // que NO pertenece al layout de 106 variables es casi siempre un typo
        // del llamador (p. ej. 'CODIGOCIEDIAGNOSTICO_1' en vez de '...1', o un
        // nombre renombrado en el mapper). Sin este guard el campo real se queda
        // SIN fuente y el bucle de abajo emite su centinela en silencio: el dato
        // verdadero se pierde sin error y el PEC acepta la fila callado — la
        // misma clase de fuga invisible que combaten los iters #7 (padding CURP),
        // #14 (guard CIE-11), #16 (centinela somatometría), #17-#20 (saneo de
        // control/ANSI). El único llamador real, {@see BuildSinbaConsultaExternaRowAction},
        // emite un subconjunto ESTRICTO de FIELDS (verificado: 37 claves ⊆ FIELDS,
        // cero extras), así que este guard nunca muerde el path legítimo; solo
        // atrapa el error de programación ANTES de que corrompa el TXT, en la
        // misma familia fail-safe que los guards de REQUIRED y de delimitador.
        $unknown = array_diff(array_keys($values), self::FIELDS);
        if ($unknown !== []) {
            throw new InvalidArgumentException(
                'El map SINBA trae claves fuera del layout GIIS-B015 (posible typo del llamador): '
                . implode(', ', array_map('strval', $unknown))
            );
        }

        $row = [];

        foreach (self::FIELDS as $field) {
            $raw = $values[$field] ?? null;

            // Saneo de layout ANTES de decidir el centinela: un valor migrado del
            // legacy puede traer saltos de línea / tabuladores / caracteres de
            // control que romperían el TXT. El `\n` es el separador de registros de
            // document(): un valor con `\n`/`\r` embebido partiría la consulta en
            // dos líneas malformadas y descuadraría las 106 columnas de TODO el
            // archivo desde ahí — la misma clase de pérdida invisible que el PEC
            // acepta en silencio (iter #7 padding CURP, #14 guard CIE-11, #16
            // centinela somatometría). Si tras el saneo el valor queda vacío, cae
            // al centinela como cualquier ausente (y REQUIRED vacío sigue lanzando).
            $clean = $raw === null ? '' : $this->sanitizeLayout((string) $raw);
            $value = ($clean === '')
                ? (self::UNKNOWN_SENTINELS[$field] ?? self::NA)
                : $clean;

            if (in_array($field, self::REQUIRED, true) && $value === self::NA) {
                throw new InvalidArgumentException(
                    "Campo SINBA requerido vacío: {$field}"
                );
            }

            // El guard del delimitador mira los BYTES QUE SE ESCRIBIRÁN, no solo el
            // UTF-8: el TXT del PEC va en ANSI (Windows-1252) y iconv//TRANSLIT
            // transluce varios caracteres a la barra vertical `|` (0x7C) —
            // U+FF5C FULLWIDTH VERTICAL LINE, U+2223 DIVIDES, U+2225 PARALLEL TO
            // (→ `||`, ¡dos!), U+2502 BOX DRAWINGS LIGHT VERTICAL— cruft típico de
            // datos migrados/copiados. Ese `|` NACE en el transcode de toAnsiCrlf(),
            // DESPUÉS del layout lógico, y descuadraría en silencio las 106 columnas
            // de la fila (iter #20; misma familia de fuga invisible que #7/#14/#16/
            // #17/#18/#19). Por eso se verifica también la forma ANSI del valor.
            if (str_contains($value, self::DELIMITER) || str_contains($this->toAnsi($value), self::DELIMITER)) {
                throw new InvalidArgumentException(
                    "El valor del campo {$field} contiene (o transcodifica a) el delimitador '|' y corrompería el layout SINBA."
                );
            }

            $row[$field] = $value;
        }

        $this->guardProgramaSmymg($row);
        $this->guardReferencia($row);
        $this->guardTelemedicina($row);

        return implode(self::DELIMITER, $row);
    }

    /**
     * Var 8 `programaSMyMG` (GIIS-B015-04-11, p. 15): solo 0/1, y 1 únicamente
     * si la institución del CLUES (posiciones 3-5) es SSA o IMB; en cualquier
     * otro caso debe ir 0. Si no se manda, el centinela ya es 0
     * ({@see self::UNKNOWN_SENTINELS}). Mismo criterio fail-safe que
     * {@see self::guardReferencia}: el PEC rechazaría la fila, mejor que falle
     * aquí con el motivo.
     *
     * @param  array<string, string>  $row  fila ya resuelta, por nombre de campo
     *
     * @throws InvalidArgumentException si el valor está fuera de dominio o es 1
     *                                  con un CLUES que no es SSA/IMB
     */
    private function guardProgramaSmymg(array $row): void
    {
        $programa = $row['PROGRAMASMYMG'];

        if ($programa !== '0' && $programa !== '1') {
            throw new InvalidArgumentException(
                "SINBA PROGRAMASMYMG admite 0 o 1 (GIIS-B015 var 8); llegó '{$programa}'."
            );
        }

        $institucion = strtoupper(substr($row['CLUES'], 2, 3));
        if ($programa === '1' && ! in_array($institucion, self::PROGRAMASMYMG_INSTITUCIONES, true)) {
            throw new InvalidArgumentException(
                "SINBA PROGRAMASMYMG = 1 solo aplica a CLUES de SSA o IMB (GIIS-B015 var 8); la institución del CLUES es '{$institucion}'."
            );
        }
    }

    /**
     * Coherencia del bloque de referencia y contrarreferencia (vars 101-102),
     * según las reglas de validación del PDF oficial (GIIS-B015-04-11, p. 43):
     *   - 101 `referidoPor`: una clave de {@see self::REFERIDOPOR_CATALOGO} o `-1`.
     *   - 102 `contrarreferido`: solo 0/1. Con 101 ≠ -1 debe ir en 0 ("Si el
     *     valor de la variable 'referidoPor' es '-1', se debe registrar 0/1; en
     *     caso contrario, 0 – NO"); por eso 101 y 102 = 1 no conviven.
     *   - 101 ∈ {1, 7, 8, 9} (embarazo de alto riesgo / emergencias obstétricas)
     *     exige `relacionTemporalEmbarazo` (var 54) ≠ -1.
     *   - 101 = 2 (sospecha de cáncer < 18 años) exige edad < 18 en la fecha de
     *     consulta; si la edad no se puede calcular (fecha de nacimiento ausente
     *     o inválida) la fila se rechaza, porque la regla no se puede demostrar.
     *   - `tipoPersonal` (var 7) 15 (pasante de psicología) o 16 (psicólogo/a)
     *     solo admite 101 = 5 (OTRAS) o -1.
     * Mismo criterio que {@see self::guardTelemedicina}: una fila incoherente la
     * rechaza el PEC, y es mejor que falle aquí con el motivo. Las 11 filas de
     * CEX-EJEMPLOS-2410.txt cumplen estas reglas (lo prueba el test). Hoy el
     * mapper no llena la 101 ni la 102; el guard protege el día en que se capturen.
     *
     * @param  array<string, string>  $row  fila ya resuelta, por nombre de campo
     *
     * @throws InvalidArgumentException si el bloque es incoherente
     */
    private function guardReferencia(array $row): void
    {
        $referido = $row['REFERIDOPOR'];
        $contrarreferido = $row['CONTRARREFERIDO'];

        if ($referido !== self::NA && ! array_key_exists($referido, self::REFERIDOPOR_CATALOGO)) {
            throw new InvalidArgumentException(
                "SINBA REFERIDOPOR admite una clave del 1 al 9 o -1 (GIIS-B015 var 101); llegó '{$referido}'."
            );
        }

        if ($contrarreferido !== '0' && $contrarreferido !== '1') {
            throw new InvalidArgumentException(
                "SINBA CONTRARREFERIDO solo admite 0 o 1 (GIIS-B015 var 102); llegó '{$contrarreferido}'."
            );
        }

        if ($referido === self::NA) {
            return;
        }

        if ($contrarreferido === '1') {
            throw new InvalidArgumentException(
                'SINBA CONTRARREFERIDO va en 0 cuando REFERIDOPOR trae un motivo (GIIS-B015 var 102).'
            );
        }

        if (in_array($referido, ['1', '7', '8', '9'], true) && $row['RELACIONTEMPORALEMBARAZO'] === self::NA) {
            throw new InvalidArgumentException(
                "SINBA REFERIDOPOR '{$referido}' (embarazo/emergencia obstétrica) exige RELACIONTEMPORALEMBARAZO distinto de -1 (GIIS-B015 var 101)."
            );
        }

        if ($referido === '2') {
            $edad = $this->edadEnConsulta($row['FECHANACIMIENTO'], $row['FECHACONSULTA']);
            if ($edad === null || $edad >= 18) {
                throw new InvalidArgumentException(
                    'SINBA REFERIDOPOR 2 (sospecha de cáncer < 18 años) exige una edad menor a 18 años en la fecha de consulta (GIIS-B015 var 101).'
                );
            }
        }

        if (in_array($row['TIPOPERSONAL'], ['15', '16'], true) && $referido !== '5') {
            throw new InvalidArgumentException(
                "SINBA TIPOPERSONAL '{$row['TIPOPERSONAL']}' (psicología) solo admite REFERIDOPOR 5 – OTRAS (GIIS-B015 var 101)."
            );
        }
    }

    /**
     * Edad en años cumplidos entre dos fechas SINBA `dd/mm/aaaa`; null si alguna
     * falta o no es una fecha de calendario válida.
     */
    private function edadEnConsulta(string $nacimiento, string $consulta): ?int
    {
        $partes = [];
        foreach ([$nacimiento, $consulta] as $fecha) {
            if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $fecha, $m) !== 1
                || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                return null;
            }
            $partes[] = [(int) $m[3], (int) $m[2], (int) $m[1]];
        }

        [[$an, $mn, $dn], [$ac, $mc, $dc]] = $partes;
        $edad = $ac - $an - (($mc < $mn || ($mc === $mn && $dc < $dn)) ? 1 : 0);

        return $edad >= 0 ? $edad : null;
    }

    /**
     * Coherencia del bloque de telemedicina (vars 103-106), según las reglas de
     * validación cruzada del PDF oficial (GIIS-B015-04-11, p. 43-44):
     *   - 103 `telemedicina` y 104 `teleconsulta` solo admiten 0/1 y no pueden ir
     *     ambas en 1 ("Si el valor de la variable 'teleconsulta' es 0 – NO, se
     *     debe registrar…; en caso contrario, 0", y viceversa).
     *   - 105 `estudiosTeleconsulta`: con 103 = 0, de 1 a 7 claves del 1 al 7
     *     separadas por `&`, sin repetir; si no aplica (o 103 = 1), `-1`.
     *   - 106 `modalidadConsulDist` se determina por 104/105: 104 = 1 → 1 (EN
     *     TIEMPO REAL); 104 = 0 y 105 ≠ -1 → 2 (DIFERIDA); si no, -1.
     * Si el llamador no manda la 106 (o la manda en `-1`), se calcula con esa
     * regla, porque la guía la define como función de 104/105; si la manda y
     * contradice la regla, la fila se rechaza. Cualquier otra incoherencia
     * también lanza, como los guards de REQUIRED y del delimitador: una fila
     * incoherente la rechaza el PEC, y es mejor que falle aquí con el motivo.
     * Las 11 filas de CEX-EJEMPLOS-2410.txt cumplen estas reglas (lo prueba el
     * test). Hoy el mapper no llena ninguna de las cuatro; el guard protege el
     * día en que se capturen.
     *
     * @param  array<string, string>  $row  fila ya resuelta, por nombre de campo
     *
     * @throws InvalidArgumentException si el bloque es incoherente
     */
    private function guardTelemedicina(array &$row): void
    {
        $telemedicina = $row['TELEMEDICINA'];
        $teleconsulta = $row['TELECONSULTA'];
        $estudios = $row['ESTUDIOSTELECONSULTA'];

        foreach (['TELEMEDICINA' => $telemedicina, 'TELECONSULTA' => $teleconsulta] as $field => $value) {
            if ($value !== '0' && $value !== '1') {
                throw new InvalidArgumentException(
                    "SINBA {$field} solo admite 0 o 1 (GIIS-B015 vars 103/104); llegó '{$value}'."
                );
            }
        }

        if ($telemedicina === '1' && $teleconsulta === '1') {
            throw new InvalidArgumentException(
                'SINBA TELEMEDICINA y TELECONSULTA no pueden ir ambas en 1 en la misma consulta (GIIS-B015 vars 103/104).'
            );
        }

        if ($estudios !== self::NA) {
            if ($telemedicina === '1') {
                throw new InvalidArgumentException(
                    'SINBA ESTUDIOSTELECONSULTA va en -1 cuando TELEMEDICINA es 1 (GIIS-B015 var 105).'
                );
            }

            $claves = explode('&', $estudios);
            if (preg_match('/^[1-7](&[1-7]){0,6}$/', $estudios) !== 1
                || count($claves) !== count(array_unique($claves))) {
                throw new InvalidArgumentException(
                    "SINBA ESTUDIOSTELECONSULTA admite claves 1-7 separadas por '&', sin repetir (GIIS-B015 var 105); llegó '{$estudios}'."
                );
            }
        }

        $modalidad = $teleconsulta === '1' ? '1' : ($estudios !== self::NA ? '2' : self::NA);

        if ($row['MODALIDADCONSULDIST'] === self::NA) {
            $row['MODALIDADCONSULDIST'] = $modalidad;
        } elseif ($row['MODALIDADCONSULDIST'] !== $modalidad) {
            throw new InvalidArgumentException(
                "SINBA MODALIDADCONSULDIST '{$row['MODALIDADCONSULDIST']}' contradice TELECONSULTA/ESTUDIOSTELECONSULTA; la guía exige '{$modalidad}' (GIIS-B015 var 106)."
            );
        }
    }

    /**
     * Documento completo: encabezado + N líneas de consulta.
     *
     * @param  iterable<array<string, scalar|null>>  $rows
     */
    public function document(iterable $rows): string
    {
        $lines = [$this->header()];

        foreach ($rows as $row) {
            $lines[] = $this->execute($row);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * Documento SINBA listo para el PEC, en los BYTES exactos que el spec exige:
     * codificación ANSI (Windows-1252) y terminador de línea CRLF. Es el método
     * que debe usar quien escribe el .TXT a disco (el comando CLI), NO
     * `document()` (que es la forma lógica UTF-8/LF, útil para tests y armado).
     *
     * Cierra la última fuga de "pérdida invisible" del exportador (iter #19,
     * misma familia que el padding de CURP iter #7, el guard de fechas iter #18
     * o el saneo de control iter #17): un archivo UTF-8/LF subido a un cargador
     * ANSI corrompe todo nombre con acento o ñ, y un lector que parte por CRLF
     * pega basura al último campo de cada renglón.
     *
     * @param  iterable<array<string, scalar|null>>  $rows
     */
    public function toPecFile(iterable $rows): string
    {
        return $this->toAnsiCrlf($this->document($rows));
    }

    /**
     * Transcodifica un documento SINBA (UTF-8, saltos de línea LF —tal como lo
     * produce {@see self::document}—) a los bytes del PEC: ANSI/Windows-1252 con
     * terminadores CRLF. Idempotente respecto al terminador (normaliza CR/CRLF/LF
     * a CRLF sin duplicar).
     *
     * Transcodificación fail-safe: un carácter no representable en Windows-1252
     * (un guion tipográfico "—", una comilla curva pegada por copy-paste, o una
     * letra de lengua originaria) haría que iconv() abortara y devolviera el
     * documento truncado —perdiendo columnas de TODAS las filas siguientes—. Se
     * usa `//TRANSLIT` para degradar ese carácter a su aproximación ASCII, con
     * respaldo `//IGNORE` si aun así es irreducible, y como último recurso se
     * devuelve el UTF-8/CRLF sin transcodificar (mejor un archivo íntegro en la
     * codificación equivocada que uno truncado). OJO: `//TRANSLIT` SÍ transluce
     * algunos caracteres a `|` (U+FF5C, U+2223, U+2225→`||`, U+2502…); por eso el
     * guard de delimitador de execute() se aplica sobre la forma ANSI del valor
     * ({@see self::toAnsi}) y no solo sobre el UTF-8 — un `|` inyectado aquí
     * descuadraría las 106 columnas de la fila (iter #20). El saneo de control ya
     * corrió en execute(); TRANSLIT degrada a ASCII imprimible y no introduce
     * saltos de línea.
     */
    public function toAnsiCrlf(string $utf8Document): string
    {
        // Normaliza cualquier terminador a LF y luego a CRLF (sin duplicar \r).
        $normalized = str_replace(["\r\n", "\r"], "\n", $utf8Document);
        $crlf = str_replace("\n", self::EOL, $normalized);

        return $this->toAnsi($crlf);
    }

    /**
     * Transcodifica UTF-8 → ANSI (Windows-1252) con la cadena fail-safe del PEC:
     * `//TRANSLIT` (degrada un carácter no representable a su aproximación ASCII)
     * → respaldo `//TRANSLIT//IGNORE` → último recurso: devolver el UTF-8 sin
     * transcodificar (mejor un archivo íntegro mal-codificado que uno truncado).
     *
     * Extraído de {@see self::toAnsiCrlf} para que el guard de delimitador de
     * {@see self::execute} pueda mirar EXACTAMENTE los bytes que se escribirán:
     * `//TRANSLIT` transluce varios caracteres a `|` (p. ej. U+FF5C, U+2223,
     * U+2225→`||`, U+2502), y ese `|` inyectado descuadraría las 106 columnas.
     * iconv en Windows-1252 es stateless por-carácter, así que transcodificar un
     * campo aislado da los mismos bytes que dentro del documento completo.
     */
    private function toAnsi(string $utf8): string
    {
        $ansi = @iconv('UTF-8', self::CHARSET . '//TRANSLIT', $utf8);

        if ($ansi === false) {
            $ansi = @iconv('UTF-8', self::CHARSET . '//TRANSLIT//IGNORE', $utf8);
        }

        return $ansi === false ? $utf8 : $ansi;
    }

    /**
     * Elimina de un valor todo carácter que rompería el layout pipe/línea del
     * TXT SINBA: los caracteres de control C0 (0x00-0x1F, incluye TAB, LF, CR,
     * VT, FF) y DEL (0x7F) se colapsan a UN espacio; luego se recortan bordes y
     * se colapsan espacios múltiples. El delimitador `|` NO se toca aquí (no es
     * whitespace: un `|` embebido es corrupción estructural sin interpretación
     * segura, así que se deja al guard fail-safe de execute(), que RECHAZA la
     * fila).
     *
     * Preserva-dato, no fabrica: normaliza cruft de migración (columnas CHAR de
     * FileMaker/MySQL con CRLF de relleno o nombres multi-línea) sin alterar el
     * dato legítimo — misma filosofía que `normalizeCurp()` del mapper (iter #7).
     * "JUAN\nPEREZ" → "JUAN PEREZ"; un valor de solo control/espacios → '' →
     * centinela del campo. Opera byte-a-byte sobre ASCII de control (todos < 0x80),
     * así que las secuencias UTF-8 multibyte (acentos) quedan intactas.
     */
    private function sanitizeLayout(string $value): string
    {
        // Controles C0 + DEL → un espacio.
        $collapsed = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value) ?? $value;

        // Colapsa los espacios múltiples resultantes y recorta los bordes.
        $collapsed = preg_replace('/ {2,}/', ' ', $collapsed) ?? $collapsed;

        return trim($collapsed);
    }
}

<?php

namespace App\Domain\Clinical\Actions;

/**
 * Mapper expediente → map de variables SINBA (GIIS-B015-04-11, Consulta Externa).
 *
 * Exportación de Consulta Externa (GIIS-B015), segunda iteración: el {@see ExportConsultaExternaSinbaAction} ya
 * arma la LÍNEA de 106 campos a partir de un map ya resuelto; faltaba el paso
 * que RESUELVE ese map desde los datos del expediente y encoda las derivaciones
 * SINBA-específicas de la guía GIIS-B015.
 *
 * DISEÑO (PROD/PHI):
 *  - Transformador PURO: recibe una estructura NORMALIZADA (arrays, no modelos
 *    Eloquent ni facades) y devuelve el map campo→valor. No toca BD; el llamador
 *    (un comando artisan supervisado por el responsable del producto en deploy) es quien carga la
 *    Consultation y la aplana a este contrato. Así es testeable sin migraciones
 *    y no puede filtrar PHI por sí mismo.
 *  - Solo codifica las derivaciones que el layout real del PEC deja verificar
 *    (ejemplos de la guía GIIS-B015):
 *      · fechas Y-m-d → dd/mm/aaaa (campos FECHANACIMIENTO / FECHACONSULTA);
 *      · FECHANACIMIENTO ausente → derivada de la CURP (posiciones 5-10 = aammdd,
 *        siglo por la posición 17: dígito=1900s, letra=2000s), verificado contra el
 *        ejemplo del PEC: PUVL670102… → 02/01/1967. El valor explícito del llamador gana;
 *      · SEXOCURP desde la posición 11 de la CURP (H→1, M→2), como en el ejemplo;
 *      · SEXOBIOLOGICO a 1/2 desde las formas usuales de EXCLIE; ausente →
 *        fallback al sexo de la CURP (posición 11), verificado contra el ejemplo
 *        del PEC (ambas filas: SEXOBIOLOGICO = sexo CURP); el valor clínico gana;
 *      · ENTIDADNACIMIENTO desde las posiciones 12-13 de la CURP (código RENAPO
 *        de entidad → clave INEGI 01–32, 88=Nacido en el Extranjero), verificado
 *        contra el ejemplo del PEC: OC→20, GR→12, NE→88;
 *      · SEGUNDOAPELLIDO (paciente) y SEGUNDOAPELLIDOPRESTADOR ausentes → "XX"
 *        (nota var 12 del gap-analysis; el prestador verificado en la fila 2 del ejemplo);
 *      · PAISNACIMIENTO (país de nacimiento del PRESTADOR, var 2) desde la CURP del
 *        prestador con la misma regla que PAISNACPACIENTE (entidad 01-32 → 142; NE → null),
 *        verificado contra el ejemplo del PEC: prestador OC → 142, prestador NE → 11 (no derivable);
 *      · RELACIONTEMPORAL (var 42) desde consultations.visit_kind (PRIMERA_VEZ→0,
 *        SUBSECUENTE→1), semántica idéntica al catálogo SINBA "0 – PRIMERA VEZ"/
 *        "1 – SUBSECUENTE" (spec GIIS-B015-04-11.pdf var 42), verificado contra el
 *        ejemplo del PEC (solo toma 0/1 en las 11 filas); el valor explícito gana;
 *      · fan-out de hasta 3 diagnósticos a CODIGOCIEDIAGNOSTICO1..3;
 *      · CONFIRMACIONDIAGNOSTICA1..3 (var 44/47/50) por las reglas del spec
 *        (infantil <18 marcado DIA_CAINFANTIL, o crónico ≥20 en PRIMERA_VEZ
 *        marcado DIA_CRONICOS) — la LÓGICA se codifica aquí; las marcas por-CIE
 *        del catálogo DGIS `DIAGNOSTICO_SIS` las resuelve el llamador (es_infantil/
 *        es_cronico). El valor explícito del llamador gana; sin marcas → null (-1).
 *  - NO inventa mapas de catálogo aún abiertos (derechohabiencia, servicio): esos
 *    siguen marcados ⚠️ en el gap-analysis y el llamador debe pasarlos ya mapeados;
 *    aquí van passthrough. Para confirmación dx tampoco se inventa el catálogo: solo
 *    se aplica la regla sobre las marcas que el llamador provee. Todo campo no
 *    provisto se deja NULL → el exporter lo emite con el centinela `-1`.
 *
 * El contrato de entrada usa las columnas EXCLIE citadas en el gap-analysis
 * (verificadas 2026-07-08); ver los @param de {@see self::execute()}.
 */
final class BuildSinbaConsultaExternaRowAction
{
    /** Ausencia de segundo apellido en el layout SINBA (var 12). */
    public const NO_SECOND_SURNAME = 'XX';

    /**
     * Clave del catálogo PAIS de SINBA para México, usada en PAISNACPACIENTE
     * (var 14) cuando la CURP indica nacimiento nacional. Ancla verificada
     * contra el ejemplo oficial del PEC
     * (ejemplos de la guía GIIS-B015): las 8 filas
     * cuya CURP trae código de entidad federativa (posiciones 12-13 ∈ 01-32)
     * llevan PAISNACPACIENTE=142; las filas con `NE` (extranjero, ENTIDADNACIMIENTO=88)
     * llevan otras claves (182, 59) NO derivables de la sola CURP.
     */
    public const PAIS_MEXICO_SINBA = '142';

    /**
     * Código RENAPO de entidad (posiciones 12-13 de la CURP) → clave INEGI de
     * entidad federativa (AGEE, 2 dígitos) que espera SINBA en ENTIDADNACIMIENTO
     * (var 15). Las 32 entidades en orden INEGI + `NE` (Nacido en el Extranjero)
     * → `88`. Anclas verificadas contra el ejemplo oficial del PEC
     * (ejemplos de la guía GIIS-B015): OC→20, GR→12, NE→88.
     */
    private const CURP_ENTIDAD_INEGI = [
        'AS' => '01', // Aguascalientes
        'BC' => '02', // Baja California
        'BS' => '03', // Baja California Sur
        'CC' => '04', // Campeche
        'CL' => '05', // Coahuila de Zaragoza
        'CM' => '06', // Colima
        'CS' => '07', // Chiapas
        'CH' => '08', // Chihuahua
        'DF' => '09', // Ciudad de México
        'DG' => '10', // Durango
        'GT' => '11', // Guanajuato
        'GR' => '12', // Guerrero
        'HG' => '13', // Hidalgo
        'JC' => '14', // Jalisco
        'MC' => '15', // México
        'MN' => '16', // Michoacán de Ocampo
        'MS' => '17', // Morelos
        'NT' => '18', // Nayarit
        'NL' => '19', // Nuevo León
        'OC' => '20', // Oaxaca
        'PL' => '21', // Puebla
        'QT' => '22', // Querétaro
        'QR' => '23', // Quintana Roo
        'SP' => '24', // San Luis Potosí
        'SL' => '25', // Sinaloa
        'SR' => '26', // Sonora
        'TC' => '27', // Tabasco
        'TS' => '28', // Tamaulipas
        'TL' => '29', // Tlaxcala
        'VZ' => '30', // Veracruz de Ignacio de la Llave
        'YN' => '31', // Yucatán
        'ZS' => '32', // Zacatecas
        'NE' => '88', // Nacido en el Extranjero
    ];

    /**
     * Aplana un expediente normalizado al map campo→valor SINBA.
     *
     * @param  array{
     *     establecimiento?: array{clues?: string|null},
     *     prestador?: array{curp?: string|null, nombre?: string|null, primer_apellido?: string|null, segundo_apellido?: string|null, pais_nacimiento?: scalar|null},
     *     paciente?: array{curp?: string|null, nombre?: string|null, primer_apellido?: string|null, segundo_apellido?: string|null, fecha_nacimiento?: string|null, edad?: int|string|null, sexo_biologico?: string|int|null, pais_nacimiento?: scalar|null, entidad_nacimiento?: scalar|null, derechohabiencia?: scalar|null},
     *     consulta?: array{fecha?: string|null, servicio_atencion?: scalar|null, visit_kind?: string|null, relacion_temporal?: scalar|null},
     *     somatometria?: array{peso?: scalar|null, talla_cm?: scalar|null, cintura_cm?: scalar|null, sistolica?: scalar|null, diastolica?: scalar|null, fc?: scalar|null, fr?: scalar|null, temperatura?: scalar|null, saturacion?: scalar|null, glucemia?: scalar|null},
     *     diagnosticos?: list<array{cie10?: string|null, confirmacion?: scalar|null, es_infantil?: bool|null, es_cronico?: bool|null}>,
     *  }  $expediente
     * @return array<string, scalar|null>  map listo para ExportConsultaExternaSinbaAction::execute()
     */
    public function execute(array $expediente): array
    {
        $establecimiento = $expediente['establecimiento'] ?? [];
        $prestador       = $expediente['prestador'] ?? [];
        $paciente        = $expediente['paciente'] ?? [];
        $consulta        = $expediente['consulta'] ?? [];
        $soma            = $expediente['somatometria'] ?? [];
        $diagnosticos    = array_values($expediente['diagnosticos'] ?? []);

        // FECHACONSULTA resuelta una sola vez: alimenta la var 24 y sirve de
        // referencia al guard de coherencia de FECHANACIMIENTO (iter #25).
        $fechaConsulta = $this->toSinbaDate($consulta['fecha'] ?? null);

        $map = [
            // Bloque 1 — Establecimiento y prestador
            'CLUES'                    => $establecimiento['clues'] ?? null,
            // PAISNACIMIENTO (var 2) = país de nacimiento del PRESTADOR. El valor
            // explícito del llamador gana; si falta, se deriva de la CURP del
            // prestador con la MISMA regla que PAISNACPACIENTE (entidad 01-32 →
            // México 142; NE/corta/desconocida → null). Anclado al ejemplo oficial
            // del PEC (CEX-EJEMPLOS-2410.txt): prestador OC (LOSD…MOC…) → 142;
            // prestador NE (SOXT…MNE…) → clave extranjera (11), NO derivable de la CURP.
            'PAISNACIMIENTO'           => $prestador['pais_nacimiento']
                ?? $this->paisNacimientoFromCurp($prestador['curp'] ?? null),
            'CURPPRESTADOR'            => $prestador['curp'] ?? null,
            'NOMBREPRESTADOR'          => $this->nombreIdentidad($prestador['nombre'] ?? null),
            'PRIMERAPELLIDOPRESTADOR'  => $this->nombreIdentidad($prestador['primer_apellido'] ?? null),
            // Segundo apellido ausente del prestador → "XX" (misma convención var
            // 12 que el paciente; verificado en la fila 2 del ejemplo oficial:
            // SOXT870925MNE… → SEGUNDOAPELLIDOPRESTADOR=XX).
            'SEGUNDOAPELLIDOPRESTADOR' => $this->segundoApellido($prestador['segundo_apellido'] ?? null),

            // Bloque 2 — Identidad del paciente
            'CURPPACIENTE'    => $paciente['curp'] ?? null,
            'NOMBRE'          => $this->nombreIdentidad($paciente['nombre'] ?? null),
            'PRIMERAPELLIDO'  => $this->nombreIdentidad($paciente['primer_apellido'] ?? null),
            'SEGUNDOAPELLIDO' => $this->segundoApellido($paciente['segundo_apellido'] ?? null),
            // El valor explícito (aplanado por el llamador) gana; si falta, se
            // deriva de las posiciones 5-10 de la CURP (aammdd + siglo).
            // Guard de coherencia cruzada (iter #25): una fecha de nacimiento
            // POSTERIOR a la de consulta es imposible (nadie nace después de ser
            // atendido) y aplica a CADA fuente por separado, ANTES del `??`, para
            // preservar el dato: una fecha explícita imposible cae al fallback
            // CURP, que puede traer una fecha coherente.
            'FECHANACIMIENTO' => $this->nacimientoNoPosteriorAConsulta(
                $this->toSinbaDate($paciente['fecha_nacimiento'] ?? null),
                $fechaConsulta,
            ) ?? $this->nacimientoNoPosteriorAConsulta(
                $this->fechaNacimientoFromCurp($paciente['curp'] ?? null),
                $fechaConsulta,
            ),
            // El valor explícito (aplanado por el llamador) gana; si falta, se
            // deriva de la CURP: nacimiento nacional (entidad 01-32) → México
            // (142). Extranjero (NE) o CURP inválida → null (no se inventa país).
            'PAISNACPACIENTE' => $paciente['pais_nacimiento']
                ?? $this->paisNacimientoFromCurp($paciente['curp'] ?? null),
            // Clave INEGI explícita (si el llamador ya la resolvió) gana; si no,
            // se deriva de las posiciones 12-13 de la CURP.
            'ENTIDADNACIMIENTO' => $paciente['entidad_nacimiento']
                ?? $this->entidadNacimientoFromCurp($paciente['curp'] ?? null),
            'SEXOCURP'        => $this->sexoFromCurp($paciente['curp'] ?? null),
            // Sexo biológico clínico explícito (aplanado por el llamador) gana; si
            // el EMR no lo capturó, se usa como FALLBACK el sexo registrado en la
            // CURP (posición 11), para no emitir el centinela -1 en un campo que
            // el PEC valida. NO es una equivalencia conceptual (CURP = sexo
            // registral; SEXOBIOLOGICO = dato clínico): es el mejor dato
            // disponible cuando el clínico falta. Anclado al ejemplo oficial del
            // PEC (CEX-EJEMPLOS-2410.txt): en las 2 filas reales SEXOBIOLOGICO
            // coincide con el sexo de la CURP (fila 1 PUVL…H → 1; fila 2 MAXG…H → 1).
            'SEXOBIOLOGICO'   => $this->normalizeSexo($paciente['sexo_biologico'] ?? null)
                ?? $this->sexoFromCurp($paciente['curp'] ?? null),
            // MIGRANTE (var 20) es un AUTORREPORTE del paciente ("se considera
            // migrante": 0 NO / 1 NACIONAL / 2 INTERNACIONAL / 3 RETORNADO /
            // -1 desconocido). NO es derivable de otro dato → passthrough del
            // valor explícito del llamador; ausente → null (el exporter emite -1).
            'MIGRANTE' => $paciente['migrante'] ?? null,
            // PAISPROCEDENCIA (var 21) SÍ es derivable de forma determinista de
            // MIGRANTE según la regla de validación cruzada del PEC
            // (GIIS-B015-04-11.pdf var 21). El valor explícito del llamador solo
            // aplica al caso INTERNACIONAL (catálogo PAIS != 142); el resto se deriva.
            'PAISPROCEDENCIA' => $this->paisProcedenciaFromMigrante(
                $paciente['migrante'] ?? null,
                $paciente['pais_procedencia'] ?? null,
            ),
            'DERECHOHABIENCIA' => $paciente['derechohabiencia'] ?? null,

            // Bloque 3 — Datos de la consulta
            'FECHACONSULTA'    => $fechaConsulta,
            'SERVICIOATENCION' => $consulta['servicio_atencion'] ?? null,
            // RELACIONTEMPORAL (var 42) = relación temporal del motivo de consulta:
            // "0 – PRIMERA VEZ" / "1 – SUBSECUENTE" (spec GIIS-B015-04-11.pdf var 42,
            // valores confirmados en el catálogo del PEC). EXCLIE SÍ captura este
            // dato: `consultations.visit_kind` es ENUM('PRIMERA_VEZ','SUBSECUENTE')
            // (create_consultations_table.php:21), i.e. exactamente esta semántica.
            // El valor SINBA explícito del llamador gana; si falta, se deriva del
            // visit_kind (PRIMERA_VEZ→0, SUBSECUENTE→1). Anclado al ejemplo oficial
            // del PEC (CEX-EJEMPLOS-2410.txt): RELACIONTEMPORAL solo toma 0 y 1 en
            // las 11 filas reales. Valor desconocido/ausente → null (centinela -1).
            'RELACIONTEMPORAL' => $consulta['relacion_temporal']
                ?? $this->relacionTemporalFromVisitKind($consulta['visit_kind'] ?? null),

            // Bloque 4 — Somatometría y signos vitales. Cada valor pasa por un
            // centinela numérico (ver somatometriaValida): valor no-numérico
            // ("N/A", "-", "" de un expediente migrado) o físicamente imposible
            // (negativo) → null, que el exporter emite como `-1`, en vez de
            // filtrarse crudo a un campo que el PEC valida (misma clase de pérdida
            // invisible que el saneo de CURP iter #7 y el guard CIE-11 iter #14).
            // NO valida rangos clínicos (eso exigiría los bounds del spec = otra
            // decisión); solo "es número finito ≥ 0". El valor numérico legítimo
            // pasa intacto ("explícito gana", sin reformateo lossy).
            'PESO'                => $this->somatometriaValida($soma['peso'] ?? null),
            'TALLA'               => $this->somatometriaValida($soma['talla_cm'] ?? null),
            'CIRCUNFERENCIACINTURA' => $this->somatometriaValida($soma['cintura_cm'] ?? null),
            'SISTOLICA'           => $this->somatometriaValida($soma['sistolica'] ?? null),
            'DIASTOLICA'          => $this->somatometriaValida($soma['diastolica'] ?? null),
            'FRECUENCIACARDIACA'  => $this->somatometriaValida($soma['fc'] ?? null),
            'FRECUENCIARESPIRATORIA' => $this->somatometriaValida($soma['fr'] ?? null),
            'TEMPERATURA'         => $this->somatometriaValida($soma['temperatura'] ?? null),
            'SATURACIONOXIGENO'   => $this->somatometriaValida($soma['saturacion'] ?? null),
            'GLUCEMIA'            => $this->somatometriaValida($soma['glucemia'] ?? null),
        ];

        // Edad del paciente EN LA FECHA DE CONSULTA, insumo de la regla de
        // CONFIRMACIONDIAGNOSTICA (var 44). El valor explícito del llamador gana;
        // si falta, se deriva de las dos fechas SINBA ya resueltas en el map
        // (FECHANACIMIENTO y FECHACONSULTA, ambas dd/mm/aaaa) — cálculo puro, sin
        // "hoy", así se mantiene testeable sin BD.
        $edad = $paciente['edad']
            ?? $this->edadEnAnios($map['FECHANACIMIENTO'] ?? null, $map['FECHACONSULTA'] ?? null);

        // Bloque 5 — Diagnósticos (hasta 3). El slot 1 alimenta el REQUIRED
        // CODIGOCIEDIAGNOSTICO1 que valida el exporter.
        foreach ([1, 2, 3] as $slot) {
            $dx = $diagnosticos[$slot - 1] ?? null;
            // CODIGOCIEDIAGNOSTICO (var 43/46/49): el CIE-10 del expediente,
            // normalizado al formato EXACTO del layout SINBA (sin punto, con el
            // relleno 'X' de la categoría de 3 posiciones). La normalización es
            // idempotente sobre un código ya en formato SINBA → el valor que el
            // llamador ya resolvió pasa intacto ("explícito gana"). El guard
            // CIE-11 (ver diagnosisCie10ForSinba) impide que un dx guardado en
            // CIE-11 se filtre a este campo, que SINBA exige en CIE-10.
            $map["CODIGOCIEDIAGNOSTICO{$slot}"]  = $this->diagnosisCie10ForSinba($dx);
            // CONFIRMACIONDIAGNOSTICA (var 44/47/50): el valor explícito del
            // llamador gana (passthrough histórico); si no viene, se deriva por
            // las reglas del spec usando las marcas del catálogo DGIS
            // DIAGNOSTICO_SIS que el llamador resuelve por CIE (es_infantil /
            // es_cronico) + edad + RELACIONTEMPORAL. Sin esas marcas → null (-1),
            // idéntico al comportamiento previo.
            $map["CONFIRMACIONDIAGNOSTICA{$slot}"] = $dx['confirmacion']
                ?? $this->confirmacionDiagnosticaFromRules(
                    $edad,
                    $map['RELACIONTEMPORAL'] ?? null,
                    $dx['es_infantil'] ?? null,
                    $dx['es_cronico'] ?? null,
                );
        }

        // Bloque 6 (programa) y todo lo no provisto quedan fuera del map →
        // el exporter los emite con `-1`. No los seteamos aquí a propósito.

        return $map;
    }

    /**
     * Y-m-d → dd/mm/aaaa (formato del PEC). Deja intacto lo que no calce.
     *
     * Guard de calendario (iter #18): un valor con FORMATO Y-m-d válido pero que
     * NO es una fecha real —el `0000-00-00` clásico de MySQL legacy, o un
     * imposible como `2026-02-30`— se descarta a `null` (`checkdate`), NO se
     * reformatea a `00/00/0000` / `30/02/2026`. Sin este guard la basura no-vacía
     * se colaba por dos caminos que el PEC acepta en silencio (pérdida de dato
     * invisible, misma clase que iter #7 padding CURP, #14 guard CIE-11, #16
     * centinela somatometría, #17 saneo de control):
     *   - FECHACONSULTA (REQUIRED): `00/00/0000` no es vacío → burla el centinela
     *     y llega al TXT; con `null` el exporter emite `-1` y el guard REQUIRED
     *     rechaza la fila (fail-safe: mejor omitir la consulta que cargar fecha
     *     falsa).
     *   - FECHANACIMIENTO: el garbage no-`null` "ganaba" al operador
     *     `?? fechaNacimientoFromCurp()` y anulaba el fallback que SÍ sabe derivar
     *     la fecha de la CURP. Con `null` el fallback se activa.
     * Misma filosofía preserva-dato ya aplicada en {@see fechaNacimientoFromCurp}
     * ("fecha imposible → null, no se fabrica"); aquí se cierra el otro camino.
     */
    private function toSinbaDate(?string $date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m)) {
            if (! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return null;
            }

            return "{$m[3]}/{$m[2]}/{$m[1]}";
        }

        return $date;
    }

    /**
     * Centinela numérico de somatometría/signos vitales (Bloque 4, vars 26-35).
     *
     * Devuelve el valor INTACTO si es un número finito y no-negativo; en
     * cualquier otro caso devuelve null (el exporter lo emite como `-1`). Motivo:
     * los expedientes migrados del legacy (FileMaker/MySQL CHAR) traen texto de
     * relleno ("N/A", "-", "SIN DATO"), cadena vacía o incluso negativos en las
     * columnas de vitales; sin este guard, el operador `?? null` del map NO los
     * atrapa (`""` y `"N/A"` no son null) y se filtran crudos a un campo que el
     * PEC valida → pérdida de dato invisible, no error (misma clase que el padding
     * de CURP, iter #7, y el guard CIE-11, iter #14).
     *
     * DELIBERADAMENTE mínimo: solo valida "es número finito ≥ 0", NO rangos
     * clínicos (peso 0.5-250, temperatura 30-45…). Aplicar los bounds exactos del
     * spec GIIS-B015 es una decisión aparte (requiere anclar cada rango al PDF
     * oficial); este guard cierra la fuga de basura sin inventar clínica. Un valor
     * numérico legítimo (int, float o string numérica) pasa SIN reformateo, para
     * no alterar la representación decimal que el PEC espera ("explícito gana").
     */
    private function somatometriaValida(mixed $value): mixed
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        // Medición físicamente imposible (negativa): peso, talla, TA, FC, FR,
        // temperatura °C, saturación, glucemia y cintura son todas ≥ 0.
        if ((float) $value < 0) {
            return null;
        }

        return $value;
    }

    /**
     * Posiciones 5-10 de la CURP (aammdd) → FECHANACIMIENTO en dd/mm/aaaa, con
     * desambiguación de siglo por la posición 17 (regla RENAPO: dígito 0-9 →
     * 1900s, letra A-Z → 2000s). Fallback SOLO cuando el expediente no trae
     * `fecha_nacimiento` explícita. CURP demasiado corta (sin la posición 17) o
     * fecha imposible (`checkdate` falla) → null: el exporter emite `-1` en vez
     * de arriesgar una fecha inventada. Anclado al ejemplo oficial del PEC
     * (ejemplos de la guía GIIS-B015): PUVL670102… → 02/01/1967.
     */
    private function fechaNacimientoFromCurp(?string $curp): ?string
    {
        $curp = $this->normalizeCurp($curp);
        // Necesita hasta la posición 17 (índice 16) para el siglo.
        if ($curp === null || strlen($curp) < 17) {
            return null;
        }

        $yy = substr($curp, 4, 2);
        $mm = substr($curp, 6, 2);
        $dd = substr($curp, 8, 2);

        if (! ctype_digit($yy) || ! ctype_digit($mm) || ! ctype_digit($dd)) {
            return null;
        }

        // Posición 17 (índice 16): dígito → siglo XX (19), letra → siglo XXI (20).
        $siglo = ctype_digit($curp[16]) ? '19' : '20';
        $anio  = (int) ($siglo . $yy);
        $mes   = (int) $mm;
        $dia   = (int) $dd;

        if (! checkdate($mes, $dia, $anio)) {
            return null;
        }

        return sprintf('%02d/%02d/%04d', $dia, $mes, $anio);
    }

    /** Posición 11 de la CURP → 1 (H) / 2 (M); null si no se puede derivar. */
    private function sexoFromCurp(?string $curp): ?string
    {
        $curp = $this->normalizeCurp($curp);
        if ($curp === null || strlen($curp) < 11) {
            return null;
        }

        // Ya viene en mayúsculas desde normalizeCurp().
        return match ($curp[10]) {
            'H' => '1',
            'M' => '2',
            default => null,
        };
    }

    /**
     * Posiciones 12-13 de la CURP → clave INEGI de entidad de nacimiento
     * (var 15 ENTIDADNACIMIENTO). Código RENAPO desconocido o CURP demasiado
     * corta → null (el exporter emite `-1`, sin arriesgar una clave inventada).
     */
    private function entidadNacimientoFromCurp(?string $curp): ?string
    {
        $curp = $this->normalizeCurp($curp);
        if ($curp === null || strlen($curp) < 13) {
            return null;
        }

        // Ya viene en mayúsculas desde normalizeCurp().
        $code = substr($curp, 11, 2);

        return self::CURP_ENTIDAD_INEGI[$code] ?? null;
    }

    /**
     * País de nacimiento del paciente (var 14 PAISNACPACIENTE) derivado de la
     * CURP: si las posiciones 12-13 son un código de entidad federativa
     * nacional (01-32 en el catálogo INEGI), el paciente nació en México →
     * clave SINBA 142. Si la CURP marca `NE` (extranjero), la sola CURP no
     * dice el país → null (el exporter emite `-1`; el llamador puede pasar el
     * valor explícito para ganarle a esta derivación). CURP corta/desconocida
     * → null, sin fabricar clave.
     */
    private function paisNacimientoFromCurp(?string $curp): ?string
    {
        $entidad = $this->entidadNacimientoFromCurp($curp);

        if ($entidad === null || $entidad === '88') {
            return null;
        }

        return self::PAIS_MEXICO_SINBA;
    }

    /**
     * PAISPROCEDENCIA (var 21) derivada de MIGRANTE (var 20) según la regla de
     * validación cruzada del PEC (spec GIIS-B015-04-11.pdf var 21):
     *   - migrante = '2' (INTERNACIONAL) → clave del catálogo PAIS del país de
     *     procedencia, que DEBE ser != '142' (México). No hay catálogo local
     *     para derivarla, así que manda el valor EXPLÍCITO del llamador; si no
     *     lo aportó, o aportó '142' (contradice el spec), → null (no se inventa
     *     el país; el exporter emite el centinela -1).
     *   - migrante = '1' (NACIONAL) o '3' (RETORNADO) → '142' (México), derivado.
     *   - migrante = '0' (NO) o '-1' (desconocido) → '-1', derivado.
     *   - migrante ausente/no resoluble → null (honesto: sin insumo no se fija).
     *
     * Determinista y sin reloj → testeable sin BD. La precedencia "explícito del
     * llamador gana" se limita al único caso donde el spec exige un dato externo
     * (INTERNACIONAL); en el resto la derivación es total y no admite override.
     *
     * @param  string|null  $migrante   valor SINBA de la var 20 (0/1/2/3/-1)
     * @param  string|null  $explicito  país de procedencia explícito del llamador
     *                                   (clave catálogo PAIS); solo usado si migrante='2'
     */
    private function paisProcedenciaFromMigrante(?string $migrante, ?string $explicito): ?string
    {
        if ($migrante === null || $migrante === '') {
            return null;
        }

        return match (trim($migrante)) {
            '2'      => ($explicito !== null && trim($explicito) !== ''
                        && trim($explicito) !== self::PAIS_MEXICO_SINBA)
                            ? trim($explicito)
                            : null,
            '1', '3' => self::PAIS_MEXICO_SINBA,
            '0', '-1' => '-1',
            default  => null,
        };
    }

    /**
     * Sexo EXCLIE → catálogo SINBA (1=Hombre, 2=Mujer).
     *
     * Convención EXCLIE verificada: `patients.sex` es ENUM('M','F') con
     * validación `in:M,F` (PatientStoreRequest.php:65,
     * 2026_01_20_001200_create_patients_table.php:22), donde **M=Masculino** y
     * **F=Femenino** → 1 y 2 respectivamente. Se aceptan además las formas de
     * palabra por robustez. Nota: EXCLIE nunca guarda 'H'; se tolera solo como
     * sinónimo inequívoco de Hombre. Cualquier valor no reconocido → null (el
     * exporter lo emite como `-1` en vez de arriesgar una miscodificación).
     */
    private function normalizeSexo(string|int|null $sexo): ?string
    {
        if ($sexo === null || $sexo === '') {
            return null;
        }

        $s = strtoupper(trim((string) $sexo));

        return match (true) {
            in_array($s, ['1', 'M', 'H', 'HOMBRE', 'MASCULINO', 'MALE'], true) => '1',
            in_array($s, ['2', 'F', 'MUJER', 'FEMENINO', 'FEMALE'], true)      => '2',
            default => null,
        };
    }

    /**
     * `consultations.visit_kind` → RELACIONTEMPORAL SINBA (var 42): PRIMERA_VEZ→
     * '0', SUBSECUENTE→'1' (spec GIIS-B015-04-11.pdf var 42: "0 – PRIMERA VEZ" /
     * "1 – SUBSECUENTE"). El ENUM de EXCLIE tiene exactamente esos dos valores
     * (create_consultations_table.php:21), así que el mapeo es 1:1. Se saneo con
     * trim+mayúsculas por robustez ante datos migrados; valor no reconocido →
     * null (el exporter emite `-1`, sin arriesgar una miscodificación).
     */
    private function relacionTemporalFromVisitKind(?string $visitKind): ?string
    {
        if ($visitKind === null) {
            return null;
        }

        return match (strtoupper(trim($visitKind))) {
            'PRIMERA_VEZ' => '0',
            'SUBSECUENTE' => '1',
            default       => null,
        };
    }

    /**
     * CONFIRMACIONDIAGNOSTICA (vars 44/47/50) por las reglas del spec
     * GIIS-B015-04-11 (var 44). NO es "confirmado/probable": es un flag
     * `1 – SI` / `0 – NO` / `-1` que vale **1 solo** cuando el diagnóstico es un
     * caso reportable por edad + marca del catálogo DGIS `DIAGNOSTICO_SIS`:
     *   (a) edad < 18  Y el CIE está marcado en `DIA_CAINFANTIL` (infantil), **o**
     *   (b) `relacionTemporal = 0` (PRIMERA VEZ), edad ≥ 20 Y el CIE está marcado
     *       en `DIA_CRONICOS` (crónico-degenerativo).
     * Un dx existente que no cae en (a) ni (b) → `'0'`. Las edades 18-19 nunca
     * confirman (así lo define el spec: (a) exige <18, (b) exige ≥20).
     *
     * Las marcas `DIA_CAINFANTIL`/`DIA_CRONICOS` viven en el catálogo DGIS por-CIE
     * (no viene en el repositorio); el llamador las resuelve y
     * las pasa como `es_infantil`/`es_cronico`. Si el llamador NO puede resolver
     * el catálogo (**ambas** banderas null) no hay forma de distinguir 0 de 1 con
     * certeza → se devuelve null y el exporter emite `-1`, preservando el
     * comportamiento previo (passthrough). Edad ausente/no numérica → lo mismo.
     */
    private function confirmacionDiagnosticaFromRules(
        int|string|null $edad,
        int|string|null $relacionTemporal,
        ?bool $esInfantil,
        ?bool $esCronico,
    ): ?string {
        // Sin ninguna marca del catálogo no se puede calcular 0 vs 1 con certeza.
        if ($esInfantil === null && $esCronico === null) {
            return null;
        }

        if ($edad === null || $edad === '' || ! is_numeric($edad)) {
            return null;
        }

        $edad = (int) $edad;

        // (a) Diagnóstico infantil en menor de 18.
        if ($edad < 18 && $esInfantil === true) {
            return '1';
        }

        // (b) Crónico-degenerativo en primera vez, edad ≥ 20.
        if ((string) $relacionTemporal === '0' && $edad >= 20 && $esCronico === true) {
            return '1';
        }

        return '0';
    }

    /**
     * Edad en años cumplidos entre dos fechas SINBA (dd/mm/aaaa): nacimiento y
     * consulta. Cálculo puro (sin "hoy"), insumo de
     * {@see self::confirmacionDiagnosticaFromRules()}. Cualquiera de las dos
     * fechas ausente/mal formada, o edad negativa (fechas invertidas) → null.
     */
    private function edadEnAnios(?string $nacimiento, ?string $consulta): ?int
    {
        $n = $this->parseSinbaDate($nacimiento);
        $c = $this->parseSinbaDate($consulta);

        if ($n === null || $c === null) {
            return null;
        }

        [$dn, $mn, $an] = $n;
        [$dc, $mc, $ac] = $c;

        $edad = $ac - $an;
        if ($mc < $mn || ($mc === $mn && $dc < $dn)) {
            $edad--;
        }

        return $edad < 0 ? null : $edad;
    }

    /**
     * Guard de coherencia cruzada FECHANACIMIENTO ↔ FECHACONSULTA (iter #25).
     *
     * `checkdate` (iter #18) valida cada fecha por SEPARADO, pero no su relación:
     * una fecha de nacimiento posterior a la de consulta calza el calendario y
     * sin embargo es imposible (el paciente no puede nacer después de ser
     * atendido). Es típico de fechas invertidas o de un typo de año en
     * expedientes migrados del legacy (FileMaker/MySQL). Sin este guard esa fecha
     * imposible se filtraba al TXT que el PEC valida en cruce —misma clase de
     * pérdida invisible que iter #7/#14/#16/#17/#18/#19/#20/#21/#22/#23/#24—, y de
     * paso {@see self::edadEnAnios()} ya la trataba como edad negativa (→ null)
     * para la confirmación dx, pero el CAMPO seguía saliendo con la fecha basura.
     *
     * Preserva-dato: devuelve la fecha de nacimiento SOLO si es coherente
     * (≤ consulta); si es posterior, → null (el llamador cae al fallback CURP o,
     * en última instancia, el exporter emite el centinela). Si la fecha de
     * consulta falta o no parsea, NO se puede comparar → passthrough (no se
     * rechaza lo que no se puede probar imposible). Ambas fechas ya vienen en
     * formato SINBA dd/mm/aaaa y validadas por `checkdate` aguas arriba.
     */
    private function nacimientoNoPosteriorAConsulta(?string $nacimiento, ?string $consulta): ?string
    {
        if ($nacimiento === null) {
            return null;
        }

        $n = $this->parseSinbaDate($nacimiento);
        $c = $this->parseSinbaDate($consulta);

        // Sin par comparable (consulta ausente/mal formada) no se puede probar
        // la imposibilidad → se conserva la fecha de nacimiento.
        if ($n === null || $c === null) {
            return $nacimiento;
        }

        [$dn, $mn, $an] = $n;
        [$dc, $mc, $ac] = $c;

        // Nacimiento estrictamente posterior a la consulta → imposible.
        if ([$an, $mn, $dn] > [$ac, $mc, $dc]) {
            return null;
        }

        return $nacimiento;
    }

    /** dd/mm/aaaa → [dia, mes, anio] enteros; formato distinto → null. */
    private function parseSinbaDate(?string $date): ?array
    {
        if ($date === null || ! preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $date, $m)) {
            return null;
        }

        return [(int) $m[1], (int) $m[2], (int) $m[3]];
    }

    /**
     * Segundo apellido ausente → "XX" (convención SINBA var 12; también var 6 del
     * prestador).
     *
     * Robustez de invisibles (2026-09-14, iteración #23): el `trim()` clásico NO
     * quita NBSP (U+00A0), ZWSP (U+200B), BOM, soft hyphen ni otros espacios/
     * invisibles Unicode —endémicos en copy-paste y en columnas CHAR del legacy
     * (FileMaker/MySQL), misma raíz que iter #21 (CURP) y #22 (CIE-10)—. Sin este
     * saneo, un segundo apellido que es SOLO invisibles (p. ej. un NBSP de
     * relleno) sobrevivía a `trim()` (`!== ''`) y se emitía TAL CUAL en vez del
     * centinela "XX" que el PEC valida: un byte basura (o un 0xA0 tras el
     * transcode ANSI de iter #19) colado a un campo REQUIRED — pérdida de dato
     * invisible, no error, misma familia que iter #7/#14/#16/#17/#18/#19/#20/#21/#22.
     * Y un apellido real con un invisible en los extremos ("GARCÍA" + ZWSP final)
     * arrastraba ese carácter al TXT.
     *
     * Se recortan los invisibles SOLO de los EXTREMOS (no {@see stripInvisible},
     * que quita TODOS): un apellido compuesto ("DE LA CRUZ") lleva espacios
     * internos legítimos que deben preservarse. Tras el recorte, vacío → "XX".
     */
    private function segundoApellido(?string $value): string
    {
        $value = $value !== null ? $this->trimInvisibleEdges($value) : '';

        return $value === '' ? self::NO_SECOND_SURNAME : $value;
    }

    /**
     * Recorta espacios y caracteres invisibles (ASCII y Unicode: NBSP, ZWSP, BOM,
     * soft hyphen, controles y caracteres de formato) SOLO de los extremos,
     * preservando los espacios internos legítimos. Complementa
     * {@see stripInvisible()} (que elimina TODOS los invisibles) para campos de
     * texto libre donde el espacio interno es significativo (apellidos
     * compuestos). Misma clase de caracteres y mismo fail-safe UTF-8: sobre bytes
     * que NO son UTF-8 válido (Latin-1 suelto del legacy) `preg_replace('/u')`
     * devuelve null → cae a `trim()` ASCII para no perder la cadena entera.
     */
    private function trimInvisibleEdges(string $value): string
    {
        $trimmed = preg_replace('/^[\p{Z}\p{Cc}\p{Cf}\s]+|[\p{Z}\p{Cc}\p{Cf}\s]+$/u', '', $value);

        return $trimmed ?? trim($value);
    }

    /**
     * Recorta invisibles de los EXTREMOS de un campo de texto REQUERIDO de
     * identidad: NOMBRE / PRIMERAPELLIDO del paciente y NOMBREPRESTADOR /
     * PRIMERAPELLIDOPRESTADOR del prestador (SINBA vars 4/5/10/11).
     *
     * Robustez de invisibles (iteración #26): estos campos se pasaban CRUDOS al
     * map. El {@see ExportConsultaExternaSinbaAction::sanitizeLayout} del exporter
     * solo colapsa los controles C0 + DEL y los espacios ASCII y hace `trim()`
     * ASCII — NO toca los invisibles Unicode (NBSP U+00A0, ZWSP U+200B, BOM,
     * soft hyphen), endémicos en copy-paste y en columnas CHAR del legacy
     * (FileMaker/MySQL). Peor aún: un NBSP en un extremo transcodifica en
     * Windows-1252 (iter #19) al byte 0xA0 LITERAL —no a mojibake— y se cuela como
     * espacio de no-ruptura pegado a un campo de identidad que el PEC acepta en
     * silencio (misma clase de pérdida invisible que iter #7/#14/#16/#17/#18/#19/
     * #20/#21/#22/#23/#24/#25). iter #23 ya cerró esto para el 2º apellido (vía el
     * centinela "XX"); aquí se extiende a los campos de identidad REQUERIDOS, que
     * no tienen centinela textual.
     *
     * Reusa {@see trimInvisibleEdges} (recorta SOLO los extremos, preservando los
     * espacios internos legítimos de nombres compuestos como "MA. DE LOS ANGELES"
     * o "DE LA CRUZ"). A diferencia de {@see segundoApellido}, NO sustituye el
     * vacío por "XX": si tras el recorte el campo queda vacío (era solo
     * invisibles) → null y el exporter emite su centinela `-1` (nunca fue un
     * nombre real). null/ausente → null (passthrough; sin cambio de contrato).
     */
    private function nombreIdentidad(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $limpio = $this->trimInvisibleEdges($value);

        return $limpio === '' ? null : $limpio;
    }

    /**
     * Sanea la CURP antes de derivar de ella cualquier variable SINBA: recorta
     * espacios y caracteres invisibles y la pasa a mayúsculas. Es el único
     * punto de normalización para las cuatro derivaciones por posición
     * (FECHANACIMIENTO, SEXOCURP, ENTIDADNACIMIENTO y PAISNAC via ENTIDAD).
     *
     * Por qué importa: los expedientes migrados del legacy llegan con CURP en
     * columnas CHAR (FileMaker/MySQL) que arrastran espacios de relleno y
     * capitalización inconsistente. Sin este saneo, `substr()` leería
     * posiciones corridas o `CURP_ENTIDAD_INEGI['oc']` no calzaría, y TODA la
     * derivación caería a null en silencio → el exporter emitiría el centinela
     * `-1` en campos que el PEC valida (pérdida de dato invisible, no error).
     *
     * Saneo (2026-09-12, iteración #21): además del trim de los extremos (iter
     * #7), se eliminan TODOS los caracteres invisibles —espacios internos,
     * espacios Unicode (NBSP U+00A0, EN/EM SPACE…), controles y caracteres de
     * formato/ancho-cero (ZWSP U+200B, WORD JOINER, BOM U+FEFF, soft hyphen
     * U+00AD)— porque un solo espacio o zero-width EN MEDIO de la CURP corre
     * todas las posiciones de `substr()` en silencio (misma pérdida invisible
     * que el padding de los extremos: endémico en copy-paste y en datos
     * migrados). La CURP es estrictamente [A-Z0-9]×18, así que ningún carácter
     * invisible es legítimo. NO se quita puntuación visible (guiones/puntos):
     * esa es otra normalización, deliberadamente fuera de alcance.
     * Cadena vacía tras el saneo → null.
     */
    private function normalizeCurp(?string $curp): ?string
    {
        if ($curp === null) {
            return null;
        }

        // Quita espacios (ASCII y Unicode), controles y caracteres de formato/
        // ancho-cero en CUALQUIER posición, no solo los extremos, y a mayúsculas.
        $curp = strtoupper($this->stripInvisible($curp));

        return $curp === '' ? null : $curp;
    }

    /**
     * Elimina TODO carácter invisible —espacios ASCII y Unicode (NBSP U+00A0,
     * EN/EM SPACE…), controles y caracteres de formato/ancho-cero (ZWSP U+200B,
     * WORD JOINER, BOM U+FEFF, soft hyphen U+00AD)— en CUALQUIER posición, no
     * solo los extremos.
     *
     * Saneo común de las dos derivaciones sensibles a caracteres basura de los
     * datos migrados del legacy (FileMaker/MySQL CHAR) y del copy-paste: la CURP
     * ({@see normalizeCurp}, iter #21) y el código CIE-10 del diagnóstico
     * ({@see cie10ToSinba}, iter #22). Un solo invisible EN MEDIO corre las
     * posiciones de `substr()` de la CURP o rompe el `preg_match` de categoría
     * del CIE-10 → derivación perdida en silencio (misma clase de pérdida
     * invisible que iter #7/#14/#16/#17/#18). NO quita puntuación visible
     * (guiones/puntos): eso es otra normalización (el punto del CIE-10 lo maneja
     * {@see cie10ToSinba} aparte).
     *
     * Fail-safe UTF-8: el modificador /u sobre bytes que NO son UTF-8 válido
     * (Latin-1 del legacy, p. ej. 0xF1 = ñ suelta) hace que preg_replace
     * devuelva null; en ese caso cae a un saneo ASCII para nunca perder la
     * cadena entera por un byte alto suelto.
     */
    private function stripInvisible(string $value): string
    {
        $stripped = preg_replace('/[\p{Z}\p{Cc}\p{Cf}\s]+/u', '', $value);

        if ($stripped === null) {
            $stripped = preg_replace('/\s+/', '', $value) ?? $value;
        }

        return $stripped;
    }

    /**
     * Resuelve CODIGOCIEDIAGNOSTICO1..3 (vars 43/46/49) desde un slot de
     * diagnóstico del expediente aplicando el **guard CIE-11**.
     *
     * El campo SINBA exige CIE-10 (Anillo 6 del MARCO_NORMATIVO: "CIE-11 es
     * adelanto, no cumplimiento"). Si el expediente guardó el diagnóstico en
     * CIE-11 (`code_system` = 'icd11'/'cie11'), NO se envía ese código a este
     * campo: no existe crosswalk 1:1 CIE-11→CIE-10 y un código CIE-11 (p. ej.
     * `5A11`, `BA00`) en la casilla CIE-10 sería un **diagnóstico equivocado que
     * el PEC aceptaría en silencio** (misma clase de pérdida invisible que el
     * padding de CURP, iter #7). Se emite el centinela (`null` → `-1`) hasta que
     * el llamador resuelva el CIE-10 con un crosswalk explícito.
     *
     * Sin `code_system` (contrato histórico del mapper) o con 'icd10'/'cie10'
     * → se asume CIE-10 y se normaliza con {@see cie10ToSinba} (comportamiento
     * previo intacto: passthrough del explícito, relleno 'X', quita el punto).
     */
    private function diagnosisCie10ForSinba(?array $dx): ?string
    {
        if ($dx === null) {
            return null;
        }

        $system = isset($dx['code_system'])
            ? strtolower(trim((string) $dx['code_system']))
            : null;

        // Sistema declarado distinto de CIE-10 (típicamente 'icd11') → centinela.
        // No fabricamos un CIE-10 a partir de un CIE-11 sin mapeo.
        if ($system !== null && $system !== '' && ! in_array($system, ['icd10', 'cie10'], true)) {
            return null;
        }

        return $this->cie10ToSinba($dx['cie10'] ?? null);
    }

    /**
     * Normaliza un código CIE-10 al formato EXACTO del layout SINBA
     * (CODIGOCIEDIAGNOSTICO1..3, vars 43/46/49): mayúsculas, sin punto decimal ni
     * caracteres invisibles (espacios ASCII/Unicode, zero-width; iter #22), y las
     * CATEGORÍAS de 3 posiciones (1 letra + 2 dígitos, sin subcategoría) se
     * rellenan a 4 con 'X'.
     *
     * Anclado al ejemplo oficial del PEC
     * (ejemplos de la guía GIIS-B015): las categorías
     * `R69`→`R69X` e `I10`→`I10X` aparecen rellenas con X, mientras las
     * subcategorías `E11.9`→`E119` y `M54.5`→`M545` solo pierden el punto.
     *
     * Por qué importa: los expedientes EMR guardan el CIE-10 con punto
     * (`E11.9`) o como categoría de 3 posiciones (`R69`); SINBA exige `E119` /
     * `R69X`. Sin este saneo el PEC rechazaría la línea o —peor— la aceptaría con
     * un código mal formado. La transformación es IDEMPOTENTE sobre un código ya
     * en formato SINBA (`E119`→`E119`, `R69X`→`R69X`), de modo que el valor que
     * el llamador ya resolvió correctamente pasa intacto ("explícito gana").
     *
     * Los códigos especiales del PEC que no calzan la forma categoría (p. ej.
     * `CP13`, `MT01`, ambos ya de 4 posiciones) pasan tal cual. Vacío/null →
     * null: el exporter emite el centinela `-1` (y dispara el guard de REQUIRED
     * en CODIGOCIEDIAGNOSTICO1) en vez de inventar una categoría.
     */
    private function cie10ToSinba(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        // Mayúsculas; fuera invisibles (ASCII y Unicode/NBSP/zero-width) y punto
        // decimal ("E11.9" → "E119"). Iter #22: el `str_replace([' ', …])` previo
        // solo quitaba el espacio ASCII, así que un NBSP/ZWSP INTERNO de un dato
        // migrado o copy-paged sobrevivía, rompía el `preg_match` de categoría de
        // abajo y un código malformado (p. ej. "E11\u{00A0}9", "R69\u{200B}") se
        // colaba al REQUIRED CODIGOCIEDIAGNOSTICO1 → pérdida invisible, misma clase
        // que el saneo de CURP (iter #21). `stripInvisible` los quita en cualquier
        // posición; el punto (visible) se sigue quitando aparte.
        $code = strtoupper(str_replace('.', '', $this->stripInvisible($code)));

        if ($code === '') {
            return null;
        }

        // Categoría CIE-10 de 3 posiciones (letra + 2 dígitos, sin subcategoría)
        // → relleno con 'X' a las 4 del campo SINBA (R69→R69X, I10→I10X).
        if (preg_match('/^[A-Z]\d{2}$/', $code) === 1) {
            return $code . 'X';
        }

        return $code;
    }
}

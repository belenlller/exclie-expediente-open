<?php

namespace App\Domain\Identity\Services;

/**
 * Validación local de la CURP: estructura oficial, fecha de nacimiento y dígito verificador. No consulta a RENAPO
 * (eso lo hace VerificamexCurpService, a petición). Es la única validación de formato para pacientes, médicos y portal.
 *
 * Fuentes de la estructura (consultadas el 28-nov-2026):
 * - Instructivo Normativo para la Asignación de la CURP, DOF 18-jun-2018, numeral TERCERO (cuadro de las 18
 *   posiciones): https://dof.gob.mx/nota_detalle_popup.php?codigo=5526717 . Su modificación (DOF 18-oct-2021,
 *   https://dof.gob.mx/nota_detalle_popup.php?codigo=5632965) solo cambia las posiciones 12 y 13.
 * - Reglas para la ejecución de los procedimientos para la asignación de la CURP, DGRNPI, 22-oct-2021, apartado 5
 *   (casos especiales) y caracteres 17 y 18:
 *   https://www.gob.mx/cms/uploads/attachment/file/681698/reglas_para_la_ejecucion_de_los_procedimientos_asignacion_de_la_curp.pdf
 *
 * Posiciones:
 *  1    inicial del primer apellido (la Ñ y los caracteres especiales se escriben X; sin apellidos, X).
 *  2    primera vocal interna del primer apellido; X si no tiene, si hay carácter especial o si las cuatro primeras
 *       letras forman una palabra inconveniente (Reglas 1.4, 1.8, 1.9 y 1.11).
 *  3    inicial del segundo apellido (X si solo tiene uno, Regla 1.10).
 *  4    inicial del nombre.
 *  5-10 fecha de nacimiento AAMMDD.
 *  11   sexo: H o M según el instructivo de 2018. RENAPO emite además CURP con X desde 2022 (personas no binarias,
 *       por resolución), por eso se acepta X.
 *  12-13 entidad de nacimiento (catálogo de las Reglas: 32 entidades y NE para nacidos en el extranjero).
 *  14-16 primeras consonantes internas de primer apellido, segundo apellido y nombre (X si no hay, Reglas 1.12-1.17).
 *  17   diferenciador: 0-9 para nacidos hasta 1999 y letra para nacidos desde 2000 (las Reglas dicen A-J; se admite
 *       cualquier letra por prudencia, para no rechazar una clave vigente). Define el siglo de la fecha.
 *  18   dígito verificador 0-9. Las Reglas solo dicen que lo calcula «un algoritmo»; se usa el de dominio público
 *       (el mismo de python-stdnum, stdnum/mx/curp.py): valor de cada uno de los 17 primeros caracteres en
 *       0-9, A-N, Ñ, O-Z (0 a 36), multiplicado por un peso de 18 a 2; dígito = (10 - suma mod 10) mod 10.
 *
 * No se revisa la lista de palabras inconvenientes (Anexo 1 de las Reglas): una clave emitida nunca empieza con una.
 *
 * Borrador (decisión de producto: la recepción captura la CURP y la va completando): las 16 primeras posiciones con la
 * estructura oficial y «XX» en lugar del diferenciador y el dígito. Así la arman desde el 29-nov-2026 la pantalla de alta
 * (Patients/Index.vue, generateCurpDraft) y Patient::curp_candidate. La posición 18 de una CURP real siempre es dígito,
 * así que un borrador con XX nunca pasa por completa. Antes se armaba con «00»: esos se siguen aceptando como borrador,
 * salvo que su dígito cuadre por azar (entonces son indistinguibles de una CURP completa). Se guarda sin revisar el
 * dígito y se muestra «por confirmar».
 * La misma regla, en el navegador: resources/js/Utils/curp.js.
 */
final class CurpValidator
{
    public const OK = null;

    public const ERROR_FORMATO = 'formato';

    public const ERROR_FECHA = 'fecha';

    public const ERROR_DIGITO = 'digito';

    /** Entidades de nacimiento (posiciones 12-13). */
    public const ENTIDADES = [
        'AS', 'BC', 'BS', 'CC', 'CL', 'CM', 'CS', 'CH', 'DF', 'DG', 'GT', 'GR', 'HG', 'JC', 'MC', 'MN', 'MS',
        'NT', 'NL', 'OC', 'PL', 'QT', 'QR', 'SP', 'SL', 'SR', 'TC', 'TS', 'TL', 'VZ', 'YN', 'ZS', 'NE',
    ];

    private const ALFABETO = '0123456789ABCDEFGHIJKLMNÑOPQRSTUVWXYZ';

    private const PATRON = '/^[A-Z][AEIOUX][A-Z]{2}[0-9]{6}[HMX][A-Z]{2}[B-DF-HJ-NP-TV-Z]{3}[0-9A-Z][0-9]$/';

    /** Las 16 primeras posiciones (sin diferenciador ni dígito). */
    private const PATRON_BASE = '/^[A-Z][AEIOUX][A-Z]{2}[0-9]{6}[HMX][A-Z]{2}[B-DF-HJ-NP-TV-Z]{3}$/';

    /** Lo que pone la pantalla de alta en las posiciones 17 y 18 mientras no se conocen (nunca cierra una CURP válida). */
    public const SUFIJO_BORRADOR = 'XX';

    /** Sufijo de los borradores guardados antes del 29-nov-2026. */
    public const SUFIJO_BORRADOR_ANTERIOR = '00';

    /** Mayúsculas y sin espacios, como se guarda. */
    public static function normalize(?string $curp): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', (string) $curp));
    }

    /** Estructura y fecha correctas, sin mirar el dígito verificador (sirve para reconocer que algo es una CURP). */
    public static function hasValidStructure(string $curp): bool
    {
        $problem = self::problem($curp);

        return $problem === self::OK || $problem === self::ERROR_DIGITO;
    }

    public static function isValid(string $curp): bool
    {
        return self::problem($curp) === self::OK;
    }

    /** null si la clave es válida; si no, ERROR_FORMATO, ERROR_FECHA o ERROR_DIGITO. Espera la clave normalizada. */
    public static function problem(string $curp): ?string
    {
        if (strlen($curp) !== 18 || ! preg_match(self::PATRON, $curp)) {
            return self::ERROR_FORMATO;
        }
        if (! in_array(substr($curp, 11, 2), self::ENTIDADES, true)) {
            return self::ERROR_FORMATO;
        }

        $siglo = ctype_digit($curp[16]) ? 1900 : 2000;
        $anio = $siglo + (int) substr($curp, 4, 2);
        if (! checkdate((int) substr($curp, 6, 2), (int) substr($curp, 8, 2), $anio)) {
            return self::ERROR_FECHA;
        }

        if ((int) $curp[17] !== self::checkDigit(substr($curp, 0, 17))) {
            return self::ERROR_DIGITO;
        }

        return self::OK;
    }

    /**
     * Borrador «por confirmar»: termina en XX (o en 00 sin ser una CURP completa válida, los anteriores) y sus 16
     * primeras posiciones tienen la estructura oficial (el siglo no se conoce: basta que la fecha exista en 1900 o 2000).
     */
    public static function isDraft(string $curp): bool
    {
        if (strlen($curp) !== 18) {
            return false;
        }
        $sufijo = substr($curp, 16);
        if ($sufijo === self::SUFIJO_BORRADOR_ANTERIOR) {
            if (self::problem($curp) === self::OK) {
                return false;
            }
        } elseif ($sufijo !== self::SUFIJO_BORRADOR) {
            return false;
        }
        $base = substr($curp, 0, 16);
        if (! preg_match(self::PATRON_BASE, $base) || ! in_array(substr($base, 11, 2), self::ENTIDADES, true)) {
            return false;
        }
        [$yy, $mm, $dd] = [(int) substr($base, 4, 2), (int) substr($base, 6, 2), (int) substr($base, 8, 2)];

        return checkdate($mm, $dd, 1900 + $yy) || checkdate($mm, $dd, 2000 + $yy);
    }

    /** Dígito verificador (posición 18) de los 17 primeros caracteres. */
    public static function checkDigit(string $first17): int
    {
        $valores = array_flip(mb_str_split(self::ALFABETO));
        $suma = 0;
        foreach (mb_str_split($first17) as $i => $caracter) {
            $suma += ($valores[$caracter] ?? 0) * (18 - $i);
        }

        return (10 - $suma % 10) % 10;
    }
}

// CURP en el navegador: la misma regla que app/Domain/Identity/Services/CurpValidator.php (estructura oficial, fecha,
// dígito verificador y borrador «por confirmar»). Las pruebas de los dos lados usan las mismas claves ficticias
// (tests/js/curp.test.mjs y tests/Unit/Identity/CurpValidatorTest.php).
const ALFABETO = [...'0123456789ABCDEFGHIJKLMNÑOPQRSTUVWXYZ']
const PATRON = /^[A-Z][AEIOUX][A-Z]{2}[0-9]{6}[HMX][A-Z]{2}[B-DF-HJ-NP-TV-Z]{3}[0-9A-Z][0-9]$/
const PATRON_BASE = /^[A-Z][AEIOUX][A-Z]{2}[0-9]{6}[HMX][A-Z]{2}[B-DF-HJ-NP-TV-Z]{3}$/
const ENTIDADES = new Set(['AS', 'BC', 'BS', 'CC', 'CL', 'CM', 'CS', 'CH', 'DF', 'DG', 'GT', 'GR', 'HG', 'JC', 'MC', 'MN', 'MS',
    'NT', 'NL', 'OC', 'PL', 'QT', 'QR', 'SP', 'SL', 'SR', 'TC', 'TS', 'TL', 'VZ', 'YN', 'ZS', 'NE'])

/** Posiciones 17 y 18 de un borrador nuevo: la 18 de una CURP real siempre es dígito, así que nunca cierra una válida. */
export const SUFIJO_BORRADOR = 'XX'
const SUFIJO_BORRADOR_ANTERIOR = '00'

export function normalizarCurp(valor) {
    return String(valor ?? '').replace(/\s+/g, '').toUpperCase()
}

function fechaExiste(anio, mes, dia) {
    const f = new Date(Date.UTC(anio, mes - 1, dia))
    return f.getUTCFullYear() === anio && f.getUTCMonth() === mes - 1 && f.getUTCDate() === dia
}

/** Dígito verificador (posición 18) de los 17 primeros caracteres. */
export function digitoVerificador(primeros17) {
    let suma = 0
    ;[...primeros17].forEach((c, i) => { suma += Math.max(0, ALFABETO.indexOf(c)) * (18 - i) })
    return (10 - (suma % 10)) % 10
}

/** CURP completa: estructura, entidad, fecha (siglo según la posición 17) y dígito verificador. */
export function curpCompletaValida(curp) {
    if (!PATRON.test(curp) || !ENTIDADES.has(curp.slice(11, 13))) return false
    const siglo = /[0-9]/.test(curp[16]) ? 1900 : 2000
    if (!fechaExiste(siglo + Number(curp.slice(4, 6)), Number(curp.slice(6, 8)), Number(curp.slice(8, 10)))) return false
    return Number(curp[17]) === digitoVerificador(curp.slice(0, 17))
}

/** Borrador «por confirmar»: 16 posiciones válidas y «XX» (o «00» sin ser una CURP completa válida, los anteriores). */
export function curpPorConfirmar(valor) {
    const curp = normalizarCurp(valor)
    if (curp.length !== 18) return false
    const sufijo = curp.slice(16)
    if (sufijo === SUFIJO_BORRADOR_ANTERIOR) {
        if (curpCompletaValida(curp)) return false
    } else if (sufijo !== SUFIJO_BORRADOR) {
        return false
    }
    const base = curp.slice(0, 16)
    if (!PATRON_BASE.test(base) || !ENTIDADES.has(base.slice(11, 13))) return false
    const [yy, mm, dd] = [Number(base.slice(4, 6)), Number(base.slice(6, 8)), Number(base.slice(8, 10))]
    return fechaExiste(1900 + yy, mm, dd) || fechaExiste(2000 + yy, mm, dd)
}

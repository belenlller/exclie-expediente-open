// Fechas del expediente (línea de tiempo, resumen y lectura).
//
// El servidor manda dos clases de fecha:
//  - hora de pared sin zona ("2026-11-26T19:20:00", consultas): se lee tal cual;
//  - instante con zona ("2026-11-09T22:54:00+00:00", cargas de estudios): se pasa a la hora local.
// Un resultado con solo fecha llega como medianoche UTC ("2026-11-18T00:00:00+00:00"); leído como
// instante caería el día anterior en México, así que medianoche exacta en UTC se lee como fecha.

import { tr } from '../../../i18n/interfaz/index.js'
const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic']
const MESES_LARGOS = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']

const SOLO_FECHA = /^\d{4}-\d{2}-\d{2}$/
const MEDIANOCHE_UTC = /^(\d{4}-\d{2}-\d{2})[T ]00:00:00(?:\.0+)?(?:Z|[+-]00:?00)$/
const CON_ZONA = /(?:Z|[+-]\d{2}:?\d{2})$/

export function esSoloFecha(valor) {
    const s = String(valor || '')
    return SOLO_FECHA.test(s) || MEDIANOCHE_UTC.test(s)
}

export function leerFecha(valor) {
    if (!valor) return null
    const s = String(valor).trim()
    let d
    if (SOLO_FECHA.test(s)) d = new Date(`${s}T00:00:00`)
    else if (MEDIANOCHE_UTC.test(s)) d = new Date(`${s.slice(0, 10)}T00:00:00`)
    else if (CON_ZONA.test(s)) d = new Date(s)
    else d = new Date(s.replace(' ', 'T'))
    return Number.isNaN(d.getTime()) ? null : d
}

export function mesCorto(fecha) {
    return fecha ? MESES[fecha.getMonth()] : ''
}

export function nombreMes(fecha) {
    return fecha ? MESES_LARGOS[fecha.getMonth()] : ''
}

/** "19:20", o cadena vacía si el dato es solo una fecha. */
export function horaCorta(valor) {
    if (!valor || esSoloFecha(valor)) return ''
    const d = leerFecha(valor)
    return d ? `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}` : ''
}

/** "26 nov 2026" (sin año si es el actual cuando `corto` es verdadero). */
export function fechaLegible(valor, { corto = false } = {}) {
    const d = valor instanceof Date ? valor : leerFecha(valor)
    if (!d) return ''
    const anio = corto && d.getFullYear() === new Date().getFullYear() ? '' : ` ${d.getFullYear()}`
    return `${d.getDate()} ${MESES[d.getMonth()]}${anio}`
}

/** Meses completos entre dos fechas (la primera es la más antigua). */
export function mesesEntre(antes, despues) {
    if (!antes || !despues) return 0
    return Math.floor((despues.getTime() - antes.getTime()) / (30.44 * 864e5))
}

/** "hoy", "ayer", "hace 5 días", "hace 3 meses", "hace 2 años". */
export function haceCuanto(fecha) {
    if (!fecha) return ''
    const hoy = new Date()
    const a = new Date(fecha.getFullYear(), fecha.getMonth(), fecha.getDate())
    const b = new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate())
    const dias = Math.round((b - a) / 864e5)
    if (dias <= 0) return tr('hoy')
    if (dias === 1) return tr('ayer')
    if (dias < 60) return tr`hace ${dias} días`
    const meses = Math.floor(dias / 30.44)
    if (meses < 24) return tr`hace ${meses} meses`
    return tr`hace ${Math.floor(dias / 365.25)} años`
}

export function claveEvento(event) {
    return event ? `${event.type}_${event.id}` : null
}

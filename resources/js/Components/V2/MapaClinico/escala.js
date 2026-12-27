// Escala de tiempo del mapa clínico: JavaScript puro (sin Vue ni DOM) para poder probarlo con `node --test`.
// Las fechas llegan del servidor como 'YYYY-MM-DD' (fecha del consultorio) y se manejan como milisegundos al
// mediodía local, para que ningún cambio de horario mueva un evento de día.

import { tr } from '../../../i18n/interfaz/index.js'
export const DIA = 864e5
export const MES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic']
/** Ventana más corta que se permite al acercar. */
export const SPAN_MIN = 21 * DIA

/** 'YYYY-MM-DD' → milisegundos al mediodía local. */
export function dia(s) {
    if (!s) return NaN
    const [y, m, d] = String(s).slice(0, 10).split('-').map(Number)
    return new Date(y, (m || 1) - 1, d || 1, 12, 0, 0, 0).getTime()
}

/** Milisegundos → 'YYYY-MM-DD' (fecha local). */
export function isoDe(t) {
    const d = new Date(t)
    const p = (n) => String(n).padStart(2, '0')
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`
}

/** «3 mar» si es del año de referencia; «3 mar 2025» si no. */
export function fechaCorta(t, anioRef = null) {
    const d = new Date(t)
    if (isNaN(d)) return ''
    const base = `${d.getDate()} ${MES[d.getMonth()]}`
    return anioRef !== null && d.getFullYear() === anioRef ? base : `${base} ${d.getFullYear()}`
}

/** Siempre con año: «3 mar 2026». */
export function fechaLarga(s) {
    return fechaCorta(typeof s === 'number' ? s : dia(s))
}

/** Meses completos aproximados entre dos instantes. */
export function mesesEntre(a, b) {
    return Math.round((b - a) / (30.4375 * DIA))
}

/** «7 meses sin visitas», «1 año sin visitas», «2 años y 3 meses sin visitas». */
export function textoHueco(meses) {
    if (meses < 12) return tr`${meses} meses sin visitas`
    const a = Math.floor(meses / 12)
    const m = meses % 12
    const anios = a === 1 ? '1 año' : `${a} años`
    return m ? `${anios} y ${m} ${m === 1 ? 'mes' : 'meses'} sin visitas` : `${anios} sin visitas`
}

/**
 * Límites de todo lo que hay en el mapa, con un margen a cada lado.
 * El final nunca queda antes de hoy: «hoy» siempre se puede ver. El fin calculado de una receta (fecha más duración)
 * no estira la ventana hacia el futuro: ese tramo se dibuja cortado, como «sigue».
 */
export function limites(mapa) {
    const fechas = []
    const add = (s) => { const t = dia(s); if (!isNaN(t)) fechas.push(t) }
    for (const v of mapa?.visits || []) add(v.date)
    for (const d of mapa?.diagnoses || []) { add(d.start); add(d.end) }
    for (const t of mapa?.treatment || []) for (const s of t.segments || []) add(s.start)
    for (const s of mapa?.studies || []) add(s.date)
    for (const p of mapa?.vitals?.weight || []) add(p.date)
    for (const p of mapa?.vitals?.bp || []) add(p.date)

    const hoy = dia(mapa?.today) || Date.now()
    const primero = fechas.length ? Math.min(...fechas) : hoy
    const ultimo = Math.max(hoy, ...(fechas.length ? fechas : [hoy]))
    const span = Math.max(ultimo - primero, SPAN_MIN)
    const pad = Math.max(10 * DIA, span * 0.03)
    let min = primero - pad
    let max = ultimo + pad
    if (max - min < 45 * DIA) { // historia muy corta: se centra en una ventana mínima
        const c = (min + max) / 2
        min = c - 22.5 * DIA
        max = c + 22.5 * DIA
    }
    return { min, max, hoy, primero, ultimo, hayDatos: fechas.length > 0 }
}

/** Ajusta [a, b] a los límites y al tamaño mínimo y máximo de ventana. */
export function ventana(a, b, lim) {
    const total = lim.max - lim.min
    const s = Math.max(Math.min(SPAN_MIN, total), Math.min(total, b - a))
    const a2 = Math.max(lim.min, Math.min(a, lim.max - s))
    return [a2, a2 + s]
}

/** Acerca (factor < 1) o aleja (factor > 1) dejando fijo el instante que está en la fracción f de la ventana. */
export function acercar(t0, t1, f, factor, lim) {
    const t = t0 + f * (t1 - t0)
    const s = (t1 - t0) * factor
    return ventana(t - f * s, t - f * s + s, lim)
}

/** Mueve la ventana dt milisegundos. */
export function desplazar(t0, t1, dt, lim) {
    return ventana(t0 + dt, t1 + dt, lim)
}

/** Ventana de un periodo: '3m', 'anio' o 'todo'. Termina en el final de los límites (hoy más el margen). */
export function rangoDePeriodo(periodo, lim) {
    if (periodo === 'todo') return [lim.min, lim.max]
    const dias = periodo === '3m' ? 92 : 366
    return ventana(lim.max - dias * DIA, lim.max, lim)
}

/** ¿La ventana [t0, t1] es la de ese periodo? (para marcar el botón). */
export function esPeriodo(periodo, t0, t1, lim) {
    const [a, b] = rangoDePeriodo(periodo, lim)
    return Math.abs(a - t0) < DIA && Math.abs(b - t1) < DIA
}

/** Periodo al abrir: el año si hay visitas recientes y la historia es más larga; si no, todo. */
export function periodoInicial(mapa, lim) {
    const haceUnAnio = lim.hoy - 365 * DIA
    const reciente = (mapa?.visits || []).some((v) => dia(v.date) >= haceUnAnio)
    return reciente && lim.primero < haceUnAnio ? 'anio' : 'todo'
}

/** Posición en porcentaje de la ventana. */
export function x(t, t0, t1) {
    return ((t - t0) / (t1 - t0)) * 100
}

/**
 * Rótulos del eje según el ancho disponible (px): semanas, meses, trimestres o años, sin que se encimen.
 * Devuelve [{ t, texto }].
 */
export function marcas(t0, t1, ancho = 800) {
    const span = t1 - t0
    const cabe = Math.max(2, Math.floor(ancho / 56)) // un rótulo cada ~56 px como mínimo
    const out = []
    if (span / (7 * DIA) <= cabe) {
        const g = new Date(t0)
        g.setHours(12, 0, 0, 0)
        g.setDate(g.getDate() + ((8 - g.getDay()) % 7)) // el lunes siguiente
        for (; g.getTime() <= t1; g.setDate(g.getDate() + 7)) out.push({ t: g.getTime(), texto: `${g.getDate()} ${MES[g.getMonth()]}` })
        return out
    }
    const meses = span / (30.4375 * DIA)
    const paso = [1, 2, 3, 6, 12, 24, 60].find((p) => meses / p <= cabe) || 120
    const f = new Date(t0)
    f.setDate(1)
    f.setHours(12, 0, 0, 0)
    if (f.getTime() < t0) f.setMonth(f.getMonth() + 1)
    // Alinea al paso (trimestres en ene/abr/jul/oct, años en enero).
    while ((f.getFullYear() * 12 + f.getMonth()) % paso !== 0) f.setMonth(f.getMonth() + 1)
    for (; f.getTime() <= t1; f.setMonth(f.getMonth() + paso)) {
        const texto = paso >= 12 ? String(f.getFullYear()) : `${MES[f.getMonth()]}${f.getMonth() === 0 ? ' ' + f.getFullYear() : ''}`
        out.push({ t: f.getTime(), texto })
    }
    return out
}

/**
 * Periodos largos sin visitas que caben en pantalla con su rótulo. visitas: [{ date }] en orden.
 * Devuelve [{ x0, x1, texto }] en porcentaje.
 */
export function huecos(visitas, t0, t1, ancho = 800, mesesMin = 3) {
    const out = []
    for (let k = 1; k < visitas.length; k++) {
        const a = dia(visitas[k - 1].date)
        const b = dia(visitas[k].date)
        const m = mesesEntre(a, b)
        if (m < mesesMin) continue
        const x0 = Math.max(0, x(a, t0, t1))
        const x1 = Math.min(100, x(b, t0, t1))
        if (((x1 - x0) / 100) * ancho < 150) continue // sin espacio para el rótulo
        out.push({ x0, x1, texto: textoHueco(m) })
    }
    return out
}

/** Índice de la visita más cercana al instante t (-1 si no hay). */
export function visitaCercana(visitas, t) {
    let k = -1
    let d = Infinity
    visitas.forEach((v, i) => {
        const dd = Math.abs(dia(v.date) - t)
        if (dd < d) { d = dd; k = i }
    })
    return k
}

/** Escala vertical de una serie (0-100, arriba = mayor) con margen; estable aunque cambie la ventana. */
export function escalaY(valores, arriba = 18, abajo = 86) {
    const vs = valores.filter((v) => typeof v === 'number' && !isNaN(v))
    if (!vs.length) return () => 50
    const mn = Math.min(...vs)
    const mx = Math.max(...vs)
    if (mx === mn) return () => (arriba + abajo) / 2
    return (v) => abajo - ((v - mn) / (mx - mn)) * (abajo - arriba)
}

/** Suavizado de las transiciones (salida cúbica). */
export function suave(q) {
    return 1 - Math.pow(1 - q, 3)
}

/** Ida y vuelta suave para el recorrido. */
export function suaveIdaVuelta(q) {
    return q < 0.5 ? 2 * q * q : 1 - Math.pow(-2 * q + 2, 2) / 2
}

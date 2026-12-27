// Renglones de la línea de tiempo del expediente: «Hoy», rótulos de mes, periodos sin visitas, eventos y
// «años anteriores» plegados. Sin Vue, para probarlo con node --test (tests/js/expedienteLinea.test.mjs).

import { leerFecha, nombreMes, mesesEntre, claveEvento } from './fechas.js'
import { tr } from '../../../i18n/interfaz/index.js'

/** Meses sin actividad a partir de los cuales se rotula el hueco. */
export const MESES_PAUSA = 3

/**
 * @param {Array<{type: string, id: number|string, date: string}>} eventos  del más nuevo al más viejo (orden del servidor)
 * @param {{ filtro?: string, anteriores?: boolean, anioActual?: number }} opciones
 * @returns {Array<object>} renglones: { tipo: 'hoy'|'mes'|'pausa'|'ev'|'antes', key, ... }
 */
export function armarRenglones(eventos, { filtro = 'all', anteriores = false, anioActual = new Date().getFullYear() } = {}) {
    const todos = eventos || []
    const visibles = filtro === 'all' ? todos : todos.filter((e) => e.type === filtro)

    // Se muestran el año en curso y, si no hubo nada este año, el del evento más reciente; lo demás se pliega.
    const masReciente = todos.length ? leerFecha(todos[0].date) : null
    const corte = Math.min(anioActual, masReciente?.getFullYear() ?? anioActual)

    // El hueco se mide entre dos eventos consecutivos de la lista: si pasaron 3 meses o más sin nada, tampoco
    // hubo visitas. Con un filtro de estudios no se rotula (entre dos laboratorios puede haber consultas).
    const conPausas = filtro === 'all' || filtro === 'consultation'

    const out = [{ tipo: 'hoy', key: 'hoy' }]
    let mesPrevio = null
    let diaPrevio = null
    let fechaPrevia = null
    let plegados = 0

    for (const e of visibles) {
        const fecha = leerFecha(e.date)
        if (!fecha) continue
        if (!anteriores && fecha.getFullYear() < corte) {
            plegados++
            continue
        }
        if (conPausas && fechaPrevia) {
            const meses = mesesEntre(fecha, fechaPrevia)
            if (meses >= MESES_PAUSA) {
                out.push({ tipo: 'pausa', key: `pausa_${claveEvento(e)}`, meses, texto: tr`${meses} meses sin visitas` })
            }
        }
        const mes = `${fecha.getFullYear()}-${fecha.getMonth()}`
        if (mes !== mesPrevio) {
            out.push({ tipo: 'mes', key: `mes_${mes}`, texto: `${nombreMes(fecha)} ${fecha.getFullYear()}` })
            mesPrevio = mes
            diaPrevio = null
        }
        const dia = fecha.toDateString()
        out.push({ tipo: 'ev', key: claveEvento(e), e, fecha, mismoDia: dia === diaPrevio })
        diaPrevio = dia
        fechaPrevia = fecha
    }

    if (plegados > 0) {
        out.push({ tipo: 'antes', key: 'antes', plegados, texto: tr`${corte - 1} y antes · ${plegados} ${plegados === 1 ? tr('evento') : tr('eventos')}` })
    }
    return out
}

/** Una liga externa solo se abre si es http(s): nunca `javascript:` ni otros esquemas. */
export function ligaSegura(url) {
    return typeof url === 'string' && /^https?:\/\//i.test(url.trim()) ? url.trim() : null
}

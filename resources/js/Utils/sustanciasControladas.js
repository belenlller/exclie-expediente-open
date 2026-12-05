// Sustancias que el decreto del DOF 15-ene-2026 agregó al art. 245 de la Ley General de Salud (vigentes desde el
// 14-jul-2026). Mismos datos y misma coincidencia que app/Domain/Clinical/Services/ControlledSubstances.php: palabra
// completa, sin acentos ni mayúsculas. Solo el tramadol propone grupo; las demás solo avisan. El grupo lo decide el médico.
// La fuente única vive en resources/views/legal (el despliegue la copia al servidor para el PHP); aquí se incorpora al
// compilar. Huella SHA-256 del archivo de datos: e4105f79832ff13106ea5e38d5697be78d2cdca863daece069e18c47e4a6e4ed
// (si cambia el archivo, cambia esta huella: la prueba SinLecturaDeResourcesJsTest lo exige y así se recompila el frontend).
import datos from '../../views/legal/sustancias-controladas-lgs-245.json'

const ORDEN_GRUPO = { I: 1, II: 2, III: 3, IV: 4, V: 5 }

export const SUSTANCIAS_CONTROLADAS = datos.sustancias
export const CONTROLADAS_VIGENTES_DESDE = datos.vigente_desde

function normalizar(texto) {
    return String(texto || '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, ' ')
        .trim()
}

/** Sustancias reconocidas en el texto del medicamento (nombre y genérico). */
export function detectarSustancias(texto) {
    const pajar = ` ${normalizar(texto)} `
    if (!pajar.trim()) return []
    return SUSTANCIAS_CONTROLADAS.filter((s) => s.terminos.some((t) => pajar.includes(` ${normalizar(t)} `)))
}

/** Grupo de receta propuesto: hoy solo el del tramadol (las demás solo avisan), o null. */
export function grupoPropuesto(sustancias) {
    const grupos = (sustancias || []).map((s) => s.grupo).filter(Boolean)
    if (!grupos.length) return null
    return grupos.sort((a, b) => ORDEN_GRUPO[a] - ORDEN_GRUPO[b])[0]
}

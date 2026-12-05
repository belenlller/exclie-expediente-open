// Resumen clínico que se guarda solo para dejar el ancho al historial (expediente, 28-nov-2026).
//
// Modos (el médico elige; se recuerda en este navegador, sin tocar la base):
//  - 'avanza': se guarda al bajar en la página y vuelve al regresar arriba (por omisión);
//  - 'reloj':  se guarda a los 12 segundos, con cuenta visible que se detiene con el cursor encima;
//  - 'fijo':   siempre visible.
// «Fijar» lo deja visible en cualquier modo. Mientras se lee un evento, el panel no se guarda.

import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'

const CLAVE = 'exclie.expediente.resumen'
export const SEGUNDOS = 12
export const MODOS = [
    { value: 'avanza', title: 'Se guarda al avanzar en la página' },
    { value: 'reloj', title: `Se guarda a los ${SEGUNDOS} segundos` },
    { value: 'fijo', title: 'Siempre visible' },
]
const UMBRAL = 140

function leerPreferencia() {
    try {
        const v = JSON.parse(window.localStorage.getItem(CLAVE) || '{}')
        return v && typeof v === 'object' ? v : {}
    } catch {
        return {}
    }
}

function guardarPreferencia(valor) {
    try {
        window.localStorage.setItem(CLAVE, JSON.stringify(valor))
    } catch {
        // Navegación privada o almacenamiento bloqueado: el modo vale solo en esta visita.
    }
}

/**
 * El layout V2 desplaza dentro de un contenedor propio, no el documento: se busca el primer ancestro
 * con desplazamiento vertical; si no hay, se usa la ventana.
 */
function buscarContenedor(el) {
    let nodo = el?.parentElement
    while (nodo && nodo !== document.body && nodo !== document.documentElement) {
        const oy = getComputedStyle(nodo).overflowY
        if (oy === 'auto' || oy === 'scroll' || oy === 'overlay') return nodo
        nodo = nodo.parentElement
    }
    return null
}

/**
 * @param {{ activo: import('vue').Ref<boolean>, leyendo: import('vue').Ref<boolean>, raiz: import('vue').Ref<HTMLElement|null> }} opciones
 *   activo: el panel está en pantalla (pestaña Historial y ancho de escritorio).
 *   raiz: elemento de la página, para encontrar el contenedor que desplaza.
 */
export function useResumenPlegable({ activo, leyendo, raiz }) {
    const pref = leerPreferencia()
    const modo = ref(MODOS.some((m) => m.value === pref.modo) ? pref.modo : 'avanza')
    const fijado = ref(pref.fijado === true)
    const plegado = ref(false)
    const encima = ref(false)
    const resta = ref(SEGUNDOS)
    let reloj = null
    let ancla = 0
    let contenedor = null
    const enDocumento = ref(true)
    const posicion = () => (contenedor ? contenedor.scrollTop : window.scrollY)

    const siempre = computed(() => modo.value === 'fijo' || fijado.value)
    const conReloj = computed(() => modo.value === 'reloj' && !fijado.value)

    function detener() {
        if (reloj) clearInterval(reloj)
        reloj = null
    }

    /** Muestra el panel y vuelve a empezar la cuenta (pastilla «Resumen clínico» o cambio de modo). */
    function mostrar() {
        detener()
        resta.value = SEGUNDOS
        plegado.value = false
        ancla = typeof window !== 'undefined' ? posicion() : 0
        if (!conReloj.value) return
        reloj = setInterval(() => {
            if (encima.value || leyendo.value || !activo.value) return
            resta.value -= 1
            if (resta.value <= 0) {
                detener()
                plegado.value = true
            }
        }, 1000)
    }

    function alDesplazar() {
        if (modo.value !== 'avanza' || siempre.value || leyendo.value || !activo.value) return
        const y = posicion()
        if (y < UMBRAL) {
            ancla = 0
            plegado.value = false
        } else if (y > Math.max(UMBRAL, ancla + UMBRAL)) {
            plegado.value = true
        }
    }

    watch([modo, fijado], () => {
        guardarPreferencia({ modo: modo.value, fijado: fijado.value })
        mostrar()
    })
    watch(leyendo, (si) => {
        if (si) {
            plegado.value = false
            detener()
        } else {
            mostrar()
        }
    })

    onMounted(() => {
        contenedor = buscarContenedor(raiz?.value)
        enDocumento.value = !contenedor
        ;(contenedor || window).addEventListener('scroll', alDesplazar, { passive: true })
        mostrar()
    })
    onBeforeUnmount(() => {
        ;(contenedor || window).removeEventListener('scroll', alDesplazar)
        detener()
    })

    return { modo, fijado, plegado, encima, resta, conReloj, mostrar, enDocumento }
}

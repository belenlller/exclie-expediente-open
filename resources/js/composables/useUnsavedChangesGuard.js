// resources/js/composables/useUnsavedChangesGuard.js
//
// Aviso del navegador al cerrar o recargar la pestaña con cambios sin guardar (D-13, auditoría 2026-11-28).
// La foto de referencia se toma en la primera interacción (tecla o clic): así no cuentan los ajustes que los
// componentes del formulario hacen al montarse. No guarda borradores en ningún lado (decisión del dueño).
//
// No se pregunta mientras el formulario se envía ni después de que el servidor aceptó el guardado (revisión B-4,
// caso T12H del 28-nov): si hubo un despliegue de frontend a mitad de la captura, la visita que sigue al guardado
// responde 409 con X-Inertia-Location hacia la consulta ya creada e Inertia recarga la página. Preguntar ahí dejaba al
// médico frente al formulario lleno, y al guardar otra vez quedaban dos consultas. Por eso la pantalla envía con
// `visitOptions(...)` y deja de poder enviar en cuanto `aceptado` es verdadero.
import { onBeforeUnmount, onMounted, readonly, ref } from 'vue'
import axios from 'axios'

/** ¿La URL es la de una consulta guardada (/v2/consultations/{id})? `/create` y `/{id}/edit` son el regreso de un rechazo. */
export function esConsultaGuardada(url) {
    if (!url) return false
    try {
        const base = typeof window !== 'undefined' && window.location?.href ? window.location.href : 'http://localhost/'
        return /^\/v2\/consultations\/\d+\/?$/.test(new URL(String(url), base).pathname)
    } catch {
        return false
    }
}

export function useUnsavedChangesGuard(form) {
    let baseline = null
    let enviando = false
    const aceptado = ref(false)

    const snapshot = () => {
        try {
            return JSON.stringify(form.data())
        } catch {
            return null
        }
    }

    const markInteraction = () => {
        if (baseline === null) baseline = snapshot()
    }

    /** ¿Cambió algo desde que el usuario empezó a capturar? */
    function hasUnsavedChanges() {
        return baseline !== null && snapshot() !== baseline
    }

    /** Después de salir a propósito sin guardar, o de guardar sin cambiar de página. */
    function markSaved() {
        baseline = null
    }

    function onBeforeUnload(event) {
        if (form.processing || enviando || aceptado.value) return
        if (!hasUnsavedChanges()) return
        event.preventDefault()
        event.returnValue = '' // Chrome y Safari solo muestran su aviso genérico.
    }

    /**
     * Opciones para form.post / form.put (se pueden anidar con las de useConsultationSaveErrors): marca el envío y el
     * guardado aceptado sin quitar los callbacks que pase la pantalla.
     */
    function visitOptions(extra = {}) {
        let interceptor = null
        let rutaEnvio = null
        const soltar = () => {
            if (interceptor !== null) axios.interceptors.response.eject(interceptor)
            interceptor = null
        }
        // Inertia hace sus visitas con la instancia por omisión de axios; el 409 de cambio de versión llega aquí antes de
        // que Inertia recargue hacia X-Inertia-Location. Solo cuenta la respuesta a este envío.
        const revisar = (res) => {
            if (!enviando || res?.status !== 409) return
            let ruta = null
            try { ruta = new URL(String(res.config?.url ?? ''), window.location.href).pathname } catch { /* sin URL */ }
            if (rutaEnvio && ruta !== rutaEnvio) return
            if (esConsultaGuardada(res.headers?.['x-inertia-location'])) aceptado.value = true
        }

        return {
            ...extra,
            onStart: (visit) => {
                enviando = true
                try { rutaEnvio = new URL(String(visit?.url?.href ?? visit?.url ?? ''), window.location.href).pathname } catch { rutaEnvio = null }
                soltar()
                interceptor = axios.interceptors.response.use(
                    (res) => { revisar(res); return res },
                    (error) => { revisar(error?.response); return Promise.reject(error) },
                )
                return extra.onStart?.(visit)
            },
            onSuccess: (page) => {
                aceptado.value = true
                return extra.onSuccess?.(page)
            },
            onFinish: (visit) => {
                soltar()
                enviando = false
                return extra.onFinish?.(visit)
            },
        }
    }

    onMounted(() => {
        window.addEventListener('beforeunload', onBeforeUnload)
        document.addEventListener('keydown', markInteraction, true)
        document.addEventListener('pointerdown', markInteraction, true)
    })

    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', onBeforeUnload)
        document.removeEventListener('keydown', markInteraction, true)
        document.removeEventListener('pointerdown', markInteraction, true)
    })

    // `aceptado`: el servidor ya guardó; la pantalla deshabilita «Guardar» hasta que la navegación termine.
    return { hasUnsavedChanges, markSaved, visitOptions, aceptado: readonly(aceptado) }
}

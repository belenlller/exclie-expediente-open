// resources/js/composables/useConsultationSaveErrors.js
//
// Motivos de un guardado de consulta rechazado (D-12, auditoría 2026-11-28): los errores de validación, uno por
// campo, y los rechazos que no son respuesta de Inertia (419 sesión vencida, 403, 404, 500, sin conexión), que
// Inertia pintaría como una ventana con el HTML del error. Lo capturado sigue en el formulario; no se guarda
// nada en el navegador.
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { tr } from '../i18n/interfaz/index.js'

const STATUS_MESSAGES = {
    403: 'No tienes permiso para guardar esta consulta.',
    404: 'No se encontró la consulta o el paciente; puede que ya no tengas acceso.',
    413: 'Lo enviado es demasiado grande (por ejemplo, fotos muy pesadas). Quita archivos y vuelve a pulsar Guardar.',
    419: 'La sesión venció y no se guardó. No cierres ni recargues esta pestaña: lo que capturaste sigue aquí. Inicia sesión en otra pestaña y vuelve a pulsar Guardar.',
    429: 'Demasiados intentos seguidos. Espera un momento y vuelve a pulsar Guardar.',
}

function statusMessage(status) {
    if (STATUS_MESSAGES[status]) return tr(STATUS_MESSAGES[status])
    if (status >= 500) {
        return tr`El servidor no pudo guardar la consulta (error ${status}). Lo capturado sigue en pantalla: vuelve a intentarlo y, si se repite, avisa a soporte.`
    }
    return tr`El servidor rechazó el guardado (error ${status ?? tr('sin código')}). Lo capturado sigue en pantalla.`
}

export function useConsultationSaveErrors() {
    const messages = ref([])

    function clear() {
        messages.value = []
    }

    function fromValidation(errors) {
        messages.value = Object.values(errors || {}).flat().filter(Boolean).map(String)
    }

    /**
     * Opciones para form.post / form.put: agrega onStart, onError y onFinish sin quitar los que pase la pantalla.
     * Mientras dura el guardado, un rechazo que no es de Inertia se explica aquí en vez de abrir la ventana de error.
     */
    function visitOptions(extra = {}) {
        let offInvalid = null
        let offException = null
        const release = () => {
            offInvalid?.()
            offException?.()
            offInvalid = null
            offException = null
        }

        return {
            ...extra,
            onStart: (visit) => {
                clear()
                release()
                offInvalid = router.on('invalid', (event) => {
                    event.preventDefault()
                    messages.value = [statusMessage(event.detail?.response?.status)]
                })
                offException = router.on('exception', (event) => {
                    const error = event.detail?.exception
                    if (error?.isAxiosError && !error.response) {
                        event.preventDefault()
                        messages.value = [tr('No hubo conexión con el servidor y no se guardó. Lo capturado sigue en pantalla: revisa la red y vuelve a pulsar Guardar.')]
                        return
                    }
                    // Falla al procesar la respuesta: el guardado pudo haber pasado. Que se revise antes de repetirlo.
                    messages.value = [tr('No se pudo confirmar si la consulta se guardó. Revisa la lista de consultas del paciente antes de volver a guardar.')]
                })

                return extra.onStart?.(visit)
            },
            onError: (errors) => {
                fromValidation(errors)

                return extra.onError?.(errors)
            },
            onFinish: (visit) => {
                release()

                return extra.onFinish?.(visit)
            },
        }
    }

    return { messages, clear, fromValidation, visitOptions }
}

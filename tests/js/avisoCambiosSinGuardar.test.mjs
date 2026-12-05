// Aviso al salir con cambios sin guardar (resources/js/composables/useUnsavedChangesGuard.js), revisión B-4 / T12H del
// 28-nov-2026: con un despliegue de frontend a mitad de la captura, el guardado responde 409 con X-Inertia-Location
// hacia la consulta ya creada e Inertia recarga la página. Si en ese momento el navegador pregunta «¿Salir del sitio?»
// y el médico se queda, ve el formulario lleno y al guardar otra vez quedan dos consultas.
// Correr con: node --test tests/js/avisoCambiosSinGuardar.test.mjs. Datos ficticios.
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import axios from 'axios'
import { createRenderer, defineComponent, h, nextTick, reactive } from 'vue'

// Navegador mínimo: window y document como EventTarget, con la URL de la captura.
globalThis.window = Object.assign(new EventTarget(), { location: { href: 'http://127.0.0.1/v2/consultations/create' } })
globalThis.document = new EventTarget()

const { useUnsavedChangesGuard, esConsultaGuardada } = await import('../../resources/js/composables/useUnsavedChangesGuard.js')

const nodo = (tag) => ({ tag, hijos: [], padre: null })
const { createApp } = createRenderer({
    createElement: nodo,
    createText: () => nodo('#texto'),
    createComment: () => nodo('#comentario'),
    setText: () => {},
    setElementText: () => {},
    insert: (hijo, padre) => { padre.hijos.push(hijo); hijo.padre = padre },
    remove: (hijo) => { if (hijo.padre) hijo.padre.hijos.splice(hijo.padre.hijos.indexOf(hijo), 1) },
    parentNode: (n) => n.padre,
    nextSibling: () => null,
    patchProp: () => {},
})

/** Monta una pantalla con la guardia sobre un formulario parecido al de Inertia (data() y processing). */
async function montar() {
    const form = reactive({ processing: false, reason: '', data() { return { reason: this.reason } } })
    let guardia
    const app = createApp(defineComponent({ setup() { guardia = useUnsavedChangesGuard(form); return () => h('div') } }))
    app.mount(nodo('raiz'))
    await nextTick()
    document.dispatchEvent(new Event('keydown')) // primera interacción: foto de referencia
    form.reason = 'Dolor de cabeza (dato ficticio)'
    return { form, guardia, desmontar: () => app.unmount() }
}

/** ¿Pide confirmación el navegador al salir? */
function preguntaAlSalir() {
    const e = new Event('beforeunload', { cancelable: true })
    window.dispatchEvent(e)
    return e.defaultPrevented
}

/** Respuesta del servidor a la visita que sigue al guardado, sin red (adaptador propio de axios). */
const responder = (status, location) => axios({
    url: 'http://127.0.0.1/v2/consultations',
    method: 'post',
    adapter: async (config) => ({ data: '', status, statusText: String(status), headers: location ? { 'x-inertia-location': location } : {}, config, request: {} }),
}).catch(() => null)

test('con cambios sin guardar y sin envío, el navegador pregunta al salir', async () => {
    const { desmontar } = await montar()
    assert.equal(preguntaAlSalir(), true)
    desmontar()
})

test('mientras el formulario se envía (form.processing) no se pregunta', async () => {
    const { form, desmontar } = await montar()
    form.processing = true
    assert.equal(preguntaAlSalir(), false)
    desmontar()
})

test('después de un guardado aceptado (éxito) no se pregunta y no se puede enviar otra vez', async () => {
    const { guardia, desmontar } = await montar()
    const opciones = guardia.visitOptions({})
    opciones.onStart({ url: new URL('http://127.0.0.1/v2/consultations'), method: 'post' })
    assert.equal(preguntaAlSalir(), false, 'durante el envío')
    opciones.onSuccess({ url: '/v2/consultations/55' })
    opciones.onFinish({})
    assert.equal(preguntaAlSalir(), false, 'ya aceptado')
    assert.equal(guardia.aceptado.value, true)
    desmontar()
})

test('409 con X-Inertia-Location hacia la consulta guardada (despliegue de por medio): no se pregunta (T12H)', async () => {
    const { guardia, desmontar } = await montar()
    const opciones = guardia.visitOptions({})
    opciones.onStart({ url: new URL('http://127.0.0.1/v2/consultations'), method: 'post' })
    await responder(409, 'http://127.0.0.1/v2/consultations/55')
    opciones.onFinish({}) // Inertia termina la visita (processing vuelve a false) y recarga hacia la consulta
    assert.equal(guardia.aceptado.value, true)
    assert.equal(preguntaAlSalir(), false)
    desmontar()
})

test('409 de regreso al formulario (guardado rechazado) sigue preguntando: lo escrito no se guardó', async () => {
    const { guardia, desmontar } = await montar()
    const opciones = guardia.visitOptions({})
    opciones.onStart({ url: new URL('http://127.0.0.1/v2/consultations/55'), method: 'put' })
    await responder(409, 'http://127.0.0.1/v2/consultations/55/edit')
    opciones.onFinish({})
    assert.equal(guardia.aceptado.value, false)
    assert.equal(preguntaAlSalir(), true)
    desmontar()
})

test('un error de validación deja el aviso como estaba', async () => {
    const { guardia, desmontar } = await montar()
    const opciones = guardia.visitOptions({ onError: () => {} })
    opciones.onStart({ url: new URL('http://127.0.0.1/v2/consultations'), method: 'post' })
    opciones.onError({ reason: 'El motivo es obligatorio.' })
    opciones.onFinish({})
    assert.equal(guardia.aceptado.value, false)
    assert.equal(preguntaAlSalir(), true)
    desmontar()
})

test('las opciones de la pantalla se conservan (onStart, onSuccess, onError y onFinish siguen corriendo)', async () => {
    const { guardia, desmontar } = await montar()
    const llamadas = []
    const opciones = guardia.visitOptions({
        preserveScroll: true,
        onStart: () => llamadas.push('start'), onSuccess: () => llamadas.push('success'),
        onError: () => llamadas.push('error'), onFinish: () => llamadas.push('finish'),
    })
    assert.equal(opciones.preserveScroll, true)
    opciones.onStart({ url: new URL('http://127.0.0.1/v2/consultations'), method: 'post' })
    opciones.onError({})
    opciones.onSuccess({})
    opciones.onFinish({})
    assert.deepEqual(llamadas, ['start', 'error', 'success', 'finish'])
    desmontar()
})

test('la consulta de hoy y la edición envían con la guardia y no vuelven a enviar algo ya aceptado', () => {
    const leer = (ruta) => readFileSync(new URL(`../../${ruta}`, import.meta.url), 'utf8')
    const crear = leer('resources/js/Pages/V2/Consultations/Create.vue')
    assert.match(crear, /form\.post\(route\('v2\.consultations\.store'\), guardOptions\(saveVisitOptions\(/)
    assert.match(crear, /function doSubmit\(\) \{\s*if \(guardadoAceptado\.value \|\| form\.processing\) return;/)
    assert.match(crear, /:disabled="guardadoAceptado" @click="submit">Guardar Consulta/)

    const editar = leer('resources/js/Pages/V2/Consultations/Edit.vue')
    assert.match(editar, /form\.put\(route\('v2\.consultations\.update', props\.consultation\.id\), unsaved\.visitOptions\(saveVisitOptions\(/)
    assert.match(editar, /function submit\(\) \{\s*if \(guardadoAceptado\.value \|\| form\.processing\) return;/)
    assert.match(editar, /:disabled="guardadoAceptado" @click="requestSave">Guardar Cambios/)
    assert.match(editar, /trim\(\)\.length < 5 \|\| guardadoAceptado"/)
})

test('solo cuenta como consulta guardada /v2/consultations/{id}', () => {
    assert.equal(esConsultaGuardada('http://127.0.0.1/v2/consultations/55'), true)
    assert.equal(esConsultaGuardada('/v2/consultations/55?tab=receta'), true)
    assert.equal(esConsultaGuardada('/v2/consultations/55/edit'), false)
    assert.equal(esConsultaGuardada('/v2/consultations/create'), false)
    assert.equal(esConsultaGuardada('/login'), false)
    assert.equal(esConsultaGuardada(undefined), false)
})

// La puerta nueva (consulta en modo documento, Pages/V2/Consultations/CreateDocumento.vue) no reabre el doble guardado
// de B-4/T12H: con un despliegue de frontend a mitad de la captura el guardado responde 409 con X-Inertia-Location hacia
// la consulta ya creada e Inertia recarga. La pantalla no debe preguntar «¿Salir del sitio?» mientras guarda ni tras un
// guardado aceptado, ni volver a enviar (botón y Ctrl/Cmd+S) mientras procesa o ya aceptado.
// Las funciones puras (consultaDeUrl, esEnvioDeConsulta) se prueban con los valores que llegan del navegador; las
// condiciones viven en la pantalla y se fijan contra su código. Correr con: node --test tests/js/consultaDocumentoGuardado.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { consultaDeUrl, esEnvioDeConsulta, esAtajoGuardar } from '../../resources/js/Components/V2/ConsultaDocumento/consultaDocumento.js'

const leer = (ruta) => readFileSync(new URL(`../../${ruta}`, import.meta.url), 'utf8')
const pantalla = leer('resources/js/Pages/V2/Consultations/CreateDocumento.vue')
const barra = leer('resources/js/Components/V2/ConsultaDocumento/BarraIdentidad.vue')

/** Cuerpo de una función de la pantalla (desde su firma hasta la siguiente función de primer nivel). */
function cuerpo(firma) {
    const i = pantalla.indexOf(firma)
    assert.ok(i >= 0, `falta ${firma}`)
    const resto = pantalla.slice(i + firma.length)
    const fin = resto.search(/\n(?:async )?function |\nconst |\nlet |\nonMounted|\n<\/script>/)
    return resto.slice(0, fin)
}

test('al salir: no pregunta mientras guarda, mientras verifica la sesión ni ya aceptada', () => {
    const alSalir = cuerpo('function alCerrarPestana(e) {')
    const guarda = alSalir.match(/if \(([^)]*)\) return;/)
    assert.ok(guarda, 'alCerrarPestana empieza con una salida temprana')
    for (const condicion of ['!sucio.value', 'permitirSalida', 'guardando', 'verificando.value', 'aceptada.value']) {
        assert.ok(guarda[1].includes(condicion), `la salida temprana incluye ${condicion}`)
    }
    assert.match(alSalir, /e\.preventDefault\(\);/)
    // «guardando» se enciende antes de enviar y se apaga solo al terminar la visita.
    const guardar = cuerpo('async function guardar() {')
    assert.ok(guardar.indexOf('guardando = true;') < guardar.indexOf("form.post(route('v2.consultations.store')"))
    assert.match(guardar, /onFinish: \(\) => \{\s*guardando = false;/)
})

test('un 409 hacia la consulta la marca aceptada antes de que Inertia recargue, y aceptada deja salir', () => {
    const guardar = cuerpo('async function guardar() {')
    assert.match(guardar, /res\?\.status === 409\) \{\s*const id = consultaDeUrl\(res\.headers\?\.\['x-inertia-location'\]\);\s*if \(id\) marcarAceptada\(id\);/)
    assert.match(guardar, /esEnvioDeConsulta\(error\?\.config, urlGuardado\)/)
    assert.match(guardar, /onSuccess: \(\) => \{ exito = true; permitirSalida = true; \}/)
    assert.match(cuerpo('function marcarAceptada(id, extra = {}) {'), /permitirSalida = true;/)

    // Lo que llega del navegador: Location absoluta hacia la consulta; el regreso a la captura no cuenta.
    assert.equal(consultaDeUrl('http://127.0.0.1:8121/v2/consultations/90'), 90)
    assert.equal(consultaDeUrl('http://127.0.0.1:8121/v2/consultations/create-documento?patient_id=31'), null)
    assert.equal(consultaDeUrl('http://127.0.0.1:8121/login'), null)
    // La configuración de axios del envío: POST a la ruta de guardar, con URL absoluta.
    const urlGuardado = 'http://127.0.0.1:8121/v2/consultations'
    assert.equal(esEnvioDeConsulta({ method: 'post', url: 'http://127.0.0.1:8121/v2/consultations' }, urlGuardado), true)
    assert.equal(esEnvioDeConsulta({ method: 'get', url: 'http://127.0.0.1:8121/v2/consultations/90' }, urlGuardado), false)
})

test('no se vuelve a enviar mientras procesa, verifica o ya aceptada: botón y atajo pasan por la misma compuerta', () => {
    assert.match(pantalla, /const puedeGuardar = computed\(\(\) => !!form\.patient_id && !form\.processing && !verificando\.value && !aceptada\.value\);/)
    assert.match(cuerpo('async function guardar() {'), /^\s*if \(!puedeGuardar\.value\) return;/)
    // El atajo (Ctrl/Cmd+S) llama a guardar(), que revisa la compuerta.
    assert.match(cuerpo('function teclas(e) {'), /guardar\(\);/)
    assert.equal(esAtajoGuardar({ ctrlKey: true, key: 's' }), true)
    // El botón de la barra recibe la compuerta y se deshabilita con ella.
    assert.match(pantalla, /:puede-guardar="puedeGuardar"/)
    assert.match(barra, /:disabled="!puedeGuardar"/)
    // Reintentar tampoco envía si ya quedó aceptada.
    assert.match(cuerpo('async function reintentar() {'), /if \(reintentando\.value \|\| aceptada\.value\) return;/)
})

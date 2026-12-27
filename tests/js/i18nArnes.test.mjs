// El arnés de las pruebas del idioma (tools/i18n/arnes.mjs): ramas de las expresiones, v-html y constantes del <script>.
// Correr con: node --test tests/js/i18nArnes.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import path from 'node:path'
import { compilar, conRamas, constantesDe, pintar, RAIZ } from '../../tools/i18n/arnes.mjs'
import { __exT, __reiniciar, agregarDiccionario, fijarIdioma, tr } from '../../resources/js/i18n/interfaz/index.js'
import { leerDiccionarios, llavesPorArea, crearLlavesDe } from '../../resources/js/i18n/interfaz/compilar/diccionarios.js'
import { areaDe, archivoDeArea } from '../../resources/js/i18n/interfaz/compilar/reglas.js'

test('conRamas: cada condición pasa por __rama() y la expresión sigue siendo válida', () => {
    assert.equal(conRamas("a ? 'X' : 'Y'"), "__rama() ? 'X' : 'Y'")
    assert.equal(conRamas("a || 'Y'"), "(__rama() ? (a) : null) || 'Y'")
    assert.equal(conRamas("(a) ?? 'Y'"), "((__rama() ? (a) : null)) ?? 'Y'")
    assert.equal(conRamas("(a ? b : c) ? 'd' : 'e'"), "(__rama()) ? 'd' : 'e'", 'la condición entera se sustituye')
    assert.equal(conRamas("x.map(i => i.ok ? 'Sí' : 'No')"), "x.map(i => __rama() ? 'Sí' : 'No')")
    assert.equal(conRamas("a && 'b'"), "a && 'b'", '&& ya pinta su lado derecho con un comodín verdadero')
    assert.equal(conRamas('n + 1'), 'n + 1')
    assert.equal(conRamas("a ?? b || 'c'"), "a ?? b || 'c'", 'una expresión que no se puede leer se deja igual')
})

test('el arnés pinta las dos ramas de una condición', async () => {
    const fuente = `<template><p>{{ activo ? 'Encendido' : 'Apagado' }}</p><p>{{ nombre || 'Sin nombre' }}</p></template>`
    const codigo = compilar(path.join(RAIZ, 'resources/js/Pages/V2/Prueba.vue'), { fuente })
    const html = await pintar(codigo, { exT: __exT })
    for (const t of ['Encendido', 'Apagado', 'Sin nombre', '‹ctx.nombre›']) assert.ok(html.includes(t), `falta «${t}»:\n${html}`)
    const sinRamas = await pintar(compilar(path.join(RAIZ, 'resources/js/Pages/V2/Prueba.vue'), { fuente, ramas: false }), { exT: __exT })
    assert.ok(!sinRamas.includes('Apagado') && !sinRamas.includes('Sin nombre'), 'sin ramas, como antes: solo la verdadera')
})

test('v-html con un comodín ya no desborda la pila', async () => {
    const fuente = `<template><div v-html="contenido"></div><span>Hola</span></template>`
    const html = await pintar(compilar(path.join(RAIZ, 'resources/js/Pages/V2/Prueba.vue'), { fuente }), { exT: __exT })
    assert.doesNotMatch(html, /^ERROR/)
    assert.ok(html.includes('<div>‹ctx.contenido›</div><span>Hola</span>'), html)
})

test('constantesDe lee las constantes literales del <script setup>', () => {
    const fuente = `<script setup>
const etiqueta = 'Regi\\u00f3n';
const n = 3, activo = true;
const plantilla = \`Sin huecos\`;
const conHueco = \`Hola \${n}\`;
let variable = 'no';
function f() { const adentro = 'no'; }
</script>
<template><span>{{ etiqueta }}</span></template>`
    assert.deepEqual(constantesDe('x.vue', { fuente }), { etiqueta: 'Región', n: 3, activo: true, plantilla: 'Sin huecos' })
})

// Estas plantillas usan v-html: salen completas en los dos idiomas.
const GRANDES = [
    'resources/js/Pages/V2/Consultations/Show.vue',
    'resources/js/Pages/V2/Patients/Show.vue',
    'resources/js/Pages/V2/Patients/Partials/HistorialTab.vue',
    'resources/js/Components/V2/ConsultationFormV2.vue',
    'resources/js/Components/V2/Expediente/LecturaEvento.vue',
    'resources/js/Components/V2/ResidenteDrawer.vue',
    'resources/js/Components/V2/AcompananteDrawer.vue',
    'resources/js/Components/V2/ConsultaDocumento/ApartadoAsistente.vue',
    'resources/js/Components/V2/Dermatomes/DermatomesTab.vue',
]

const { porIdioma } = await leerDiccionarios()
const llavesDe = crearLlavesDe(llavesPorArea(porIdioma), { areaDeArchivo: (rel) => archivoDeArea(areaDe(rel)) })
const JAPONES = /[぀-ヿ一-鿿]/

for (const archivo of GRANDES) {
    test(`el arnés pinta ${archivo.replace(/^resources\/js\//, '')} completo, en español y en japonés`, async () => {
        const abs = path.join(RAIZ, archivo)
        __reiniciar()
        const es = await pintar(compilar(abs, { llavesDe }), { exT: __exT, extra: { tr } })
        assert.doesNotMatch(es, /^ERROR/, es.slice(0, 200))
        assert.doesNotMatch(es, JAPONES, 'japonés en español')
        assert.equal(es, await pintar(compilar(abs), { exT: __exT, extra: { tr } }), 'en español, igual que sin la transformación')
        fijarIdioma('ja')
        for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
        const ja = await pintar(compilar(abs, { llavesDe }), { exT: __exT, extra: { tr } })
        assert.doesNotMatch(ja, /^ERROR/)
        assert.match(ja, JAPONES)
        assert.doesNotMatch(ja, /__exT|_ctx\./)
        __reiniciar()
    })
}

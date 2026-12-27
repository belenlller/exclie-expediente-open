// Herramientas del idioma de la interfaz (tools/i18n): catálogo, estado por aparición, pendientes, revisión de
// contextos y verificación de envolturas.
// Correr con: node --test tests/js/i18nHerramientas.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { textosDeFuente } from '../../tools/i18n/extraer.mjs'
import { calcularEstado, aparicion } from '../../tools/i18n/estado.mjs'
import { opciones } from '../../tools/i18n/pendientes.mjs'
import { revisar, AVISO_JA } from '../../tools/i18n/revisar.mjs'
import { desenvolver, normalizar, erroresDeSintaxis } from '../../tools/i18n/verificar-envolturas.mjs'

const de = (entradas, texto) => entradas.filter((e) => e.texto === texto)

test('extraer: lo de adentro de ${} en tr`…` no cuenta como envuelto', () => {
    const e = textosDeFuente('resources/js/Pages/V2/X/A.js', "import { tr } from '@/i18n/interfaz/index.js'\nexport const f = (x) => tr`Hola ${x ? 'Señor de prueba' : 'Señora de prueba'}, bienvenido`")
    assert.deepEqual(de(e, 'Hola {0}, bienvenido')[0].marcas, ['envuelto_tr', 'interpolado'])
    for (const t of ['Señor de prueba', 'Señora de prueba']) {
        const x = de(e, t)
        assert.equal(x.length, 1, t)
        assert.ok(!(x[0].marcas ?? []).includes('envuelto_tr'), `${t} no pasa por tr`)
    }
})

test('extraer: trEn, trPlural y v-contexto dejan la frase envuelta y con su contexto', () => {
    const fuente = `<template>
  <div v-contexto:dietas>
    <h1>Recetas</h1>
    <v-text-field label="Familia" />
    <span>{{ activo ? 'Instrucciones' : tr('Recetas') }}</span>
  </div>
  <p>Recetas</p>
  <p>{{ trEn('cocina')('Recetas') }}</p>
</template>
<script setup>
const { tr, trEn, trPlural } = useLocale()
const a = trEn('duracion')\`\${n} años\`
const b = trPlural(n, '{0} archivo', '{0} archivos', { contexto: 'medios', valores: ['Texto de valor'] })
const c = trEn('cocina')
</script>`
    const e = textosDeFuente('resources/js/Pages/V2/Settings/Prueba.vue', fuente)
    const vista = (t) => de(e, t).map((x) => `${x.tipo}:${x.linea}:${x.ctx ?? '-'}:${(x.marcas ?? []).includes('envuelto_tr') ? 'tr' : '-'}`)
    assert.deepEqual(vista('Recetas'), ['a:3:dietas:-', 'c:5:-:tr', 'a:7:-:-', 'c:8:cocina:tr'],
        'en la plantilla el contexto llega a lo que se envuelve solo; tr() no lo recibe')
    assert.deepEqual(vista('Familia'), ['b:4:dietas:-'])
    assert.deepEqual(vista('Instrucciones'), ['c:5:dietas:-'])
    assert.deepEqual(vista('{0} años'), ['d:12:duracion:tr'])
    assert.deepEqual(vista('{0} archivo'), ['d:13:medios:tr'])
    assert.deepEqual(vista('{0} archivos'), ['d:13:medios:tr'])
    assert.ok(de(e, '{0} archivo')[0].marcas.includes('plural'))
    assert.deepEqual(de(e, 'cocina'), [], 'el nombre del contexto no es texto')
    assert.deepEqual(de(e, 'dietas'), [])
    assert.equal(de(e, 'Texto de valor').length, 1, 'los valores de trPlural se miden como cualquier valor')
})

test('extraer: frases que antes se perdían (cantidad y palabras, barra, mayúsculas, valores por omisión)', () => {
    const fuente = `
export const periodos = [{ id: '3m', texto: '3 meses' }, { id: 'x', texto: '0 auto' }]
export const ITEMS = [{ key: 'disglucemia_ir', label: 'Disglucemia/IR', mime: 'image/png' }]
export function avisar(mensaje = 'Listo para guardar', copiado = 'Copiado') { return mensaje + copiado }
export const zona = { default: 'America/Chihuahua' }
export const juego = { titulo: 'FIN DEL JUEGO', label: 'CURP' }
export const unidad = { unit: 'mg/dL', etiqueta: 'Peso/Edad' }
`
    const e = textosDeFuente('resources/js/Components/V2/X/datos.js', fuente)
    assert.equal(de(e, '3 meses').length, 1)
    const g = textosDeFuente('resources/js/Components/V2/X/b.js', "export function f(n, partes) { partes.push(n === 1 ? '1 consulta atendida hoy' : 'otra') }")
    assert.equal(de(g, '1 consulta atendida hoy').length, 1, 'antes de envolverla con tr()')
    assert.equal(de(e, '0 auto').length, 0, 'una cifra con un valor de CSS no es texto')
    assert.equal(de(e, 'Disglucemia/IR').length, 1)
    assert.equal(de(e, 'image/png').length, 0, 'un tipo MIME no es texto')
    assert.equal(de(e, 'Listo para guardar').length, 1, 'valor por omisión de un parámetro')
    assert.equal(de(e, 'Copiado').length, 1)
    assert.equal(de(e, 'America/Chihuahua').length, 0, 'una zona horaria no es texto')
    assert.equal(de(e, 'FIN DEL JUEGO')[0].idioma, 'es', 'en mayúsculas pero en español: no es sigla')
    assert.equal(de(e, 'CURP')[0].idioma, 'sigla')
    assert.equal(de(e, 'mg/dL')[0].idioma, 'sigla')
    assert.equal(de(e, 'Peso/Edad')[0].idioma, 'es')
})

const ESTADO = await calcularEstado()

test('estado: cada texto que la transformación envuelve tiene su entrada en el catálogo (mismo tipo, renglón y llave)', () => {
    const ids = new Map()
    for (const e of ESTADO.textos) {
        if (!ids.has(e.archivo)) ids.set(e.archivo, new Set())
        ids.get(e.archivo).add(aparicion(e.tipo, e.linea, e.texto))
    }
    let total = 0
    const sinPareja = []
    for (const [archivo, set] of ESTADO.compiladas) {
        for (const id of set) {
            total++
            if (!ids.get(archivo)?.has(id)) sinPareja.push(`${archivo}: ${id}`)
        }
    }
    assert.ok(total > 3000, `envueltos: ${total}`)
    assert.deepEqual(sinPareja, [])
})

test('estado: un texto del <script> solo cuenta como envuelto si pasa por tr(), trEn() o trPlural()', () => {
    // Antes se decidía por archivo: si la plantilla envolvía «Nuevo», el «Nuevo» del script del mismo
    // archivo contaba como envuelto aunque no lo estuviera.
    const malos = ESTADO.textos.filter((e) => e.tipo === 'd' && e.envuelto && !(e.marcas ?? []).includes('envuelto_tr'))
    assert.deepEqual(malos.map((e) => `${e.archivo}:${e.linea} ${e.texto}`), [])
    const autoEnScript = ESTADO.textos.filter((e) => e.tipo === 'd' && e.automatico && !(e.marcas ?? []).includes('envuelto_tr'))
    assert.deepEqual(autoEnScript.map((e) => `${e.archivo}:${e.linea} ${e.texto}`), [], 'en el script siempre falta tr()')
})

test('pendientes: --help no truena y una opción sin valor o desconocida avisa', () => {
    assert.equal(opciones(['--help']).ayuda, true)
    assert.equal(opciones(['-h']).ayuda, true)
    assert.throws(() => opciones(['--area']), /le falta el valor/)
    assert.throws(() => opciones(['--area', '--plantilla']), /le falta el valor/)
    assert.throws(() => opciones(['--otra']), /opción desconocida: --otra/)
    assert.deepEqual(opciones(['--idioma', 'ja,en', '--area', 'Pages/Patients', '--plantilla']).idiomas, ['ja', 'en'])
})

test('revisar: bloques de contexto (nombre, uso, huecos, conflictos y área)', async () => {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'exclie-ctx-'))
    try {
        fs.mkdirSync(path.join(dir, 'ja'))
        fs.writeFileSync(path.join(dir, 'ja', 'comun.js'), `${AVISO_JA}\nexport default {
    'Nuevo paciente': '新規患者',
    '@Mal Nombre': { 'Nuevo paciente': 'x' },
    '@nunca-se-pide': { 'Nuevo paciente': '新しい患者' },
    '@vacio': { 'Nuevo paciente': '' },
    '@huecos': { '{0} años': '{0}{1}' },
};\n`)
        fs.writeFileSync(path.join(dir, 'ja', 'pages-settings.js'), `${AVISO_JA}\nexport default {
    '@nunca-se-pide': { 'Nuevo paciente': '別の訳' },
};\n`)
        const { errores } = await revisar({ dir })
        const hay = (re) => assert.ok(errores.some((e) => re.test(e)), `falta un error que diga ${re}:\n${errores.join('\n')}`)
        hay(/«@Mal Nombre» no es un bloque de contexto válido/)
        hay(/«Nuevo paciente» del contexto «nunca-se-pide»: la frase existe, pero nunca se pide con v-contexto:nunca-se-pide/)
        hay(/«Nuevo paciente» del contexto «vacio» tiene la traducción vacía/)
        hay(/«\{0\} años» del contexto «huecos» lleva los huecos \[\{0\}\] y su traducción \[\{0\},\{1\}\]/)
        hay(/«Nuevo paciente» del contexto «nunca-se-pide» tiene dos traducciones en «ja»/)
        // Los contextos que pide el código de verdad no están en estos diccionarios de prueba.
        if (ESTADO.textos.some((e) => e.ctx)) hay(/el contexto «[a-z-]+» se pide en .* pero ningún diccionario tiene el bloque/)
    } finally {
        fs.rmSync(dir, { recursive: true, force: true })
    }
})

test('verificar-envolturas: quita tr, trEn y v-contexto, y acepta imports y useLocale con o sin punto y coma', () => {
    assert.equal(desenvolver("a = trEn('x')('Recetas'); b = trEn('y')`${n} años`; c = tr('A')"), "a = 'Recetas'; b = `${n} años`; c = 'A'")
    assert.equal(desenvolver('const t = tr`Hola ${tr(nombre)}`'), 'const t = `Hola ${nombre}`')
    const antes = "import { useLocale } from '@/composables/useLocale';\nconst { t } = useLocale();\n<div class=\"x\">"
    const despues = "import { useLocale } from '../../composables/useLocale.js'\nimport { tr, trEn } from '../../i18n/interfaz/index.js'\nconst { t, tr, trPlural } = useLocale()\n<div v-contexto:dietas class=\"x\">"
    assert.equal(normalizar(despues), normalizar(antes))
    assert.equal(normalizar("import { tr, armar } from '@/i18n/interfaz/index.js';"), "import { armar } from '@/i18n/interfaz/index.js';")
    assert.equal(normalizar('const { tr } = useLocale()'), '')
})

test('verificar-envolturas: avisa de los errores de sintaxis del archivo nuevo', () => {
    assert.match(erroresDeSintaxis('x.js', "const a = tr('b';").join(), /^js: /)
    assert.match(erroresDeSintaxis('x.vue', '<template><b>{{ tr("a" }}</b></template>').join(), /template: /)
    assert.match(erroresDeSintaxis('x.vue', '<script setup>const a = tr("b";</script><template><b /></template>').join(), /script setup: /)
    assert.deepEqual(erroresDeSintaxis('x.vue', '<script setup lang="ts">const a: number = 1</script><template><b>{{ a }}</b></template>'), [])
})

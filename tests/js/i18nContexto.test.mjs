// Contexto de las palabras con dos sentidos (tools/i18n/MECANISMO.md, «Palabras con dos
// sentidos»): bloques '@contexto' del diccionario, v-contexto en la plantilla y trEn() en el script.
// Correr con: node --test tests/js/i18nContexto.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import path from 'node:path'
import { ref, toDisplayString } from 'vue'
import { compilar, pintar, RAIZ } from '../../tools/i18n/arnes.mjs'
import {
    __exT, __exTEn, __reiniciar, agregarDiccionario, fijarIdioma, tr, trEn, trIdiomaEn,
} from '../../resources/js/i18n/interfaz/index.js'
import { conjuntoDeLlaves, crearLlavesDe, llavesPorArea, unirLlaves } from '../../resources/js/i18n/interfaz/compilar/diccionarios.js'
import { areaDe, archivoDeArea } from '../../resources/js/i18n/interfaz/compilar/reglas.js'
import { textosInterfaz } from '../../resources/js/i18n/interfaz/compilar/vite.js'

const VALORES = [null, undefined, 0, -1.5, NaN, true, false, '', ' x ', 'Ana', [], [1, 'a'], {}, ref(3), new Date(0)]
const TEXTOS = ['Recetas', ' Recetas ', '  Nuevo   paciente  ', '{0} años', '', '   ', 'a\nb']
const DIC = {
    'Recetas': '処方箋',
    'Estado civil': '婚姻状況',
    '{0} años': '{0}歳',
    'Paciente {0} de {1}': '{1}人中{0}人目',
    '@dietas': { 'Recetas': 'レシピ', 'Familia': '食品群' },
    '@duracion': { '{0} años': '{0}年' },
    '@entidad': { 'Estado': '州' },
    '@estatus': { 'Estado': '状態' },
    '@Mal Nombre': { 'Recetas': 'x' },
}

test('en español trEn y __exTEn devuelven exactamente lo mismo que tr y __exT, con cualquier contexto', () => {
    __reiniciar()
    agregarDiccionario('ja', DIC)
    for (const ctx of ['dietas', 'duracion', 'no-existe', '', undefined, 'Mal Nombre']) {
        for (const t of TEXTOS) {
            assert.equal(trEn(ctx)(t), t)
            assert.equal(__exTEn(ctx)(t), t)
            assert.equal(trIdiomaEn(ctx, t, 'es'), t)
        }
        for (const v of [null, undefined, 3, ['a'], { a: 1 }]) assert.equal(trEn(ctx)(v), v)
        for (const a of VALORES) {
            assert.equal(trEn(ctx)`${a} años ${a}`, `${a} años ${a}`)
            assert.equal(__exTEn(ctx)`Hay ${a} recetas`, `Hay ${a} recetas`)
            assert.equal(__exTEn(ctx)(['Paciente ', ' de ', '.'], [a, a]), `Paciente ${toDisplayString(a)} de ${toDisplayString(a)}.`)
        }
        assert.equal(trEn(ctx)('Paciente {0} de {1}', [2, 9]), 'Paciente 2 de 9')
    }
})

test('la misma función por contexto en cada llamada (el código generado la pide en cada pintado)', () => {
    assert.equal(trEn('dietas'), trEn('dietas'))
    assert.equal(__exTEn('dietas'), __exTEn('dietas'))
    assert.notEqual(trEn('dietas'), trEn('duracion'))
})

test('en japonés el contexto gana, sin él se usa la general y sin general queda el español', () => {
    __reiniciar()
    fijarIdioma('ja')
    agregarDiccionario('ja', DIC)
    assert.equal(tr('Recetas'), '処方箋')
    assert.equal(trEn('dietas')('Recetas'), 'レシピ')
    assert.equal(trEn('dietas')(' Recetas '), ' レシピ ', 'la llave colapsa espacios igual que sin contexto')
    assert.equal(trEn('duracion')('Recetas'), '処方箋', 'sin traducción en el contexto, la general')
    assert.equal(trEn('dietas')('Familia'), '食品群')
    assert.equal(tr('Familia'), 'Familia', 'solo en el contexto: fuera de él queda en español')
    assert.equal(tr('Estado'), 'Estado', 'sin traducción general: en español')
    assert.equal(trEn('entidad')('Estado'), '州')
    assert.equal(trEn('estatus')('Estado'), '状態')
    assert.equal(tr`${35} años`, '35歳')
    assert.equal(trEn('duracion')`${2} años`, '2年')
    assert.equal(__exTEn('duracion')(['', ' años'], [2]), '2年')
    assert.equal(trEn('duracion')('{0} años', [2]), '2年')
    assert.equal(trEn('Mal Nombre')('Recetas'), '処方箋', 'un nombre no válido no es contexto')
    assert.equal(trIdiomaEn('dietas', 'Recetas', 'ja'), 'レシピ')
    assert.equal(trIdiomaEn('dietas', 'Recetas', 'es'), 'Recetas')
    __reiniciar()
})

// Compila una plantilla de prueba como si estuviera en `archivo`, con un diccionario a la medida.
function compilarCon(fuente, porArea, archivo = 'resources/js/Pages/V2/Settings/Prueba.vue') {
    const llavesDe = crearLlavesDe(llavesPorArea({ ja: porArea }), { areaDeArchivo: (rel) => archivoDeArea(areaDe(rel)) })
    const aplicados = []
    const codigo = compilar(path.join(RAIZ, archivo), {
        fuente, llavesDe, ramas: false, alAplicar: (llave, tipo, rel, extra) => aplicados.push({ llave, tipo, rel, ...extra }),
    })
    return { codigo, aplicados }
}

const PLANTILLA = `<template>
  <div v-contexto:dietas>
    <h1>Recetas</h1>
    <v-tab title="Familia">Guardar</v-tab>
    <span :title="activo ? 'Recetas' : 'Guardar'">{{ n }} años</span>
    <section v-contexto:duracion>
      <p>{{ n }} años</p>
      <p>Recetas</p>
    </section>
  </div>
  <p>Recetas</p>
  <p>{{ n }} años</p>
</template>`

test('compilador: v-contexto envuelve con __exTEn solo lo que tiene traducción en ese contexto, y se quita', () => {
    const { codigo, aplicados } = compilarCon(PLANTILLA, {
        comun: { 'Guardar': '保存', '{0} años': '{0}歳', '@duracion': { '{0} años': '{0}年' } },
        'pages-settings': { 'Recetas': '処方箋', '@dietas': { 'Recetas': 'レシピ', 'Familia': '食品群' } },
    })
    assert.doesNotMatch(codigo, /contexto/i, 'la directiva no llega al código')
    assert.match(codigo, /_ctx\.__exTEn\("dietas"\)\("Recetas"\)/, 'texto (a)')
    assert.match(codigo, /_ctx\.__exTEn\("dietas"\)\("Familia"\)/, 'atributo estático (b)')
    assert.match(codigo, /_ctx\.__exTEn\("dietas"\)\('Recetas'\)/, 'hoja de una expresión (c)')
    assert.match(codigo, /_ctx\.__exT\('Guardar'\)/, 'sin traducción en el contexto: __exT')
    assert.match(codigo, /_ctx\.__exTEn\("duracion"\)\(\[""," años"\]/, 'el contexto de adentro gana')
    // Fuera de los elementos con v-contexto: __exT.
    const resumen = aplicados.map((a) => `${a.tipo}:${a.linea}:${a.contexto ?? '-'}:${a.llave}`)
    assert.deepEqual(resumen, [
        'a:3:dietas:Recetas',
        'b:4:dietas:Familia',
        'a:4:-:Guardar',
        'c:5:dietas:Recetas',
        'c:5:-:Guardar',
        'a:5:-:{0} años',
        'a:7:duracion:{0} años',
        'a:8:-:Recetas',
        'a:11:-:Recetas',
        'a:12:-:{0} años',
    ])
})

test('compilador: en español la plantilla con contexto pinta lo mismo que sin la directiva', async () => {
    const dic = {
        comun: { 'Guardar': '保存', '{0} años': '{0}歳', '@duracion': { '{0} años': '{0}年' } },
        'pages-settings': { 'Recetas': '処方箋', '@dietas': { 'Recetas': 'レシピ', 'Familia': '食品群' } },
    }
    const sinDirectiva = PLANTILLA.replace(/ v-contexto:[a-z-]+/g, '')
    __reiniciar()
    const original = await pintar(compilar(path.join(RAIZ, 'resources/js/Pages/V2/Settings/Prueba.vue'), { fuente: sinDirectiva, ramas: false }), { exT: __exT })
    const { codigo } = compilarCon(PLANTILLA, dic)
    const conContexto = await pintar(codigo, { exT: __exT, extra: { __exTEn } })
    assert.equal(conContexto, original)
    fijarIdioma('ja')
    agregarDiccionario('ja', { ...dic.comun, ...dic['pages-settings'] })
    const ja = await pintar(codigo, { exT: __exT, extra: { __exTEn } })
    for (const t of ['<h1>レシピ</h1>', 'p-title="食品群"', '保存', '<p>‹ctx.n›年</p>', '<p>処方箋</p>', '‹ctx.n›歳']) {
        assert.ok(ja.includes(t), `falta «${t}» en\n${ja}`)
    }
    __reiniciar()
})

test('compilador: en un área sin diccionario la directiva se quita y no se envuelve nada', () => {
    const fuente = '<template><div v-contexto:dietas><h1>Recetas</h1></div></template>'
    const { codigo, aplicados } = compilarCon(fuente, { comun: { 'Recetas': '処方箋' } }, 'resources/js/Pages/V2/SinDiccionario/Prueba.vue')
    assert.deepEqual(aplicados, [])
    const esperado = compilar(path.join(RAIZ, 'resources/js/Pages/V2/SinDiccionario/Prueba.vue'), {
        fuente: fuente.replace(' v-contexto:dietas', ''), ramas: false,
    })
    assert.equal(codigo, esperado)
})

test('compilador: una directiva v-contexto mal escrita detiene la compilación', () => {
    for (const mala of ['v-contexto', 'v-contexto:[x]', 'v-contexto:Dietas', 'v-contexto:dietas="1"', 'v-contexto:dietas.algo']) {
        assert.throws(
            () => compilarCon(`<template><div ${mala}>Recetas</div></template>`, { comun: { Recetas: '処方箋' } }),
            /no es válido; se escribe v-contexto:<nombre>/,
            mala,
        )
    }
})

test('diccionarios: llavesPorArea separa las llaves generales de las de cada contexto y crearLlavesDe une con comun', () => {
    const porArea = llavesPorArea({
        ja: { comun: { A: 'a', '@x': { B: 'b' } }, 'pages-settings': { C: 'c', '@x': { D: 'd' }, '@y': { E: '' } } },
        en: { comun: { F: 'f' } },
    })
    assert.deepEqual([...porArea.get('comun')], ['A', 'F'])
    assert.deepEqual([...porArea.get('comun').contextos.get('x')], ['B'])
    const llaves = crearLlavesDe(porArea, { areaDeArchivo: (rel) => archivoDeArea(areaDe(rel)) })('resources/js/Pages/V2/Settings/X.vue')
    assert.deepEqual([...llaves].sort(), ['A', 'C', 'F'])
    assert.deepEqual([...llaves.contextos.get('x')].sort(), ['B', 'D'])
    assert.deepEqual([...llaves.contextos.get('y')], [], 'una traducción vacía no cuenta')
    assert.equal(unirLlaves(conjuntoDeLlaves(), null).size, 0)
})

test('complemento de Vite: importa __exTEn y detiene la compilación si queda una directiva v-contexto', async () => {
    const { plugin, cargar } = textosInterfaz({ raiz: RAIZ })
    plugin.configResolved({ root: RAIZ })
    await cargar()
    const id = path.join(RAIZ, 'resources/js/Pages/V2/Patients/Index.vue')
    const r = plugin.transform('const a = _ctx.__exTEn("dietas")("Recetas"); const b = _ctx.__exT("x");', id)
    assert.match(r.code, /^import \{ __exT, __exTEn, __exArea \} from "@\/i18n\/interfaz\/index\.js";__exArea\("pages-patients"\);/)
    assert.match(r.code, /const a = __exTEn\("dietas"\)\("Recetas"\); const b = __exT\("x"\);/)
    const solo = plugin.transform('_ctx.__exTEn("dietas")`${n} años`', `${id}?vue&type=script&setup=true&lang.ts`)
    assert.match(solo.code, /^import \{ __exTEn \} from/)
    assert.throws(() => plugin.transform('const d = _resolveDirective("contexto")', path.join(RAIZ, 'resources/js/Pages/V2/Settings/Index.vue')), /v-contexto/,
        'un archivo de EXCLUIDOS no se transforma, pero tampoco puede llevar la directiva')
    let error = null
    plugin.renderChunk.call({ error: (m) => { error = m } }, 'x(e.__exTEn("a")("b"))', { fileName: 'assets/x.js' })
    assert.match(String(error), /quedó un «\.__exTEn» sin reemplazar/)
    error = null
    plugin.renderChunk.call({ error: (m) => { error = m } }, 'resolveDirective("contexto")', { fileName: 'assets/x.js' })
    assert.match(String(error), /v-contexto sin quitar/)
})

// cambia (eso lo prueba i18nEquivalencia en todas las plantillas).
const { leerDiccionarios } = await import('../../resources/js/i18n/interfaz/compilar/diccionarios.js')
const { porIdioma } = await leerDiccionarios()
const llavesReales = crearLlavesDe(llavesPorArea(porIdioma), { areaDeArchivo: (rel) => archivoDeArea(areaDe(rel)) })
async function pintarJa(archivo) {
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    const html = await pintar(compilar(path.join(RAIZ, archivo), { llavesDe: llavesReales }), { exT: __exT, extra: { tr, trEn } })
    __reiniciar()
    return html
}
const PANTALLAS = [
    ['resources/js/Pages/V2/Admin/Clients/Show.vue', ['状態', '州', 'スタッフ', '操作ログ', '参照番号'], ['>Estado<', '>Personal<', '>Referencia<']],
    ['resources/js/Pages/V2/Settings/Diets/Recipes.vue', ['レシピ', '作り方', '計算式', '目標'], ['処方箋']],
    ['resources/js/Pages/V2/Settings/Diets/Ingredients.vue', ['食品群', '作り方'], ['>Familia<']],
    ['resources/js/Pages/V2/Clinical/Agenda/AppointmentDialog.vue', ['開始'], ['ホーム']],
    ['resources/js/Pages/V2/Consultations/Index.vue', ['ホーム'], ['開始']],
    ['resources/js/Pages/V2/Consultations/Edit.vue', ['理由', '独自'], ['主訴']],
    ['resources/js/Components/Clinical/VaccineManager.vue', ['接種回'], ['用量']],
    ['resources/js/Modules/Specialties/forms/GynForm.vue', ['月経周期'], ['調律']],
    ['resources/js/Components/V2/AntecedentsManager.vue', ['月経周期'], ['調律']],
    ['resources/js/Components/V2/MapaClinico/PanelDetalle.vue', ['処方箋'], ['レシピ']],
    ['resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/PlanNutricionalBlock.vue', ['活動レベル', '目標'], ['操作ログ', '客観的情報']],
    ['resources/js/Pages/V2/Patients/Create.vue', ['州'], ['状態']],
]
for (const [archivo, japones, fuera] of PANTALLAS) {
    test(`ja con contexto: ${archivo.replace(/^resources\/js\//, '')}`, async () => {
        const html = await pintarJa(archivo)
        assert.doesNotMatch(html, /^ERROR/)
        for (const t of japones) assert.ok(html.includes(t), `falta «${t}»`)
        for (const t of fuera) assert.ok(!html.includes(t), `no debe salir «${t}»`)
    })
}

const PANTALLAS_NUEVAS = [
    ['resources/js/Pages/V2/Portal/Shares/Index.vue', ['状態'], ['>Estado<']],
    ['resources/js/Pages/V2/Psychology/Show.vue', ['状態'], ['>Estado<']],
    ['resources/js/Pages/V2/VoiceDictation/Session.vue', ['主観的情報', '客観的情報'], ['>Objetivo<', '>Subjetivo<']],
    ['resources/js/Components/V2/Signing/NarrativeDocumentDialog.vue', ['>紹介<', '>逆紹介<'], ['参照番号']],
    ['resources/js/Pages/V2/Privacy/ArcoPanel.vue', ['回答'], ['返信']],
]
for (const [archivo, japones, fuera] of PANTALLAS_NUEVAS) {
    test(`ja con contexto (unión): ${archivo.replace(/^resources\/js\//, '')}`, async () => {
        const html = await pintarJa(archivo)
        assert.doesNotMatch(html, /^ERROR/)
        for (const t of japones) assert.ok(html.includes(t), `falta «${t}»`)
        for (const t of fuera) assert.ok(!html.includes(t), `no debe salir «${t}»`)
    })
}

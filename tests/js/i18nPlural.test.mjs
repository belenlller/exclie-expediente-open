// Plural por frase completa: trPlural (resources/js/i18n/interfaz/index.js; tools/i18n/MECANISMO.md, «Plurales»).
// En español tiene que dar exactamente lo que daba la forma armada con sufijo que reemplaza.
// Correr con: node --test tests/js/i18nPlural.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import path from 'node:path'
import { ref, toDisplayString } from 'vue'
import { compilar, pintar, RAIZ } from '../../tools/i18n/arnes.mjs'
import { __exT, __reiniciar, agregarDiccionario, fijarIdioma, tr, trPlural, trPluralIdioma } from '../../resources/js/i18n/interfaz/index.js'

const NUMEROS = [0, 1, 2, 3, 11, 21, -1, 1.5, 0.5, NaN, Infinity, 1e21]
const VALORES = [...NUMEROS, null, undefined, '', '1', ' 2 ', true, false, [], [1], {}, { a: 1 }, ref(1), new Date(0)]

test('en español, igual que `{{ n }} archivo{{ n !== 1 ? \'s\' : \'\' }}` para cualquier valor', () => {
    __reiniciar()
    for (const n of VALORES) {
        const original = `${toDisplayString(n)} archivo${n !== 1 ? 's' : ''}`
        assert.equal(trPlural(n, '{0} archivo', '{0} archivos'), original, String(n))
        assert.equal(trPlural(n, 'Total: {0} archivo multimedia', 'Total: {0} archivos multimedia'),
            `Total: ${toDisplayString(n)} archivo${n !== 1 ? 's' : ''} multimedia`)
        // El original pinta «contraindicaciónes» (con el acento de «contraindicación»): la forma plural lo conserva para
        // que el español no cambie.
        assert.equal(trPlural(n, '{0} contraindicación', '{0} contraindicaciónes'),
            `${toDisplayString(n)} contraindicación${n !== 1 ? 'es' : ''}`)
        assert.equal(trPlural(n, '{0} receta seleccionada', '{0} recetas seleccionadas'),
            `${toDisplayString(n)} receta${n !== 1 ? 's' : ''} seleccionada${n !== 1 ? 's' : ''}`)
    }
})

test('en español, con la condición del original cuando no es n === 1 (esUno)', () => {
    __reiniciar()
    for (const n of VALORES) {
        assert.equal(trPlural(n, '{0} seleccionado', '{0} seleccionados', { esUno: !(n > 1) }),
            `${toDisplayString(n)} seleccionado${n > 1 ? 's' : ''}`)
        assert.equal(trPlural(n, '{0} activa', '{0} activas', { esUno: n === 1 }), `${toDisplayString(n)} activa${n === 1 ? '' : 's'}`)
    }
})

test('en español, en el script (String) con números y con valores extra', () => {
    __reiniciar()
    for (const a of NUMEROS) {
        for (const m of [0, 1, 7, NaN]) {
            const original = m === 0 ? `${a} año${a !== 1 ? 's' : ''}` : `${a} año${a !== 1 ? 's' : ''} ${m} meses`
            const nuevo = m === 0 ? trPlural(a, '{0} año', '{0} años') : trPlural(a, '{0} año {1} meses', '{0} años {1} meses', { valores: [m] })
            assert.equal(nuevo, original)
        }
        assert.equal(trPlural(a, 'ingrediente.', 'ingredientes.'), `ingrediente${a !== 1 ? 's' : ''}.`, 'una forma sin {0}')
    }
    assert.equal(trPlural(2, 'uno', 'varios', { contexto: 'Mal Nombre' }), 'varios')
    assert.equal(trPlural(1, undefined, 'x'), undefined, 'una forma que no es texto se devuelve tal cual')
    assert.equal(trPluralIdioma('es', 3, '{0} foto', '{0} fotos'), '3 fotos')
})

test('en japonés cada forma es su llave, con contexto y con la regla de espacios', () => {
    __reiniciar()
    fijarIdioma('ja')
    agregarDiccionario('ja', {
        '{0} archivo': '{0}件のファイル',
        '{0} archivos': '{0}件のファイル',
        '{0} año {1} meses': '{0}年{1}か月',
        '{0} años {1} meses': '{0}年{1}か月',
        'ingredientes.': '件の食材を検出しました。',
        '@duracion': { '{0} años': '{0}年' },
        '{0} años': '{0}歳',
    })
    assert.equal(trPlural(1, '{0} archivo', '{0} archivos'), '1件のファイル')
    assert.equal(trPlural(3, '{0} archivo', '{0} archivos'), '3件のファイル', 'sin espacio entre el número y 件')
    assert.equal(trPlural(2, '{0} año {1} meses', '{0} años {1} meses', { valores: [4] }), '2年4か月')
    assert.equal(trPlural(2, '{0} año', '{0} años'), '2歳', 'sin contexto: la general')
    assert.equal(trPlural(2, '{0} año', '{0} años', { contexto: 'duracion' }), '2年')
    assert.equal(trPlural(5, 'ingrediente.', 'ingredientes.'), '件の食材を検出しました。')
    assert.equal(trPlural(2, '{0} foto', '{0} fotos'), '2 fotos', 'sin traducción, el español')
    assert.equal(trPluralIdioma('ja', 3, '{0} archivo', '{0} archivos'), '3件のファイル')
    __reiniciar()
})

// Sin ramas (__rama): la reescritura quita la condición, así que se compara con valores concretos.
test('en una plantilla, trPlural pinta en español lo mismo que el plural armado con sufijo', async () => {
    const abs = path.join(RAIZ, 'resources/js/Components/V2/Prueba.vue')
    const antes = `<template><span class="x">
        {{ items.length }} archivo{{ items.length !== 1 ? 's' : '' }}
    </span><v-chip>{{ ids.length }} receta{{ ids.length !== 1 ? 's' : '' }} seleccionada{{ ids.length !== 1 ? 's' : '' }}</v-chip>
    <span>{{ sel.length }} seleccionado{{ sel.length > 1 ? 's' : '' }}</span></template>`
    const despues = `<template><span class="x">
        {{ trPlural(items.length, '{0} archivo', '{0} archivos') }}
    </span><v-chip>{{ trPlural(ids.length, '{0} receta seleccionada', '{0} recetas seleccionadas') }}</v-chip>
    <span>{{ trPlural(sel.length, '{0} seleccionado', '{0} seleccionados', { esUno: !(sel.length > 1) }) }}</span></template>`
    __reiniciar()
    for (const extra of [{}, { items: [1], ids: [1, 2], sel: [1] }, { items: [], ids: [], sel: [1, 2, 3] }]) {
        const a = await pintar(compilar(abs, { fuente: antes, ramas: false }), { exT: __exT, extra })
        const b = await pintar(compilar(abs, { fuente: despues, ramas: false }), { exT: __exT, extra: { ...extra, trPlural } })
        assert.equal(b, a, JSON.stringify(extra))
    }
})

// función del componente): la expresión nueva contra la vieja, con los valores que pueden llegar.
test('en español, los plurales del script dan lo mismo que antes', () => {
    __reiniciar()
    const palabra = (c) => ((Number(c) || 0) === 1 ? 'consulta' : 'consultas')
    const nuevo = (c) => trPlural(c, '{0} consulta', '{0} consultas', { esUno: (Number(c) || 0) === 1 })
    // PacienteFila.vue, plantilla: {{ patient.consultations_count || 0 }} {{ consultas }}
    for (const c of [...VALORES, '1', '12', 0, 1, 3]) {
        assert.equal(nuevo(c || 0), `${toDisplayString(c || 0)} ${palabra(c)}`, `plantilla con ${String(c)}`)
    }
    // PacienteFila.vue, script: if (count) partes.push(`${count} ${consultas.value}`)
    for (const c of [1, 2, 15, '1', '7', 1.5]) assert.equal(nuevo(c), `${c} ${palabra(c)}`, `script con ${c}`)
    // consultaDocumento.js (n() da la longitud de una lista) y MapaClinico/datos.js (número de consultas)
    for (const n of [1, 2, 3, 10]) {
        assert.equal(trPlural(n, '{0} vacuna', '{0} vacunas'), `${n} ${n === 1 ? 'vacuna' : 'vacunas'}`)
        assert.equal(trPlural(n, '{0} consulta', '{0} consultas'), `${n} ${n === 1 ? 'consulta' : 'consultas'}`)
    }
    // Panel.vue: <strong>{{ n ?? 0 }}</strong> {{ n === 1 ? 'consulta' : 'consultas' }} → el espacio va dentro de la forma
    for (const n of [null, undefined, 0, 1, 2]) {
        assert.equal(trPlural(n, ' consulta', ' consultas'), ` ${n === 1 ? 'consulta' : 'consultas'}`)
    }
    // NotaEvolucionBlock.vue: tiempo posoperatorio (meses y años enteros)
    for (const meses of [12, 13, 24, 25, 37]) {
        const a = Math.floor(meses / 12)
        const m = meses % 12
        const antes = m === 0 ? `${a} año${a !== 1 ? 's' : ''}` : `${a} año${a !== 1 ? 's' : ''} ${m} meses`
        const ahora = m === 0
            ? trPlural(a, '{0} año', '{0} años', { contexto: 'duracion' })
            : trPlural(a, '{0} año {1} meses', '{0} años {1} meses', { valores: [m] })
        assert.equal(ahora, antes, `${meses} meses`)
    }
})

test('en español, el resumen de Studio y el aviso de enlace caducado dan lo mismo que antes', () => {
    __reiniciar()
    for (const [a, p, d] of [[0, 0, 0], [1, 2, 3], [2, 1, 0], [null, undefined, 4]]) {
        const antes = `${toDisplayString(a)} activa${a === 1 ? '' : 's'} · ${toDisplayString(p)} en revisión · ${toDisplayString(d)} en borrador `
        assert.equal(trPlural(a, '{0} activa · {1} en revisión · {2} en borrador ', '{0} activas · {1} en revisión · {2} en borrador ', { valores: [p, d] }), antes)
    }
    for (const motivo of ['Este enlace caducó.', 'Este enlace ya no está disponible.']) {
        assert.equal(tr`${motivo} Si necesitas continuar, solicita al profesional un enlace nuevo.`,
            motivo + ' Si necesitas continuar, solicita al profesional un enlace nuevo.')
    }
})

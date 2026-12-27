// Pantallas de «llenar bien» (public/demo-japon/llenar-bien/core.js, copiado de su pieza). Correr con: node --test tests/js/llenarBienDemo.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { Entry, ROLES } from '../../public/demo-japon/llenar-bien/core.js'

const json = (a) => JSON.parse(readFileSync(new URL(`../../resources/demo-japon/llenar-bien/${a}`, import.meta.url), 'utf8'))
const casos = json('cases.json')
const conocido = (rol) => Object.fromEntries(Object.entries(ROLES[rol].fields).filter(([, f]) => f.known).map(([id]) => [id, 'x']))

test('el avance no cuenta como listo lo que solo está puesto, ni lo que está en duda', () => {
    const e = new Entry('tech', 'new', conocido('tech'))
    assert.deepEqual(e.progress(), { total: 10, done: 0, known: 8, missing: 2 })
    e.set('contrast', '920')
    assert.equal(e.progress().done, 0)
    assert.deepEqual(new Entry('tech', 'new').progress(), { total: 10, done: 0, known: 0, missing: 10 })
})

test('no se cierra sin saber de quién es', () => {
    const { birth } = casos.tech[0].sheet
    const e = new Entry('tech', 'new', { ...conocido('tech'), birth })
    assert.ok(e.locked('contrast'))
    assert.equal(e.identify('1900-01-01'), false)
    assert.ok(e.missing().includes('birth'))
    assert.ok(e.identify(birth) && !e.locked('contrast'))
})

test('los casos traen todos los datos, un dato viejo cada uno, y la medición dice que no hubo personas', () => {
    for (const [rol, lista] of Object.entries(casos)) {
        for (const c of lista) {
            assert.deepEqual(Object.keys(c.sheet).sort(), Object.keys(ROLES[rol].fields).sort())
            assert.equal(Object.keys(c.record).length, 1)
        }
    }
    const m = json('measure.json')
    assert.equal(m.how, 'script, no people')
    assert.ok(m.totals.new > 0, 'la pantalla nueva también deja pasar errores')
})

// «Ir a fecha» de la agenda (resources/js/Pages/V2/Clinical/AgendaManager.vue) con el día local y no el de UTC.
// Correr con: node --test tests/js/fechaLocal.test.mjs
process.env.TZ = 'America/Chihuahua' // UTC-6 todo el año, como el consultorio de las capturas

import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { fechaLocalIso } from '../../resources/js/Utils/fechaLocal.js'

test('de noche en México sigue siendo hoy (UTC ya es mañana)', () => {
    const nocheDel28 = new Date('2026-11-29T03:30:00Z') // 21:30 del sábado 28 en Chihuahua
    assert.equal(fechaLocalIso(nocheDel28), '2026-11-28')
    assert.equal(nocheDel28.toISOString().slice(0, 10), '2026-11-29', 'lo que hacía la agenda: el día de UTC')
})

test('mes y día con dos cifras, y fin de año', () => {
    assert.equal(fechaLocalIso(new Date(2026, 0, 5, 9, 0)), '2026-01-05')
    assert.equal(fechaLocalIso(new Date('2027-01-01T05:59:00Z')), '2026-12-31')
})

test('la agenda arranca «Ir a fecha» con el día local', () => {
    const agenda = readFileSync(new URL('../../resources/js/Pages/V2/Clinical/AgendaManager.vue', import.meta.url), 'utf8')
    assert.match(agenda, /const selectedDate = ref\(fechaLocalIso\(\)\)/)
    assert.doesNotMatch(agenda, /selectedDate = ref\(new Date\(\)\.toISOString\(\)/)
})

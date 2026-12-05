// Fechas de la línea de tiempo del expediente. Correr con: TZ=America/Chihuahua node --test tests/js/expedienteFechas.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import { leerFecha, horaCorta, esSoloFecha, mesesEntre, haceCuanto, fechaLegible, claveEvento } from '../../resources/js/Components/V2/Expediente/fechas.js'

test('la hora de pared de una consulta se lee tal cual', () => {
    const d = leerFecha('2026-11-26T19:20:00')
    assert.equal(d.getDate(), 26)
    assert.equal(d.getHours(), 19)
    assert.equal(horaCorta('2026-11-26T19:20:00'), '19:20')
})

test('un resultado con solo fecha (medianoche UTC) no cae el día anterior', () => {
    for (const v of ['2026-11-18T00:00:00+00:00', '2026-11-18T00:00:00Z', '2026-11-18T00:00:00.000000Z', '2026-11-18']) {
        const d = leerFecha(v)
        assert.equal(d.getDate(), 18, v)
        assert.equal(d.getMonth(), 10, v)
        assert.ok(esSoloFecha(v), v)
        assert.equal(horaCorta(v), '', `${v}: sin hora`)
    }
})

test('un instante con zona se pasa a la hora local', () => {
    const d = leerFecha('2026-11-09T22:54:00+00:00')
    assert.equal(d.getTime(), Date.UTC(2026, 10, 9, 22, 54))
    assert.ok(!esSoloFecha('2026-11-09T22:54:00+00:00'))
})

test('valores vacíos o inválidos no truenan', () => {
    assert.equal(leerFecha(null), null)
    assert.equal(leerFecha(''), null)
    assert.equal(leerFecha('no es fecha'), null)
    assert.equal(fechaLegible(null), '')
    assert.equal(claveEvento(null), null)
})

test('periodos sin visitas y «hace cuánto»', () => {
    assert.equal(mesesEntre(leerFecha('2026-03-03T12:40:00'), leerFecha('2026-10-14T10:05:00')), 7)
    assert.equal(mesesEntre(leerFecha('2026-10-14T10:05:00'), leerFecha('2026-11-26T19:20:00')), 1)
    const hoy = new Date()
    assert.equal(haceCuanto(hoy), 'hoy')
    assert.equal(haceCuanto(new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate() - 1, 12)), 'ayer')
    assert.equal(haceCuanto(new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate() - 5, 12)), 'hace 5 días')
})

test('fecha legible en español', () => {
    assert.equal(fechaLegible('1984-03-12'), '12 mar 1984')
    assert.equal(claveEvento({ type: 'consultation', id: 7 }), 'consultation_7')
})

// Renglones de la línea de tiempo del expediente. Correr con: TZ=America/Chihuahua node --test tests/js/expedienteLinea.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import { armarRenglones, ligaSegura } from '../../resources/js/Components/V2/Expediente/lineaDeTiempo.js'

const consulta = (id, date) => ({ type: 'consultation', id, date })
const resultado = (id, date) => ({ type: 'result', id, date: `${date}T00:00:00+00:00` })
const tipos = (renglones) => renglones.map((r) => (r.tipo === 'ev' ? `ev:${r.key}` : r.tipo === 'pausa' ? `pausa:${r.meses}` : r.tipo))

test('la pausa sale entre los dos eventos consecutivos separados por 3 meses, no antes de la consulta vieja', () => {
    // Caso de la revisión (paciente ficticio 31): consulta 26-nov, laboratorio 21-ago, consulta 20-ago.
    const r = armarRenglones([
        consulta(3, '2026-11-26T16:00:00'),
        resultado(9, '2026-08-21'),
        consulta(2, '2026-08-20T21:00:00'),
    ], { anioActual: 2026 })
    assert.deepEqual(tipos(r), ['hoy', 'mes', 'ev:consultation_3', 'pausa:3', 'mes', 'ev:result_9', 'ev:consultation_2'])
})

test('días seguidos o semanas no llevan pausa', () => {
    const r = armarRenglones([
        consulta(3, '2026-11-26T16:00:00'),
        resultado(9, '2026-11-21'),
        consulta(2, '2026-09-01T10:00:00'),
    ], { anioActual: 2026 })
    assert.equal(r.filter((x) => x.tipo === 'pausa').length, 0)
})

test('el número de meses es el del hueco real', () => {
    const r = armarRenglones([consulta(2, '2026-10-14T10:05:00'), consulta(1, '2026-03-03T12:40:00')], { anioActual: 2026 })
    assert.deepEqual(r.filter((x) => x.tipo === 'pausa').map((x) => x.texto), ['7 meses sin visitas'])
})

test('con el filtro de consultas se mide entre consultas; con el de laboratorio no se rotula', () => {
    const ev = [consulta(3, '2026-11-26T16:00:00'), resultado(9, '2026-11-20'), consulta(2, '2026-06-01T10:00:00'), resultado(8, '2026-02-01')]
    assert.deepEqual(armarRenglones(ev, { filtro: 'consultation', anioActual: 2026 }).filter((x) => x.tipo === 'pausa').map((x) => x.meses), [5])
    assert.equal(armarRenglones(ev, { filtro: 'result', anioActual: 2026 }).filter((x) => x.tipo === 'pausa').length, 0)
})

test('los años anteriores se pliegan en un renglón y se despliegan', () => {
    const ev = [consulta(3, '2026-11-26T16:00:00'), consulta(2, '2025-12-01T10:00:00'), consulta(1, '2024-05-01T10:00:00')]
    const plegado = armarRenglones(ev, { anioActual: 2026 })
    assert.equal(plegado.at(-1).tipo, 'antes')
    assert.equal(plegado.at(-1).texto, '2025 y antes · 2 eventos')
    const abierto = armarRenglones(ev, { anioActual: 2026, anteriores: true })
    assert.equal(abierto.filter((x) => x.tipo === 'ev').length, 3)
    assert.ok(!abierto.some((x) => x.tipo === 'antes'))
})

test('si este año no hay nada, se muestra el año del evento más reciente', () => {
    const r = armarRenglones([consulta(2, '2024-05-01T10:00:00'), consulta(1, '2023-05-01T10:00:00')], { anioActual: 2026 })
    assert.equal(r.filter((x) => x.tipo === 'ev').length, 1)
    assert.equal(r.at(-1).texto, '2023 y antes · 1 evento')
})

test('mismo día: la fecha no se repite', () => {
    const r = armarRenglones([consulta(2, '2026-11-09T17:24:00'), consulta(1, '2026-11-09T16:54:00')], { anioActual: 2026 })
    assert.deepEqual(r.filter((x) => x.tipo === 'ev').map((x) => x.mismoDia), [false, true])
})

test('solo se abren ligas http(s)', () => {
    assert.equal(ligaSegura('https://laboratorio.example.test/r/1'), 'https://laboratorio.example.test/r/1')
    assert.equal(ligaSegura('javascript:alert(1)'), null)
    assert.equal(ligaSegura('data:text/html,hola'), null)
    assert.equal(ligaSegura(null), null)
})

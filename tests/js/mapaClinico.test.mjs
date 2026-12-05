// Pruebas del cálculo del mapa clínico (escala de tiempo y lectura de datos). Datos ficticios.
// Correr con: node --test tests/js/mapaClinico.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import {
    DIA, SPAN_MIN, dia, isoDe, fechaCorta, textoHueco, limites, ventana, acercar, desplazar, rangoDePeriodo,
    esPeriodo, periodoInicial, x, marcas, huecos, visitaCercana, escalaY,
} from '../../resources/js/Components/V2/MapaClinico/escala.js'
import {
    indexar, encendidos, cambiosDeVisita, relacionesDe, coincide, nodosMapa, acomodoMapa, curva, num, textoTramo,
    textoFirmeza, coincidencias, visitaCoincide,
} from '../../resources/js/Components/V2/MapaClinico/datos.js'

const visita = (id, date, extra = {}) => ({
    id, date, time: '10:00', first_time: false, doctor: null, reason: null, diagnoses: [], medications: [], studies: [],
    orders: [], weight: null, bp: null,
    changes: { dx_new: [], rx_new: [], rx_back: [], rx_same: [], rx_gone: [], previous_rx_visit_id: null, no_prescription: true, weight: null },
    ...extra,
})

const MAPA = {
    version: 1,
    today: '2026-11-28',
    restricted_to_own_consultations: false,
    visits: [
        visita(1, '2026-03-03', { diagnoses: ['dx:icd10:E11.9'], medications: ['tx:metformina 850 mg', 'tx:glibenclamida 5 mg'], weight: 84,
            changes: { dx_new: ['dx:icd10:E11.9'], rx_new: ['tx:metformina 850 mg', 'tx:glibenclamida 5 mg'], rx_back: [], rx_same: [], rx_gone: [], previous_rx_visit_id: null, no_prescription: false, weight: { value: 84, previous: null, previous_date: null, delta: null } } }),
        visita(2, '2026-10-14', { diagnoses: ['dx:icd10:E11.9', 'dx:icd10:E78.5'], medications: ['tx:metformina 850 mg', 'tx:atorvastatina 20 mg'], studies: ['result_9'], weight: 80, bp: [130, 80],
            orders: ['Orden de laboratorio'],
            reason: 'Control de lípidos ficticio', surgical_note: null,
            changes: { dx_new: ['dx:icd10:E78.5'], rx_new: ['tx:atorvastatina 20 mg'], rx_seen: [], rx_back: [], rx_same: ['tx:metformina 850 mg'], rx_changed: [], rx_gone: ['tx:glibenclamida 5 mg'], previous_rx_visit_id: 1, previous_rx_date: '2026-03-03', no_prescription: false, weight: { value: 80, previous: 84, previous_date: '2026-03-03', delta: -4 } } }),
        visita(3, '2026-11-26', { surgical_note: { procedure: 'Procedimiento ficticio', diagnosis: null } }),
    ],
    diagnoses: [
        { key: 'dx:icd10:E78.5', label: 'Dislipidemia', code: 'E78.5', start: '2026-10-14', end: '2026-10-14', visits: [2], dates: ['2026-10-14'], variants: ['Dislipidemia'] },
        { key: 'dx:icd10:E11.9', label: 'Diabetes tipo 2', code: 'E11.9', start: '2026-03-03', end: '2026-10-14', visits: [1, 2], dates: ['2026-03-03', '2026-10-14'], variants: ['Diabetes tipo 2'] },
    ],
    treatment: [
        { key: 'tx:metformina 850 mg', label: 'Metformina 850 mg', variants: ['Metformina 850 mg', 'metformina 850mg'], start: '2026-03-03', end: '2026-11-13', last_prescribed: '2026-10-14',
            segments: [{ start: '2026-03-03', end: '2026-04-02', kind: 'duration', visits: [1] }, { start: '2026-10-14', end: '2026-11-13', kind: 'duration', visits: [2] }],
            prescriptions: [{ visit_id: 1, date: '2026-03-03', dosage: '1 tableta', frequency: 'cada 12 horas' }, { visit_id: 2, date: '2026-10-14' }] },
        { key: 'tx:atorvastatina 20 mg', label: 'Atorvastatina 20 mg', variants: ['Atorvastatina 20 mg'], start: '2026-10-14', end: '2026-10-14', last_prescribed: '2026-10-14',
            segments: [{ start: '2026-10-14', end: '2026-10-14', kind: 'mark', visits: [2] }], prescriptions: [{ visit_id: 2, date: '2026-10-14' }] },
        { key: 'tx:glibenclamida 5 mg', label: 'Glibenclamida 5 mg', variants: ['Glibenclamida 5 mg'], start: '2026-03-03', end: '2026-04-02', last_prescribed: '2026-03-03',
            segments: [{ start: '2026-03-03', end: '2026-04-02', kind: 'duration', visits: [1] }], prescriptions: [{ visit_id: 1, date: '2026-03-03' }] },
    ],
    studies: [
        { ref: 'result_8', type: 'result', lane: 'results', date: '2026-02-24', title: 'Química sanguínea', visit_id: null, out_of_range: null },
        { ref: 'result_9', type: 'result', lane: 'results', date: '2026-10-14', title: 'Perfil de lípidos', visit_id: 2, out_of_range: 'alto' },
        { ref: 'result_10', type: 'result', lane: 'results', date: '2026-10-20', title: 'Documento ficticio', visit_id: null, out_of_range: null },
        { ref: 'radiology_4', type: 'radiology', lane: 'imaging', date: '2026-11-12', title: 'Ultrasonido', visit_id: null, out_of_range: null },
    ],
    vitals: { weight: [{ date: '2026-03-03', value: 84 }, { date: '2026-10-14', value: 80 }], bp: [{ date: '2026-10-14', value: 130, value2: 80 }] },
    links: [
        { from: 'dx:icd10:E11.9', to: 'tx:metformina 850 mg', strength: 'firm', visits: [1, 2], firm_visits: 1, doubtful_visits: 1 },
        { from: 'dx:icd10:E11.9', to: 'tx:glibenclamida 5 mg', strength: 'firm', visits: [1], firm_visits: 1, doubtful_visits: 0 },
        { from: 'dx:icd10:E11.9', to: 'tx:atorvastatina 20 mg', strength: 'doubtful', visits: [2], firm_visits: 0, doubtful_visits: 1 },
        { from: 'dx:icd10:E78.5', to: 'tx:atorvastatina 20 mg', strength: 'doubtful', visits: [2], firm_visits: 0, doubtful_visits: 1 },
        { from: 'dx:icd10:E11.9', to: 'study:results', strength: 'doubtful', visits: [2], firm_visits: 0, doubtful_visits: 1 },
    ],
}

test('las fechas se leen al mediodía local y vuelven igual', () => {
    assert.equal(isoDe(dia('2026-03-03')), '2026-03-03')
    assert.equal(new Date(dia('2026-03-03')).getHours(), 12)
    assert.equal(fechaCorta(dia('2026-03-03'), 2026), '3 mar')
    assert.equal(fechaCorta(dia('2025-12-31'), 2026), '31 dic 2025')
    assert.ok(isNaN(dia(null)))
})

test('periodos largos sin visitas en palabras', () => {
    assert.equal(textoHueco(7), '7 meses sin visitas')
    assert.equal(textoHueco(12), '1 año sin visitas')
    assert.equal(textoHueco(27), '2 años y 3 meses sin visitas')
    assert.equal(textoHueco(13), '1 año y 1 mes sin visitas')
})

test('los límites cubren todo y nunca terminan antes de hoy', () => {
    const lim = limites(MAPA)
    assert.ok(lim.min < dia('2026-02-24'))
    assert.ok(lim.max > dia('2026-11-28'))
    assert.equal(lim.hoy, dia('2026-11-28'))
    assert.ok(lim.hayDatos)

    const vacio = limites({ today: '2026-11-28' })
    assert.equal(vacio.hayDatos, false)
    assert.ok(vacio.max - vacio.min >= 45 * DIA - 1)

    const una = limites({ today: '2026-11-28', visits: [visita(1, '2026-11-28')] })
    assert.ok(una.max - una.min >= 45 * DIA - 1, 'una sola consulta: ventana mínima centrada')

    // Una receta de 3 meses recetada hoy no empuja el final de la ventana tres meses al futuro.
    const conReceta = limites({ ...MAPA, treatment: [{ ...MAPA.treatment[0], segments: [{ start: '2026-11-26', end: '2027-02-26', kind: 'duration' }] }] })
    assert.ok(conReceta.max < dia('2027-01-15'), 'el final queda cerca de hoy')
})

test('la ventana respeta límites, tamaño mínimo y tamaño máximo', () => {
    const lim = { min: dia('2025-01-01'), max: dia('2026-12-12') }
    const [a, b] = ventana(dia('2026-05-01'), dia('2026-05-03'), lim)
    assert.equal(b - a, SPAN_MIN)
    const [c, d] = ventana(dia('2020-01-01'), dia('2030-01-01'), lim)
    assert.equal(c, lim.min)
    assert.equal(d, lim.max)
    const [e, f] = ventana(dia('2026-12-01'), dia('2027-03-01'), lim)
    assert.equal(f, lim.max, 'no se pasa del final')
    assert.ok(f - e > 80 * DIA)
})

test('acercar deja fijo el punto bajo el cursor; desplazar mueve sin cambiar el tamaño', () => {
    const lim = { min: dia('2024-01-01'), max: dia('2028-01-01') }
    const t0 = dia('2026-01-01')
    const t1 = dia('2026-12-31')
    const f = 0.25
    const ancla = t0 + f * (t1 - t0)
    const [a, b] = acercar(t0, t1, f, 0.5, lim)
    assert.ok(Math.abs(a + f * (b - a) - ancla) < 1000)
    assert.ok(Math.abs((b - a) - (t1 - t0) / 2) < 1000)
    const [c, d] = desplazar(t0, t1, 10 * DIA, lim)
    assert.equal(d - c, t1 - t0)
    assert.equal(c, t0 + 10 * DIA)
})

test('periodos 3 meses, año y todo', () => {
    const lim = limites(MAPA)
    const [a, b] = rangoDePeriodo('3m', lim)
    assert.equal(b, lim.max)
    assert.ok(Math.abs((b - a) - 92 * DIA) < DIA)
    assert.deepEqual(rangoDePeriodo('todo', lim), [lim.min, lim.max])
    assert.ok(esPeriodo('3m', a, b, lim))
    assert.ok(!esPeriodo('anio', a, b, lim))
    // Toda la historia cabe en un año: se abre en «todo».
    assert.equal(periodoInicial(MAPA, lim), 'todo')
    const larga = { ...MAPA, visits: [visita(0, '2023-01-10'), ...MAPA.visits] }
    assert.equal(periodoInicial(larga, limites(larga)), 'anio')
    // Historia vieja sin visitas en el último año: «todo».
    const vieja = { today: '2026-11-28', visits: [visita(1, '2021-01-10'), visita(2, '2022-05-01')] }
    assert.equal(periodoInicial(vieja, limites(vieja)), 'todo')
})

test('posición en porcentaje', () => {
    assert.equal(x(dia('2026-01-01'), dia('2026-01-01'), dia('2026-01-11')), 0)
    assert.equal(x(dia('2026-01-06'), dia('2026-01-01'), dia('2026-01-11')), 50)
})

test('los rótulos del eje no se enciman y cambian de semanas a años', () => {
    const semanas = marcas(dia('2026-10-01'), dia('2026-11-15'), 900)
    assert.ok(semanas.length >= 5)
    assert.match(semanas[0].texto, /^\d+ [a-z]{3}$/)
    const meses = marcas(dia('2026-01-15'), dia('2026-12-15'), 900)
    assert.ok(meses.some((m) => m.texto === 'feb'))
    const anios = marcas(dia('2010-01-01'), dia('2026-12-31'), 600)
    assert.ok(anios.every((m) => /^\d{4}$/.test(m.texto)))
    for (const [lista, ancho] of [[semanas, 900], [meses, 900], [anios, 600]]) {
        assert.ok(lista.length <= Math.floor(ancho / 56) + 1, `a lo más un rótulo cada 56 px (${lista.length})`)
    }
    // En un teléfono caben menos.
    assert.ok(marcas(dia('2026-01-15'), dia('2026-12-15'), 300).length < meses.length)
})

test('los huecos sin visitas solo salen si son largos y caben', () => {
    const t0 = dia('2026-02-01')
    const t1 = dia('2026-12-12')
    const h = huecos(MAPA.visits, t0, t1, 900)
    assert.equal(h.length, 1)
    assert.equal(h[0].texto, '7 meses sin visitas')
    assert.equal(huecos(MAPA.visits, t0, t1, 200).length, 0, 'sin espacio no se rotula')
})

test('visita más cercana', () => {
    assert.equal(visitaCercana(MAPA.visits, dia('2026-10-20')), 1)
    assert.equal(visitaCercana([], dia('2026-10-20')), -1)
})

test('escala vertical estable', () => {
    const y = escalaY([84, 80, 78])
    assert.ok(y(84) < y(78), 'el valor mayor va más arriba')
    assert.equal(escalaY([80, 80])(80), escalaY([80])(80))
})

test('qué cambió dice solo lo registrado y nunca «suspendido»', () => {
    const idx = indexar(MAPA)
    const c1 = cambiosDeVisita(idx.visitaPorId.get(1), idx).map((c) => c.texto)
    assert.deepEqual(c1, [
        'Primera vez que se anota: Diabetes tipo 2',
        'Primera vez en la receta: Metformina 850 mg, Glibenclamida 5 mg',
        'Peso 84 kg',
    ])
    const c2 = cambiosDeVisita(idx.visitaPorId.get(2), idx)
    const t2 = c2.map((c) => c.texto)
    assert.ok(t2.includes('Primera vez que se anota: Dislipidemia'))
    assert.ok(t2.includes('No está en esta receta: Glibenclamida 5 mg (sí estaba en la del 3 mar)'))
    // Junto al «no está», la advertencia de que eso no es una suspensión.
    assert.ok(c2.find((c) => c.nota && /no quiere decir que se suspendió/.test(c.texto)))
    assert.ok(t2.includes('Sigue igual en la receta: Metformina 850 mg'))
    assert.ok(t2.includes('Se pidió: Orden de laboratorio'))
    assert.ok(t2.includes('Peso 80 kg: 4 kg menos que el 3 mar'))
    const ligado = c2.find((c) => c.texto.startsWith('Estudio ligado: Perfil de lípidos'))
    assert.ok(ligado.aviso)
    assert.equal(ligado.ref, 'result_9', 'el estudio ligado se puede abrir desde el panel')
    assert.ok(t2.filter((t) => !t.includes('no quiere decir')).every((t) => !/suspend/i.test(t)))
    assert.deepEqual(cambiosDeVisita(idx.visitaPorId.get(3), idx).map((c) => c.texto), ['Nota quirúrgica: Procedimiento ficticio', 'Sin receta en esta visita'])

    // Cambio de dosis o frecuencia, «ya se había recetado» y «otra vez».
    const v = { ...MAPA.visits[1], changes: { ...MAPA.visits[1].changes, rx_same: [], rx_gone: [], rx_new: [], rx_seen: ['tx:glibenclamida 5 mg'], rx_back: ['tx:atorvastatina 20 mg'],
        rx_changed: [{ key: 'tx:metformina 850 mg', before: '1 tab · c/24 h', after: '1 tab · c/12 h' }] } }
    const t3 = cambiosDeVisita(v, idx).map((c) => c.texto)
    assert.ok(t3.includes('Cambia la dosis o la frecuencia: Metformina 850 mg (antes 1 tab · c/24 h; ahora 1 tab · c/12 h)'))
    assert.ok(t3.includes('Ya se había recetado antes: Glibenclamida 5 mg'))
    assert.ok(t3.includes('Otra vez en la receta: Atorvastatina 20 mg (no estaba en la del 3 mar)'))
})

test('elegir un diagnóstico enciende su tratamiento y sus estudios ligados', () => {
    const idx = indexar(MAPA)
    const e = encendidos({ tipo: 'dx', key: 'dx:icd10:E11.9' }, idx)
    assert.ok(e.claves.has('tx:metformina 850 mg'))
    assert.ok(e.claves.has('study:results'))
    assert.ok(!e.claves.has('dx:icd10:E78.5'))
    assert.ok(e.estudios.has('result_9'))
    assert.ok(!e.estudios.has('result_8'), 'un estudio sin consulta no se liga')
    assert.deepEqual([...e.visitas], [1, 2])

    const t = encendidos({ tipo: 'tx', key: 'tx:atorvastatina 20 mg' }, idx)
    assert.ok(t.claves.has('dx:icd10:E78.5') && t.claves.has('dx:icd10:E11.9'))

    const v = encendidos({ tipo: 'visita', id: 2 }, idx)
    assert.ok(v.claves.has('vital:weight') && v.claves.has('vital:bp') && v.claves.has('study:results'))

    assert.equal(encendidos(null, idx), null)
    assert.equal(encendidos({ tipo: 'dx', key: 'no-existe' }, idx), null)
})

test('relaciones para el panel: firmes primero y siempre con en qué se basan', () => {
    const idx = indexar(MAPA)
    const r = relacionesDe('dx:icd10:E11.9', idx)
    assert.equal(r[0].firme, true)
    assert.equal(r.at(-1).firme, false)
    assert.deepEqual(relacionesDe('tx:atorvastatina 20 mg', idx).map((x) => x.nombre).sort(), ['Diabetes tipo 2', 'Dislipidemia'])
    assert.equal(textoFirmeza({ firme: true, solas: 3, juntas: 4 }), 'firme: fue el único diagnóstico en 3 de 4 consultas en que se anotaron juntos')
    assert.equal(textoFirmeza({ firme: false, solas: 1, juntas: 7 }), 'dudosa: fue el único diagnóstico solo en 1 de 7 consultas en que se anotaron juntos')
    assert.equal(textoFirmeza({ firme: false, solas: 0, juntas: 1 }), 'dudosa: siempre junto con otros diagnósticos (1 consulta)')
    const met = relacionesDe('tx:metformina 850 mg', idx)[0]
    assert.deepEqual([met.solas, met.juntas], [1, 2])
})

test('búsqueda: motivo, dosis, nota quirúrgica y texto del resultado; en orden de fecha para Enter', () => {
    const idx = indexar(MAPA, { result_10: ['', 'Texto ficticio con colesterol elevado'] })
    assert.deepEqual(coincidencias('lipidos', idx).map((c) => c.sel), [
        { tipo: 'visita', id: 2 }, // por el motivo
        { tipo: 'estudio', ref: 'result_9' }, // por el título
    ])
    assert.deepEqual(coincidencias('colesterol', idx).map((c) => c.sel), [{ tipo: 'estudio', ref: 'result_10' }])
    assert.deepEqual(coincidencias('cada 12', idx).map((c) => c.sel), [{ tipo: 'tx', key: 'tx:metformina 850 mg' }])
    assert.deepEqual(coincidencias('procedimiento', idx).map((c) => c.sel), [{ tipo: 'visita', id: 3 }])
    assert.deepEqual(coincidencias('x', idx), [], 'con menos de dos letras no hay coincidencias')
    // Una visita coincide también por lo que se anotó en ella.
    assert.ok(visitaCoincide(idx.visitaPorId.get(2), 'atorva', idx))
    assert.ok(!visitaCoincide(idx.visitaPorId.get(3), 'atorva', idx))
})

test('la búsqueda ignora acentos y mayúsculas', () => {
    assert.ok(coincide(['Atorvastatina 20 mg'], 'ATOR'))
    assert.ok(coincide(['Química sanguínea'], 'quimica'))
    assert.ok(!coincide(['Losartán'], 'metf'))
    assert.ok(coincide(['Losartán'], 'm'), 'con menos de dos letras no se filtra')
    assert.ok(!coincide(['Infección de vías respiratorias'], 'ator'), 'por inicio de palabra, no a media palabra')
    assert.ok(coincide(['E11.9 Diabetes'], 'e11'))
    assert.ok(coincide(['Diabetes mellitus tipo 2'], 'tipo 2'), 'con espacio se busca el texto tal cual')
})

test('modo Mapa: tres columnas fijas y líneas que van de una orilla a otra', () => {
    const idx = indexar(MAPA)
    const cols = nodosMapa(idx)
    assert.deepEqual(cols.dx.map((n) => n.titulo), ['Dislipidemia', 'Diabetes tipo 2'])
    // Baricentro: Atorvastatina (ligada a Dislipidemia, que va primero) sube; las demás quedan junto a Diabetes.
    assert.deepEqual(cols.tx.map((n) => n.key), ['tx:atorvastatina 20 mg', 'tx:metformina 850 mg', 'tx:glibenclamida 5 mg'])
    assert.deepEqual(cols.seg.map((n) => n.titulo), ['Resultados', 'Imagen', 'Peso', 'Presión'])
    assert.ok(cols.seg[0].alerta)
    assert.equal(cols.seg[2].meta, '84 a 80 kg desde mar 2026')
    assert.equal(cols.seg[0].meta, '3 estudios · 1 fuera de rango')
    assert.equal(cols.dx[1].meta, '2 consultas · última 14 oct')

    const a = acomodoMapa(cols, 960)
    const p = a.pos.get('dx:icd10:E11.9')
    const q = a.pos.get('tx:metformina 850 mg')
    assert.equal(p.col, 0)
    assert.equal(q.col, 1)
    assert.ok(q.x > p.x + p.w)
    assert.match(curva(p, q), /^M [\d.]+ [\d.]+ C /)
    // En un teléfono las columnas no bajan de 168 px: el mapa se recorre de lado.
    assert.ok(acomodoMapa(cols, 340).ancho > 340)
})

test('textos de tramo y números', () => {
    assert.equal(textoTramo({ kind: 'duration', start: '2026-03-03', end: '2026-04-01', visits: [1] }, 2026), 'Del 3 mar al 1 abr, según la duración escrita')
    assert.equal(textoTramo({ kind: 'duration', start: '2026-01-01', end: '2026-03-08', visits: [1, 2] }, 2026), 'Del 1 ene al 8 mar: 2 recetas con duración escrita, unidas porque entre una y otra pasaron a lo más 7 días')
    assert.equal(textoTramo({ kind: 'mark', start: '2026-03-03', end: '2026-03-03' }, 2026), 'Recetado el 3 mar; la duración escrita no se pudo leer')
    assert.equal(num(78.5), '78.5')
    assert.equal(num(80), '80')
    assert.equal(num(null), '')
})

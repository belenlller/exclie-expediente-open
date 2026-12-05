// Pruebas de la lógica de la pantalla nueva de consulta. Correr con: node --test tests/js/consultaDocumento.test.mjs
// Datos ficticios: ningún nombre, fecha ni valor corresponde a un paciente real.
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import {
    formularioInicial, textoLleno, calcularImc, categoriaImc, contenidoApartado, avanceEsenciales,
    opcionalesDisponibles, opcionalesAbiertosAlInicio, apartadosVisibles, apartadoDeError, etiquetaError,
    resumenErrores, clasificarFallo, mensajeFallo, fechaCorta, edad, ultimosSignos, ultimaToma,
    sugerenciasDiagnostico, elegirDelCatalogo, diagnosticoParaFormulario, tipoCatalogo, ultimaReceta,
    renglonParaFormulario, repetirReceta, detalleRenglon, urlConParametros, debeAvisarAlSalir,
    esAtajoGuardar, leerPreferencia, guardarPreferencia, clavePreferencia, marcarCierre, tomarCierre, quitarCierre,
    debeRedirigir, limpiarRedireccion, notaQuirurgicaConDiagnosticos, quirurgicaEnUso, resumenCierre, objetoConDatos,
    coincideConsultaGuardada, redireccionInesperada, motivoCoincide, consultaDeUrl, esEnvioDeConsulta,
    CLAVE_CIERRE,
} from '../../resources/js/Components/V2/ConsultaDocumento/consultaDocumento.js'

const raiz = fileURLToPath(new URL('../../', import.meta.url))

// Llaves del useForm de Create.vue, leídas de su código: si alguien agrega un campo allá, esta prueba falla
// y avisa que la pantalla nueva también lo necesita.
function llavesDeCreateVue() {
    const src = readFileSync(`${raiz}resources/js/Pages/V2/Consultations/Create.vue`, 'utf8')
    const ini = src.indexOf('const form = useForm({')
    assert.ok(ini >= 0, 'Create.vue ya no define const form = useForm({')
    const fin = src.indexOf('\n});', ini)
    const bloque = src.slice(ini, fin).split('\n').slice(1)
    const arriba = []
    const anidadas = {}
    let actual = null
    for (const linea of bloque) {
        const m4 = linea.match(/^ {4}([a-z_]+):/)
        const m8 = linea.match(/^ {8}([a-z_]+):/)
        if (m4) { arriba.push(m4[1]); actual = m4[1] }
        else if (m8 && actual) (anidadas[actual] ??= []).push(m8[1])
    }
    return { arriba, anidadas }
}

class Memoria {
    constructor() { this.m = new Map() }
    getItem(k) { return this.m.has(k) ? this.m.get(k) : null }
    setItem(k, v) { this.m.set(k, String(v)) }
    removeItem(k) { this.m.delete(k) }
}
class Rota { getItem() { throw new Error('bloqueado') } setItem() { throw new Error('bloqueado') } removeItem() { throw new Error('bloqueado') } }

test('el formulario es el mismo de Create.vue: mismas llaves arriba y dentro de orden y nota quirúrgica', () => {
    const { arriba, anidadas } = llavesDeCreateVue()
    const f = formularioInicial({})
    assert.deepEqual(Object.keys(f).sort(), [...arriba].sort())
    assert.deepEqual(Object.keys(f.medical_order).sort(), [...anidadas.medical_order].sort())
    assert.deepEqual(Object.keys(f.surgical_note).sort(), [...anidadas.surgical_note].sort())
})

test('valores iniciales como Create.vue', () => {
    const f = formularioInicial({ preselected_patient_id: '7', is_first_time_prop: false, initialSpecialtyCode: 'questionnaires', initialSpecialtyData: { a: 1 }, invitationToken: 'tok' }, new Date(2026, 10, 28, 9, 5))
    assert.equal(f.patient_id, 7)
    assert.equal(f.consulted_at, '2026-11-28T09:05')
    assert.equal(f.visit_kind, 'SUBSECUENTE')
    assert.equal(f.temperature_c, null, 'sin 36.5 por defecto')
    assert.equal(f.specialty_code, 'questionnaires')
    assert.deepEqual(f.specialty_data, { a: 1 })
    assert.equal(f.invitation_token, 'tok')
    const g = formularioInicial({})
    assert.equal(g.patient_id, null)
    assert.equal(g.visit_kind, 'PRIMERA_VEZ')
    assert.equal(g.invitation_token, null)
    assert.equal(g.specialty_code, '')
})

test('texto lleno ignora el HTML vacío de Quill', () => {
    assert.equal(textoLleno('<p><br></p>'), false)
    assert.equal(textoLleno('  '), false)
    assert.equal(textoLleno('<p>BH</p>'), true)
    assert.equal(textoLleno(null), false)
})

test('IMC con el mismo redondeo que la pantalla de hoy', () => {
    assert.equal(calcularImc(77, 1.63), 29)
    assert.equal(calcularImc(70.5, 1.7), 24.4)
    assert.equal(calcularImc('', 1.7), null)
    assert.equal(calcularImc(70, 0), null)
    assert.equal(calcularImc(70, ''), null)
    assert.equal(categoriaImc(24.4), 'Normal')
    assert.equal(categoriaImc(30), 'Obesidad')
    assert.equal(categoriaImc(null), null)
})

test('avance de los cuatro esenciales con la regla del aviso de completitud', () => {
    const vacio = formularioInicial({})
    let a = avanceEsenciales(vacio)
    assert.equal(a.hechos.length, 0)
    assert.deepEqual(a.faltan.map((x) => x.id), ['motivo', 'exploracion', 'diagnostico', 'plan'])

    const lleno = { ...vacio, reason: 'Control', physical_exam: 'Sin edema', diagnoses: [{ id: 1 }], plan: '<p>Seguir</p>' }
    a = avanceEsenciales(lleno)
    assert.equal(a.hechos.length, 4, 'el examen detallado cuenta como exploración, igual que hoy')
    assert.equal(a.faltan.length, 0)

    const soloAnalisis = { ...vacio, assessment: 'Probable faringitis' }
    assert.ok(avanceEsenciales(soloAnalisis).faltan.some((x) => x.id === 'diagnostico'), 'sin código no cuenta como diagnóstico')

    const cuestionario = avanceEsenciales(vacio, { esCuestionario: true })
    assert.equal(cuestionario.aplica, false)
    assert.deepEqual(cuestionario.faltan, [])
})

test('contenido por apartado para el índice', () => {
    const f = formularioInicial({})
    assert.equal(contenidoApartado('signos', f), false)
    assert.equal(contenidoApartado('signos', { ...f, pulse: 0 }), true)
    assert.equal(contenidoApartado('alergias', f), false)
    assert.equal(contenidoApartado('alergias', { ...f, allergy_status: 'denied' }), true)
    assert.equal(contenidoApartado('ordenes', { ...f, medical_order: { type: 'Laboratorio', content: '<p><br></p>' } }), false)
    assert.equal(contenidoApartado('ordenes', { ...f, medical_order: { type: 'Laboratorio', content: '<p>BH</p>' } }), true)
    assert.equal(contenidoApartado('quirurgica', f), false)
    assert.equal(contenidoApartado('quirurgica', { ...f, surgical_note: { ...f.surgical_note, surgery_time: 40 } }), true)
    assert.equal(contenidoApartado('especialidad', { ...f, specialty_code: 'gyn', specialty_data: { gyn: { fum: '' } } }), false)
    assert.equal(contenidoApartado('especialidad', { ...f, specialty_code: 'gyn', specialty_data: { gyn: { menarca: 12 } } }), true)
    assert.equal(contenidoApartado('diagnostico', { ...f, assessment: 'texto' }), true)
    assert.equal(objetoConDatos({ a: [], b: { c: '' }, d: false }), false)
})

test('apartados disponibles, abiertos al inicio y su orden', () => {
    assert.deepEqual(opcionalesDisponibles({ esCuestionario: true }).map((o) => o.id), ['especialidad'])
    assert.ok(!opcionalesDisponibles({ ocultarRevision: true }).some((o) => o.id === 'revision'), 'respeta hide_revision_por_sistemas')
    assert.equal(opcionalesDisponibles({}).length, 8)

    const f = { ...formularioInicial({}), specialty_code: 'gyn', vaccines: [{ vaccine_name: 'X' }] }
    const abiertos = opcionalesAbiertosAlInicio(f, {})
    assert.ok(!abiertos.has('especialidad'), 'la especialidad por omisión no se monta sola: la de hoy la tiene en una pestaña perezosa')
    assert.ok(abiertos.has('vacunas'), 'lo que ya trae contenido abre solo')
    assert.ok(!abiertos.has('ordenes'))

    const orden = apartadosVisibles(new Set(['notas', 'revision', 'especialidad']), {})
    assert.deepEqual(orden, ['signos', 'alergias', 'motivo', 'padecimiento', 'revision', 'exploracion', 'especialidad', 'diagnostico', 'plan', 'receta', 'notas'])

    const primero = apartadosVisibles(new Set(['especialidad']), { especialidadPrimero: true })
    assert.deepEqual(primero.slice(0, 4), ['signos', 'alergias', 'especialidad', 'motivo'])

    assert.deepEqual(apartadosVisibles(new Set(['especialidad', 'notas']), { esCuestionario: true }), ['especialidad'], 'el cuestionario oculta la nota médica, como hoy')
    assert.ok(!apartadosVisibles(new Set(['revision']), { ocultarRevision: true }).includes('revision'))
})

test('errores del servidor van a su apartado con etiqueta legible', () => {
    assert.equal(apartadoDeError('prescriptions.0.medication'), 'receta')
    assert.equal(apartadoDeError('bp_systolic'), 'signos')
    assert.equal(apartadoDeError('allergies.1.allergen'), 'alergias')
    assert.equal(apartadoDeError('patient_id'), 'datos')
    assert.equal(apartadoDeError('surgical_note.surgeon'), 'quirurgica')
    assert.equal(etiquetaError('prescriptions.1.medication'), 'Medicamento 2')
    assert.equal(etiquetaError('bp_systolic'), 'Presión sistólica')
    assert.equal(etiquetaError('zzz'), 'zzz')
    const r = resumenErrores({ plan: 'muy largo', patient_id: 'requerido', pulse: ['fuera de rango'] })
    assert.deepEqual(r.map((e) => e.apartado), ['datos', 'signos', 'plan'])
    assert.equal(r[1].mensaje, 'fuera de rango')
})

test('fallas al guardar: sesión, red, permiso y servidor', () => {
    assert.equal(clasificarFallo(419), 'sesion')
    assert.equal(clasificarFallo(401), 'sesion')
    assert.equal(clasificarFallo(0), 'red')
    assert.equal(clasificarFallo(undefined), 'red')
    assert.equal(clasificarFallo(403), 'permiso')
    assert.equal(clasificarFallo(500), 'servidor')
    assert.match(mensajeFallo('sesion'), /sigue aquí/)
    assert.match(mensajeFallo('servidor', 502), /error 502/)
    for (const t of ['sesion', 'red', 'permiso', 'tamano', 'cuenta', 'servidor']) assert.ok(!mensajeFallo(t).includes('—'), 'sin rayas largas')
})

test('B-3: la especialidad solo se monta en los mismos casos que la pantalla de hoy (ob, gyn_ob, peds, sin especialidad)', () => {
    // Paridad: hoy el formulario de especialidad vive en una pestaña perezosa y solo se monta solo con cuestionario,
    // «especialidad primero» o el selector de tipo gineco-obstétrico. ObForm y GyneObForm escriben la FUM al montarse.
    for (const code of ['ob', 'gyn_ob', 'peds', '']) {
        const f = { ...formularioInicial({ initialSpecialtyCode: code }) }
        assert.ok(!opcionalesAbiertosAlInicio(f, {}).has('especialidad'), `${code || 'sin especialidad'}: no se monta sola`)
        assert.ok(!opcionalesAbiertosAlInicio({ ...f, specialty_data: { embarazo: { fum: '2026-08-01' } } }, {}).has('especialidad'), `${code || 'sin especialidad'}: ni con datos precargados`)
        assert.deepEqual(f.specialty_data, {}, 'sin abrirla viaja {} como hoy')
    }
    assert.ok(opcionalesAbiertosAlInicio(formularioInicial({ initialSpecialtyCode: 'ob' }), { montarEspecialidad: true }).has('especialidad'), 'selector de tipo o «especialidad primero»: se monta, como hoy')
    const cuestionario = formularioInicial({ initialSpecialtyCode: 'questionnaires', initialSpecialtyData: { responses: [1] } })
    assert.ok(opcionalesAbiertosAlInicio(cuestionario, { esCuestionario: true, montarEspecialidad: true }).has('especialidad'), 'cuestionario por invitación: se monta, como hoy')
})

test('B-1: motivo igual sin importar espacios, mayúsculas ni el recorte de 140 del servidor (T5B)', () => {
    assert.equal(motivoCoincide('control de presión arterial', 'Control   de\n\npresión  arterial'), true)
    const largo = 'Control' + ' '.repeat(60) + 'de presión arterial con cefalea vespertina desde hace tres semanas y mareo ocasional al levantarse por la mañana'
    const recorte = (largo.slice(0, 140).replace(/\s+$/, '')) + '...'
    assert.equal(motivoCoincide(recorte, largo), true, 'el recorte del servidor con espacios de más se reconoce')
    assert.equal(motivoCoincide(recorte, 'Otro motivo'), false)
    assert.equal(motivoCoincide('...', 'Cualquier cosa'), false, 'un recorte vacío no coincide con todo')
    assert.equal(motivoCoincide(null, ''), true)
})

test('B-1: solo cuenta una consulta nueva, con la misma hora, motivo y signos; nunca una anterior ni el borrador del Dictado (T5C, T6)', () => {
    const form = { ...formularioInicial({}), consulted_at: '2026-11-28T20:45', reason: 'Control  de presión', weight_kg: 77, bp_systolic: 126, bp_diastolic: 80 }
    const anterior = { id: 90, consulted_at: '2026-11-28T20:45:00', reason: 'Control de presión', weight_kg: '77.0', bp_systolic: 126, bp_diastolic: 80 }
    const nueva = { ...anterior, id: 98 }
    // T5C: la anterior del mismo paciente y minuto ya existía antes de mandar; la nueva no.
    assert.equal(coincideConsultaGuardada([nueva, anterior], form, { idsPrevios: [90] }).id, 98)
    assert.equal(coincideConsultaGuardada([anterior], form, { idsPrevios: [90] }), null, 'la que ya existía no es la guardada')
    // T6: borrador del Dictado en el mismo minuto, sin motivo ni signos.
    const sinMotivo = { ...formularioInicial({}), consulted_at: '2026-11-28T20:45', subjective: 'Refiere…', plan: 'Seguir' }
    const borrador = { id: 93, consulted_at: '2026-11-28T20:45:32', reason: null }
    assert.equal(coincideConsultaGuardada([borrador], sinMotivo, { idsPrevios: [], excluir: [93] }), null, 'el borrador abierto desde esta pantalla se excluye')
    assert.equal(coincideConsultaGuardada([borrador], sinMotivo, { idsPrevios: [93] }), null, 'un borrador creado antes de mandar tampoco cuenta')
    assert.equal(coincideConsultaGuardada([{ ...borrador, id: 94 }], form, { idsPrevios: [] }), null, 'un borrador vacío no tiene el motivo ni los signos de esta captura')
    // Signos distintos: no es la misma.
    assert.equal(coincideConsultaGuardada([{ ...nueva, weight_kg: 78 }], form, { idsPrevios: [90] }), null)
    assert.equal(coincideConsultaGuardada([nueva], { ...form, consulted_at: '' }), null)
    assert.equal(coincideConsultaGuardada(null, form), null)
})

test('B-1/B-2: la URL final dice qué consulta aceptó el servidor; el interceptor solo toca el envío', () => {
    assert.equal(consultaDeUrl('http://127.0.0.1:8120/v2/consultations/101'), 101)
    assert.equal(consultaDeUrl('/v2/consultations/101/'), 101)
    assert.equal(consultaDeUrl('/v2/consultations/create-documento?patient=5'), null)
    assert.equal(consultaDeUrl('/v2/consultations'), null)
    assert.equal(consultaDeUrl(''), null)
    const guardar = 'http://127.0.0.1:8120/v2/consultations'
    assert.equal(esEnvioDeConsulta({ method: 'post', url: guardar }, guardar), true)
    assert.equal(esEnvioDeConsulta({ method: 'post', url: 'http://127.0.0.1:8120/clinical/patients/5/virtual-doctor' }, guardar), false, 'el Médico Virtual no se toca (N-1)')
    assert.equal(esEnvioDeConsulta({ method: 'post', url: '/clinical/medical-catalogs/suggest-codes' }, guardar), false)
    assert.equal(esEnvioDeConsulta({ method: 'get', url: guardar }, guardar), false)
})

test('un envío redirigido al inicio de sesión o a otro paso de la cuenta no cuenta como guardado', () => {
    assert.equal(redireccionInesperada('http://127.0.0.1:8120/v2/consultations/88'), null, 'éxito')
    assert.equal(redireccionInesperada('http://127.0.0.1:8120/v2/consultations/create-documento?patient=5'), null, 'error de validación')
    assert.equal(redireccionInesperada('http://127.0.0.1:8120/login'), 'sesion')
    assert.equal(redireccionInesperada('/login?x=1'), 'sesion')
    assert.equal(redireccionInesperada('http://127.0.0.1:8120/password/change'), 'cuenta')
    assert.equal(redireccionInesperada(''), null)
    assert.match(mensajeFallo('cuenta'), /sigue aquí/)
})

test('fechas de pared y edad', () => {
    assert.equal(fechaCorta('2026-11-26T10:30:00'), '26 nov 2026')
    assert.equal(fechaCorta('2026-11-26 10:30:00', { conHora: true }), '26 nov 2026, 10:30')
    assert.equal(fechaCorta('2026-03-02', { conAnio: false }), '2 mar')
    assert.equal(fechaCorta(null), '')
    assert.equal(edad('1984-03-12', new Date(2026, 10, 28)), 42)
    assert.equal(edad('1984-12-12', new Date(2026, 10, 28)), 41)
    assert.equal(edad('', new Date()), null)
})

const recientes = [
    { id: 30, consulted_at: '2026-11-26T10:00:00', bp_systolic: 128, bp_diastolic: 82, weight_kg: '78.0', pulse: null, bmi: 29.4, height_m: null },
    { id: 20, consulted_at: '2026-08-01T10:00:00', bp_systolic: 130, bp_diastolic: null, pulse: 76, temperature_c: '36.5', height_m: '1.63' },
]

test('último valor conocido de cada signo y última toma', () => {
    const s = ultimosSignos(recientes)
    assert.deepEqual(s.presion, { valor: '128/82', fecha: '2026-11-26T10:00:00' })
    assert.equal(s.pulse.valor, 76, 'si la última no lo tiene, se toma de la anterior')
    assert.equal(s.weight_kg.valor, 78)
    assert.equal(s.height_m.valor, 1.63)
    assert.equal(s.temperature_c.valor, 36.5)
    assert.equal(s.oxygen_saturation, undefined)
    assert.deepEqual(ultimosSignos(null), {})

    const t = ultimaToma(recientes)
    assert.equal(t.consultaId, 30)
    assert.deepEqual(t.valores.map((v) => v.etiqueta), ['Presión', 'Peso', 'IMC'])
    assert.equal(ultimaToma([{ id: 1, consulted_at: '2026-01-01' }]), null)
})

test('sugerencias de diagnóstico con las llaves que manda el servidor (name, date)', () => {
    const historicos = [
        { code: 'E11', name: 'Diabetes mellitus tipo 2', code_system: 'icd10', date: '2026-11-26 10:00:00' },
        { code: 'I10', name: 'Hipertensión esencial', code_system: 'icd10', date: '2026-08-01 10:00:00' },
        { code: 'PERSONAL', name: 'Dolor lumbar mecánico', code_system: 'custom', date: '2026-07-01' },
        { code: 'BA00', description: 'Forma vieja con description', code_system: 'icd11', consulted_at: '2025-01-01' },
        { code: 'X', name: '  ', code_system: 'icd10' },
    ]
    const s = sugerenciasDiagnostico(historicos, [{ id: 9, code: 'I10', description: 'Otra descripción', type: 'CIE10' }])
    assert.deepEqual(s.map((x) => x.descripcion), ['Diabetes mellitus tipo 2', 'Dolor lumbar mecánico', 'Forma vieja con description'])
    assert.equal(s[0].tipo, 'CIE10')
    assert.equal(s[0].fecha, '2026-11-26 10:00:00')
    assert.equal(s[1].tipo, 'PERSONAL')
    assert.equal(s[2].tipo, 'CIE11')
    assert.equal(sugerenciasDiagnostico(historicos, [], 2).length, 2)
    assert.equal(sugerenciasDiagnostico(historicos, [{ description: 'diabetes MELLITUS tipo 2' }]).some((x) => x.codigo === 'E11'), false)
    assert.equal(tipoCatalogo('raro'), 'CIE10')
})

test('aceptar una sugerencia: del catálogo si está, si no con código y descripción', () => {
    const [sug] = sugerenciasDiagnostico([{ code: 'E11', name: 'Diabetes mellitus tipo 2', code_system: 'icd10' }], [])
    const resultados = [
        { id: 4, code: 'E11.9', description: 'Diabetes sin complicaciones', type: 'CIE10' },
        { id: 5, code: 'e11', description: 'Diabetes mellitus tipo 2', type: 'CIE10', _mine: true, uses: 3 },
        { id: 6, code: 'E11', description: 'Otra', type: 'CIE11' },
    ]
    const cat = elegirDelCatalogo(resultados, sug)
    assert.equal(cat.id, 5)
    assert.deepEqual(diagnosticoParaFormulario(sug, cat), { id: 5, code: 'e11', description: 'Diabetes mellitus tipo 2', type: 'CIE10' }, 'sin marcas _mine/uses, como DiagnosisManager')
    assert.equal(elegirDelCatalogo([], sug), null)
    assert.deepEqual(diagnosticoParaFormulario(sug, null), { id: null, code: 'E11', description: 'Diabetes mellitus tipo 2', type: 'CIE10' })

    const [pers] = sugerenciasDiagnostico([{ code: 'PERSONAL', name: 'Dolor lumbar mecánico', code_system: 'custom' }], [])
    assert.equal(elegirDelCatalogo([{ id: 8, code: 'P-1', description: 'dolor lumbar mecanico', type: 'PERSONAL' }], pers).id, 8)
    assert.equal(diagnosticoParaFormulario(pers).type, 'PERSONAL')
})

const consultasConReceta = [
    { id: 11, consulted_at: '2026-05-01 10:00:00', prescriptions: [{ medication: 'Paracetamol 500 mg' }] },
    { id: 12, consulted_at: '2026-11-26 10:00:00', prescriptions: [
        { id: 100, consultation_id: 12, medication: 'Metformina 850 mg', medication_id: 3, dosage: '1 tableta', frequency: 'Cada 12 horas', duration: '90 días', route: 'Oral', presentation: 'Tabletas', notes: null, controlled_group: null, deleted_at: null },
        { id: 101, consultation_id: 12, medication: 'Losartán 50 mg', medication_id: null, dosage: '1 tableta', frequency: 'Cada 24 horas', duration: '90 días', route: 'Oral', presentation: null, controlled_group: 'IV' },
    ] },
    { id: 13, consulted_at: '2026-11-27 10:00:00', prescriptions: [] },
]

test('repetir la última receta copia renglones a esta captura sin duplicar', () => {
    const u = ultimaReceta(consultasConReceta)
    assert.equal(u.consultaId, 12, 'la más reciente con receta, no la vacía de después')
    const r = renglonParaFormulario(u.renglones[0])
    assert.deepEqual(Object.keys(r).sort(), ['controlled_group', 'dosage', 'duration', 'frequency', 'generic_name', 'medication', 'medication_id', 'notes', 'presentation', 'route'].sort(), 'misma forma que PrescriptionManager, sin id ni consultation_id')
    assert.equal(r.notes, '')
    assert.equal(r.presentation, 'Tabletas')

    const primero = repetirReceta([], u.renglones)
    assert.equal(primero.agregados, 2)
    assert.equal(primero.lista[1].controlled_group, 'IV')
    const segundo = repetirReceta(primero.lista, u.renglones)
    assert.equal(segundo.agregados, 0)
    assert.equal(segundo.repetidos, 2)
    assert.equal(segundo.lista.length, 2, 'pulsar dos veces no duplica')
    assert.equal(ultimaReceta([]), null)
    assert.equal(detalleRenglon(r), '1 tableta · Cada 12 horas · 90 días')
})

test('copia de diagnósticos a la nota quirúrgica igual que hoy', () => {
    const vacia = formularioInicial({}).surgical_note
    assert.equal(quirurgicaEnUso(vacia), false)
    assert.equal(notaQuirurgicaConDiagnosticos(vacia, [{ code: 'K35', description: 'Apendicitis' }]), null, 'sin nota en uso no se siembra')
    const enUso = { ...vacia, surgeon: 'Cirujano' }
    assert.equal(notaQuirurgicaConDiagnosticos(enUso, [{ code: 'K35', description: 'Apendicitis' }, { code: '', description: 'Otro' }]).diagnosis_pre_op, 'K35 - Apendicitis, Otro')
    assert.equal(notaQuirurgicaConDiagnosticos({ ...enUso, diagnosis_pre_op: 'ya' }, [{ description: 'X' }]), null)
})

test('la redirección conserva los parámetros de la URL', () => {
    assert.equal(urlConParametros('https://app.test/v2/consultations/create-documento', '?patient=5&invitation=abc'), 'https://app.test/v2/consultations/create-documento?patient=5&invitation=abc')
    assert.equal(urlConParametros('/x', ''), '/x')
    assert.equal(urlConParametros('/x?a=1', 'b=2'), '/x?a=1&b=2')
})

test('aviso al salir solo en navegaciones completas con cambios', () => {
    assert.equal(debeAvisarAlSalir({ method: 'get', only: [] }, { sucio: true }), true)
    assert.equal(debeAvisarAlSalir({ method: 'get', only: [] }, { sucio: false }), false)
    assert.equal(debeAvisarAlSalir({ method: 'post', only: [] }, { sucio: true }), false, 'guardar no pregunta')
    assert.equal(debeAvisarAlSalir({ method: 'get', only: ['patient'] }, { sucio: true }), false, 'recargar datos del paciente no pregunta')
    assert.equal(debeAvisarAlSalir({ method: 'get', only: [], prefetch: true }, { sucio: true }), false)
    assert.equal(debeAvisarAlSalir({ method: 'get', only: [] }, { sucio: true, permitido: true }), false)
    assert.equal(debeAvisarAlSalir({ method: 'get', only: [], except: ['x'] }, { sucio: true }), false)
    const aqui = 'https://app.test/v2/consultations/create-documento?patient=5'
    assert.equal(debeAvisarAlSalir({ method: 'get', only: [], preserveState: true, url: new URL(aqui) }, { sucio: true, urlActual: aqui }), false, 'recargar la misma pantalla no pregunta')
    assert.equal(debeAvisarAlSalir({ method: 'get', only: [], preserveState: false, url: new URL('https://app.test/v2/patients/5') }, { sucio: true, urlActual: aqui }), true)
    assert.equal(esAtajoGuardar({ ctrlKey: true, key: 's' }), true)
    assert.equal(esAtajoGuardar({ metaKey: true, key: 'S' }), true)
    assert.equal(esAtajoGuardar({ ctrlKey: true, altKey: true, key: 's' }), false)
    assert.equal(esAtajoGuardar({ key: 's' }), false)
})

test('preferencia por usuario y almacenamiento que falla sin romper', () => {
    const m = new Memoria()
    assert.equal(leerPreferencia(m, 7), false)
    guardarPreferencia(m, 7, true)
    assert.equal(leerPreferencia(m, 7), true)
    assert.equal(leerPreferencia(m, 8), false, 'otro usuario en el mismo navegador no hereda la preferencia')
    assert.equal(m.getItem(clavePreferencia(7)), '1')
    guardarPreferencia(m, 7, false)
    assert.equal(leerPreferencia(m, 7), false)
    const r = new Rota()
    assert.equal(leerPreferencia(r, 7), false)
    assert.equal(guardarPreferencia(r, 7, true), false)
    assert.equal(leerPreferencia(undefined, 7), false)
})

test('marca de cierre: una sola vez, sin datos clínicos y con caducidad', () => {
    const m = new Memoria()
    marcarCierre(m, 1000)
    assert.equal(m.getItem(CLAVE_CIERRE), '1000', 'solo una marca de tiempo')
    assert.equal(tomarCierre(m, 5000), true)
    assert.equal(tomarCierre(m, 5000), false, 'se consume')
    marcarCierre(m, 1000)
    assert.equal(tomarCierre(m, 1000 + 121000), false, 'caduca a los dos minutos')
    marcarCierre(m, 1000)
    quitarCierre(m)
    assert.equal(tomarCierre(m, 1001), false)
    assert.equal(tomarCierre(new Rota(), 1), false)
})

test('sin rebote entre pantallas', () => {
    const m = new Memoria()
    assert.equal(debeRedirigir(m, 1000), true)
    assert.equal(debeRedirigir(m, 5000), false, 'si se volvió en menos de 15 s no se redirige otra vez')
    assert.equal(debeRedirigir(m, 20000), true)
    limpiarRedireccion(m)
    assert.equal(debeRedirigir(m, 20001), true)
    assert.equal(debeRedirigir(new Rota(), 1), true)
})

test('resumen de cierre con lo que quedó', () => {
    const r = resumenCierre({ reason: 'x', objective: 'y', diagnoses: [{}], plan: 'z', prescriptions: [{}, {}], orders: [], vaccines: [{}], surgical_note: null })
    assert.equal(r.texto, 'Nota completa · Receta con 2 medicamentos · 1 vacuna')
    assert.equal(r.conReceta, true)
    const s = resumenCierre({ reason: 'x', prescriptions: [] })
    assert.equal(s.texto, 'Nota con 1 de 4 apartados esenciales')
    assert.deepEqual(s.faltan, ['Exploración física', 'Diagnóstico', 'Plan'])
    assert.equal(resumenCierre({ specialty_code: 'questionnaires' }).texto, 'Cuestionario guardado')
})

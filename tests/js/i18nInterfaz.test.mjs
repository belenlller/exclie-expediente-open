// Módulo de ejecución del idioma de la interfaz (resources/js/i18n/interfaz/index.js).
// Correr con: node --test tests/js/i18nInterfaz.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import { computed, ref, toDisplayString } from 'vue'
import {
    __exArea, __exT, __reiniciar, agregarDiccionario, conTextos, esperarTextos, fijarIdioma, idiomaActual,
    registrarCargadores, tr, trIdioma,
} from '../../resources/js/i18n/interfaz/index.js'
import { tr as trConfig } from '../../resources/js/i18n/config.js'

// Valores de todo tipo, para comparar contra lo que haría el código original.
const VALORES = [null, undefined, 0, -1.5, NaN, true, false, '', ' x ', 'Ana', [], [1, 'a'], {}, { a: 1, b: [2] },
    ref(3), ref({ z: 1 }), new Date(0), 10n]
const TEXTOS = ['Guardar', ' Guardar ', '  Nuevo   paciente  ', 'Edad: ', '{0} años', 'Usa {llaves} y {0}', '¿Eliminar?',
    'a\nb', '', '   ']

test('en español __exT devuelve el texto tal cual (texto y atributo estático)', () => {
    __reiniciar()
    for (const t of TEXTOS) assert.equal(__exT(t), t)
})

test('en español una corrida con {{ }} da lo mismo que la plantilla original (toDisplayString)', () => {
    __reiniciar()
    for (const a of VALORES) {
        for (const b of VALORES) {
            const partes = [' Paciente ', ' de ', '.']
            const esperado = partes[0] + toDisplayString(a) + partes[1] + toDisplayString(b) + partes[2]
            assert.equal(__exT(partes, [a, b]), esperado)
        }
    }
})

test('en español __exT`…` y tr`…` dan lo mismo que la plantilla de JavaScript', () => {
    __reiniciar()
    for (const a of VALORES) {
        if (typeof a === 'bigint') continue
        assert.equal(__exT`Hay ${a} expedientes`, `Hay ${a} expedientes`)
        assert.equal(tr`${a} resultados ${a}`, `${a} resultados ${a}`)
    }
})

test('en español tr devuelve lo mismo que recibió, también si no es texto', () => {
    __reiniciar()
    for (const t of TEXTOS) assert.equal(tr(t), t)
    for (const v of [null, undefined, 3, ['a'], { a: 1 }]) assert.equal(tr(v), v)
    assert.equal(tr('Paciente {0} de {1}', [2, 9]), 'Paciente 2 de 9')
    assert.equal(trConfig('Pacientes', 'es'), 'Pacientes')
})

test('en español fijarIdioma no espera ni descarga nada', () => {
    __reiniciar()
    let llamadas = 0
    registrarCargadores({ './diccionarios/ja/comun.js': () => { llamadas++; return Promise.resolve({ default: {} }) } })
    assert.equal(fijarIdioma('es'), null)
    assert.equal(fijarIdioma(undefined), null)
    assert.equal(fijarIdioma('de'), null, 'un idioma desconocido cae a español')
    __exArea('layouts')
    assert.equal(llamadas, 0)
    assert.equal(idiomaActual(), 'es')
})

test('en español conTextos devuelve la misma promesa (sin esperas nuevas)', () => {
    __reiniciar()
    const p = Promise.resolve('pagina')
    assert.equal(conTextos(p), p)
})

test('en japonés traduce lo que tiene llave y deja el español en lo demás, sin llaves crudas', () => {
    __reiniciar()
    fijarIdioma('ja')
    agregarDiccionario('ja', {
        'Guardar': '保存',
        'Nuevo paciente': '新規患者',
        'Paciente {0} de {1}': '{1}人中{0}人目',
        '{0} años': '{0}歳',
        'Con hueco de más {0}': '{0}と{3}',
    })
    assert.equal(__exT('Guardar'), '保存')
    assert.equal(__exT(' Guardar '), ' 保存 ', 'conserva los espacios de los extremos')
    assert.equal(__exT('  Nuevo   paciente  '), ' 新規患者 '.replace(/^ /, '  ').replace(/ $/, '  '))
    assert.equal(__exT('Cancelar'), 'Cancelar', 'sin traducción queda en español')
    assert.equal(__exT(['Paciente ', ' de ', ''], [2, 9]), '9人中2人目', 'reordena los huecos')
    assert.equal(__exT`${35} años`, '35歳')
    assert.equal(tr`${35} años`, '35歳')
    assert.equal(tr('Paciente {0} de {1}', [1, 4]), '4人中1人目')
    assert.equal(__exT(['Con hueco de más ', ''], ['x']), 'xと', 'un hueco sin valor no deja «{3}» en pantalla')
    assert.equal(__exT(['Sin llave ', ''], [null]), 'Sin llave ', 'sin traducción, igual que la plantilla')
    assert.equal(trIdioma('Guardar', 'ja'), '保存')
    assert.equal(trConfig('Guardar', 'ja'), '保存')
    assert.equal(trConfig('Guardar', 'en'), 'Guardar', 'en inglés sin diccionario queda en español')
})

test('un computed que usa tr se vuelve a calcular cuando llega el diccionario', () => {
    __reiniciar()
    fijarIdioma('ja')
    const titulo = computed(() => tr('Pacientes'))
    assert.equal(titulo.value, 'Pacientes')
    agregarDiccionario('ja', { Pacientes: '患者' })
    assert.equal(titulo.value, '患者')
})

test('las áreas se descargan solo fuera del español, una vez, y conTextos espera por ellas', async () => {
    __reiniciar()
    const pedidas = []
    const cargador = (area, dic) => () => { pedidas.push(area); return Promise.resolve({ default: dic }) }
    registrarCargadores({
        './diccionarios/ja/comun.js': cargador('comun', { Cerrar: '閉じる' }),
        './diccionarios/ja/pages-patients.js': cargador('pages-patients', { 'Nuevo paciente': '新規患者' }),
    })
    __exArea('pages-patients')
    assert.deepEqual(pedidas, [], 'en español no se pide nada')
    const espera = fijarIdioma('ja')
    assert.ok(espera instanceof Promise)
    await espera
    assert.deepEqual(pedidas.sort(), ['comun', 'pages-patients'])
    assert.equal(__exT('Nuevo paciente'), '新規患者')
    // Un área nueva (otra página) se pide al registrarse y conTextos espera por ella.
    registrarCargadores({
        './diccionarios/ja/comun.js': cargador('comun', {}),
        './diccionarios/ja/layouts.js': cargador('layouts', { 'Abrir menú': 'メニューを開く' }),
    })
    const pagina = conTextos(Promise.resolve().then(() => { __exArea('layouts'); return 'pagina' }))
    assert.equal(await pagina, 'pagina')
    assert.equal(__exT('Abrir menú'), 'メニューを開く')
    __exArea('layouts')
    assert.equal(pedidas.filter((a) => a === 'layouts').length, 1, 'no se pide dos veces')
})

test('si un diccionario no llega, la pantalla sale en español (no se queda esperando)', async () => {
    __reiniciar()
    registrarCargadores({
        './diccionarios/ja/comun.js': () => Promise.reject(new Error('sin red')),
        './diccionarios/ja/layouts.js': () => new Promise(() => {}),
    })
    __exArea('layouts')
    fijarIdioma('ja')
    const inicio = Date.now()
    await esperarTextos(50)
    assert.ok(Date.now() - inicio < 1000)
    assert.equal(__exT('Cerrar'), 'Cerrar')
})

// Regla de espacios: la traducción conserva los espacios de los extremos del original, salvo en
// japonés junto a la puntuación de ancho completo. En español no se toca nada.
test('espacios: en japonés no queda espacio junto a （、。」 y el resto de los extremos se conserva', () => {
    __reiniciar()
    fijarIdioma('ja')
    agregarDiccionario('ja', {
        '(error {0})': '（エラー{0}）',
        'De los {0} pacientes nuevos,': '新患{0}人のうち、',
        'Guardar': '保存',
        'Nombre:': '名前：',
        'Total {0} de {1}': '利用日数 {0} / {1}日',
        'Abre «{0}»': '「{0}」を開く',
        'consultas': '件の診察',
        'pacientes en seguimiento': '人の患者を経過観察中',
        'Asunto': '件名',
        'Figura': '人体図',
        'Conteo': '件数',
        'años': '歳',
    })
    assert.equal(tr` (error ${500})`, '（エラー500）', 'sin espacio antes de （')
    assert.equal(tr`De los ${5} pacientes nuevos, `, '新患5人のうち、', 'sin espacio después de 、')
    assert.equal(__exT(' Guardar '), ' 保存 ', 'junto a letras, los espacios se conservan (separan de un icono)')
    assert.equal(__exT('\n    Nombre:\n  '), '\n    名前：', 'después de ： no; antes, sí')
    assert.equal(__exT([' Total ', ' de ', ' '], [3, 30]), ' 利用日数 3 / 30日 ', 'los espacios de adentro son del traductor')
    assert.equal(__exT([' Abre «', '» '], ['x']), '「x」を開く ', 'empieza con 「: sin el espacio del principio')
    assert.equal(__exT(' consultas '), '件の診察 ', 'un contador se pega al número de antes')
    assert.equal(__exT(' pacientes en seguimiento'), '人の患者を経過観察中')
    assert.equal(__exT(' Asunto'), ' 件名', '件名 no es contador')
    assert.equal(__exT(' Figura'), ' 人体図', '人体図 tampoco')
    assert.equal(__exT(' Conteo'), ' 件数', '件数 tampoco')
    assert.equal(35 + tr(' años'), '35歳', 'la edad: «35 歳» → «35歳»')
    fijarIdioma('en')
    agregarDiccionario('en', { '(error {0})': '(error {0})' })
    assert.equal(tr` (error ${500})`, ' (error 500)', 'en inglés se conservan')
    fijarIdioma('es')
    assert.equal(tr` (error ${500})`, ' (error 500)', 'en español, idéntico')
    __reiniciar()
})

// La primera pantalla tras iniciar sesión salía medio en español.
test('lo calculado en español se vuelve a calcular al pasar a otro idioma (sin recargar)', () => {
    __reiniciar()
    const plantilla = computed(() => __exT('Agendar cita'))
    const corrida = computed(() => __exT([' Hoy ', ' citas '], [2]))
    const script = computed(() => tr('Nuevo paciente'))
    assert.equal(plantilla.value, 'Agendar cita')
    assert.equal(corrida.value, ' Hoy 2 citas ')
    assert.equal(script.value, 'Nuevo paciente')
    fijarIdioma('ja')
    agregarDiccionario('ja', { 'Agendar cita': '予約を登録', 'Hoy {0} citas': '本日{0}件', 'Nuevo paciente': '新規患者' })
    assert.equal(plantilla.value, '予約を登録')
    assert.equal(corrida.value, ' 本日2件 ')
    assert.equal(script.value, '新規患者')
    // Y de regreso a español, lo mismo que antes.
    fijarIdioma('es')
    assert.equal(plantilla.value, 'Agendar cita')
    assert.equal(script.value, 'Nuevo paciente')
})

test('en español la suscripción no provoca repintados ni cambia el texto', () => {
    __reiniciar()
    let calculos = 0
    const plantilla = computed(() => { calculos++; return __exT(' Guardar ') })
    assert.equal(plantilla.value, ' Guardar ')
    fijarIdioma('es')
    fijarIdioma(undefined)
    assert.equal(plantilla.value, ' Guardar ')
    assert.equal(calculos, 1, 'quedarse en español no recalcula nada')
})

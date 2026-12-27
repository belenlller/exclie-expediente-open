// Notación del japonés en los diccionarios (tools/i18n/notacion-ja.mjs) y su revisión en tools/i18n/revisar.mjs.
// Correr con: node --test tests/js/i18nNotacion.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { normalizarNotacion, normalizarFuente } from '../../tools/i18n/notacion-ja.mjs'
import { revisar, AVISO_JA } from '../../tools/i18n/revisar.mjs'

test('notación: lo que corrige', () => {
    assert.equal(normalizarNotacion('患者を検索...'), '患者を検索…')
    assert.equal(normalizarNotacion('安静時VAS（0-10）'), '安静時VAS（0〜10）')
    assert.equal(normalizarNotacion('正常 18.5–24.9'), '正常 18.5〜24.9')
    assert.equal(normalizarNotacion('正常 {0}–{1}・要観察 {2}–{3}'), '正常 {0}〜{1}・要観察 {2}〜{3}')
    assert.equal(normalizarNotacion('開始：{0} - {1}'), '開始：{0}〜{1}')
    assert.equal(normalizarNotacion('A1) 受診の背景'), 'A1）受診の背景')
    assert.equal(normalizarNotacion('患者 (任意)'), '患者（任意）')
    assert.equal(normalizarNotacion('確認: 完了'), '確認：完了')
    assert.equal(normalizarNotacion('本当ですか?'), '本当ですか？')
    assert.equal(normalizarNotacion('かんたん — 4x4（8ペア）'), 'かんたん：4×4（8ペア）')
    assert.equal(normalizarNotacion('件数、 3人'), '件数、3人')
})

test('notación: lo que no toca', () => {
    for (const t of [
        'Patients',                     // sin japonés
        '「(Renovación)」',              // sin kana ni kanji
        '090-1234-5678',                // teléfono
        '例：090-1234-5678',
        '例：100-0001',                  // código postal
        '2024-03-15に作成',              // fecha
        'ICD-10・ICD-11',               // siglas
        '千代田1-1',                     // número de domicilio
        '山田 花子',                     // espacio entre apellido y nombre
        '午前8:00に戻ります',            // hora
        '「diagnóstico:」と言ってください', // lo que se dicta va tal cual
        '{0}件の診察',                   // huecos
        '目標 mL/日',                    // unidad latina junto a japonés
        '身長（cm）',
    ]) assert.equal(normalizarNotacion(t), t, t)
})

test('notación: reescribe solo el valor del renglón, nunca la llave', () => {
    const fuente = `${AVISO_JA}\nexport default {\n    'Buscar...': '検索...',\n    'A1) Contexto': 'A1) 受診の背景', // nota\n    "15/03 o 'hoy'": '例：今日',\n};\n`
    const { fuente: nueva, cambios } = normalizarFuente(fuente)
    assert.equal(cambios.length, 2)
    assert.match(nueva, /'Buscar\.\.\.': '検索…',/)
    assert.match(nueva, /'A1\) Contexto': 'A1）受診の背景', \/\/ nota/)
    assert.match(nueva, /"15\/03 o 'hoy'": '例：今日',/)
})

test('revisar: error si un valor japonés no está normalizado', async () => {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'exclie-notacion-'))
    try {
        fs.mkdirSync(path.join(dir, 'ja'))
        fs.writeFileSync(path.join(dir, 'ja', 'comun.js'), `${AVISO_JA}\nexport default {\n    'Nuevo paciente': '新規患者...',\n};\n`)
        const { errores } = await revisar({ dir })
        assert.ok(errores.some((e) => /«Nuevo paciente» tiene notación sin normalizar: «新規患者\.\.\.» → «新規患者…»/.test(e)), errores.join('\n'))
    } finally {
        fs.rmSync(dir, { recursive: true, force: true })
    }
})

test('los diccionarios de japonés del repositorio ya están normalizados', () => {
    const dir = path.resolve('resources/js/i18n/interfaz/diccionarios/ja')
    for (const f of fs.readdirSync(dir).filter((x) => x.endsWith('.js'))) {
        const { cambios } = normalizarFuente(fs.readFileSync(path.join(dir, f), 'utf8'))
        assert.deepEqual(cambios, [], `${f}: ${cambios.map((c) => c.antes).join(' | ')}`)
    }
})

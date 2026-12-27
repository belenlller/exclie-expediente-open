// Diccionarios de la interfaz contra el código de hoy (tools/i18n/revisar.mjs).
// Correr con: node --test tests/js/i18nDiccionarios.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { revisar, AVISO_JA } from '../../tools/i18n/revisar.mjs'

test('los diccionarios reales no tienen errores', async (t) => {
    const { errores, avisos } = await revisar()
    t.diagnostic(`avisos (no rompen): ${avisos.length}`)
    assert.deepEqual(errores, [])
})

test('la revisión detecta llaves muertas, huecos distintos, traducciones en conflicto y japonés sin aviso de borrador', async () => {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'exclie-dic-'))
    try {
        fs.mkdirSync(path.join(dir, 'ja'))
        fs.mkdirSync(path.join(dir, 'en'))
        fs.writeFileSync(path.join(dir, 'ja', 'comun.js'), `// sin el aviso\nexport default {
    'Esta frase no existe en ningún archivo': 'x',
    'Nuevo paciente': '新規患者',
    '{0} años': '歳',
    'Cerrar': '',
};\n`)
        fs.writeFileSync(path.join(dir, 'ja', 'components-layout.js'), `${AVISO_JA}\nexport default {
    'Nuevo paciente': '新しい患者',
    'Pacientes': '患者',
};\n`)
        fs.writeFileSync(path.join(dir, 'en', 'comun.js'), `export default {
    '{0} años': '{0} years {1}',
};\n`)
        const { errores } = await revisar({ dir })
        const hay = (re) => assert.ok(errores.some((e) => re.test(e)), `falta un error que diga ${re}:\n${errores.join('\n')}`)
        hay(/ja\/comun\.js: la primera línea debe ser «\/\/ 日本語はAI翻訳で/)
        hay(/«Esta frase no existe en ningún archivo» ya no existe en el código/)
        hay(/ja\/comun\.js: «\{0\} años» lleva los huecos \[\{0\}\] y su traducción \[\]/)
        hay(/en\/comun\.js: «\{0\} años» lleva los huecos \[\{0\}\] y su traducción \[\{0\},\{1\}\]/)
        hay(/«Cerrar» tiene la traducción vacía/)
        hay(/«Nuevo paciente» tiene dos traducciones en «ja»/)
        hay(/components-layout\.js: «Pacientes» no se usa en el área «components-layout»|components-layout\.js: «Pacientes» también se muestra fuera/)
    } finally {
        fs.rmSync(dir, { recursive: true, force: true })
    }
})

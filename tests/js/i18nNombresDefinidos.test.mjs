// Las plantillas que llaman a mano a tr(), trEn() o trPlural() deben importarlas en su <script setup>: si no, Vue las
// busca en el componente (_ctx.tr) y la pantalla truena al pintarse, en cualquier idioma. La compilación no lo avisa.
import test from 'node:test'
import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { compileScript, parse } from '@vue/compiler-sfc'

test('ninguna plantilla usa tr, trEn ni trPlural sin importarlas', () => {
    const archivos = readdirSync('resources/js', { recursive: true }).filter((f) => f.endsWith('.vue')).map((f) => `resources/js/${f}`)
    assert.ok(archivos.length > 200)
    const malos = archivos.filter((archivo) => {
        const { descriptor } = parse(readFileSync(archivo, 'utf8'), { filename: archivo })
        if (!descriptor.scriptSetup) return false
        const { content } = compileScript(descriptor, { id: 'x', inlineTemplate: true })
        return /_ctx\.(tr|trEn|trPlural)\b/.test(content)
    })
    assert.deepEqual(malos, [])
})

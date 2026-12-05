// Filtros locales sin acentos. Correr con: node --test tests/js/searchText.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import { matchesSearch, normalizeSearchText } from '../../resources/js/Utils/searchText.js'

test('normaliza acentos, mayúsculas y espacios', () => {
    assert.equal(normalizeSearchText('  José MARÍA Núñez '), 'jose maria nunez')
    assert.equal(normalizeSearchText(null), '')
    assert.equal(normalizeSearchText(42), '42')
})

test('«jose» encuentra «José» y al revés', () => {
    assert.ok(matchesSearch('jose', 'José Pérez'))
    assert.ok(matchesSearch('JOSÉ', 'jose perez'))
    assert.ok(matchesSearch('gomez', 'Ana Gómez'))
})

test('varias palabras: cada una en algún campo', () => {
    assert.ok(matchesSearch('ana gomez', 'Ana María', 'Gómez'))
    assert.ok(!matchesSearch('ana lopez', 'Ana María', 'Gómez'))
})

test('término vacío o nulo deja pasar todo', () => {
    assert.ok(matchesSearch('', 'cualquier cosa'))
    assert.ok(matchesSearch(null, 'cualquier cosa'))
    assert.ok(matchesSearch('   ', undefined))
})

test('acepta arreglos de valores y valores vacíos', () => {
    assert.ok(matchesSearch('cedula', ['Dra. Ficticia', null, 'Cédula 123']))
    assert.ok(!matchesSearch('xyz', [null, undefined, '']))
})

test('números y booleanos de columnas también se buscan, como el filtro de Vuetify', () => {
    assert.ok(matchesSearch('1500', ['Dra. Ficticia', 1500, 3]))
    assert.ok(matchesSearch('true', [true]))
})

test('los filtros de administración buscan en todas las columnas de su tabla', async () => {
    const { readFileSync } = await import('node:fs')
    for (const file of ['Admin/AiCredits/Users.vue', 'Admin/InsuranceTemplates/Index.vue']) {
        const src = readFileSync(new URL(`../../resources/js/Pages/V2/${file}`, import.meta.url), 'utf8')
        assert.match(src, /const searchKeys = headers\.map\(h => h\.key\)\.filter\(k => k !== 'actions'\)/, file)
        assert.match(src, /matchesSearch\(search\.value, searchKeys\.map\(/, file)
    }
})

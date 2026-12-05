// Idioma de Vuetify. Correr con: node --test tests/js/vuetifyLocale.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { applyVuetifyLocale, languageFromPage, vuetifyLocaleFor } from '../../resources/js/i18n/vuetifyLocale.js'

const ALL = ['es', 'en', 'fr', 'ja', 'ko']

const fakeLocale = (current = 'en') => ({
    current: { value: current },
    messages: { value: Object.fromEntries(ALL.map((k) => [k, {}])) },
})

test('sin idioma o con uno desconocido, Vuetify queda en español', () => {
    assert.equal(vuetifyLocaleFor(undefined, ALL), 'es')
    assert.equal(vuetifyLocaleFor('', ALL), 'es')
    assert.equal(vuetifyLocaleFor('de', ALL), 'es')
})

test('sigue el idioma elegido por el usuario', () => {
    assert.equal(vuetifyLocaleFor('en', ALL), 'en')
    assert.equal(vuetifyLocaleFor('JA', ALL), 'ja')
    assert.equal(vuetifyLocaleFor('ko', ALL), 'ko')
})

test('si Vuetify no trae mensajes de ese idioma, cae a español', () => {
    assert.equal(vuetifyLocaleFor('fr', ['es', 'en']), 'es')
})

test('applyVuetifyLocale cambia el idioma actual de la instancia', () => {
    const loc = fakeLocale('en')
    assert.equal(applyVuetifyLocale(loc, undefined), 'es')
    assert.equal(loc.current.value, 'es')
    applyVuetifyLocale(loc, 'fr')
    assert.equal(loc.current.value, 'fr')
})

test('lee el idioma de las props compartidas de Inertia', () => {
    assert.equal(languageFromPage({ props: { locale: { language: 'ja' } } }), 'ja')
    assert.equal(languageFromPage(null), undefined)
})

test('app-v2.js usa las llaves de Vuetify 3 y no las de Vuetify 2', () => {
    const src = readFileSync(new URL('../../resources/js/app-v2.js', import.meta.url), 'utf8')
    assert.ok(!/defaultLocale\s*:/.test(src), 'defaultLocale es de Vuetify 2')
    assert.ok(!/fallbackLocale\s*:/.test(src), 'fallbackLocale es de Vuetify 2')
    assert.match(src, /locale:\s*\{\s*(\/\/.*\n\s*)*locale:\s*VUETIFY_DEFAULT_LOCALE/)
    assert.match(src, /fallback:\s*VUETIFY_DEFAULT_LOCALE/)
})

test('la versión instalada de Vuetify lee locale.locale y locale.fallback', () => {
    const adapter = readFileSync(new URL('../../node_modules/vuetify/lib/locale/adapters/vuetify.js', import.meta.url), 'utf8')
    assert.match(adapter, /options\?\.locale \?\? 'en'/)
    assert.match(adapter, /options\?\.fallback \?\? 'en'/)
})

// Idioma de las pantallas de acceso (resources/js/i18n/idiomaDeAcceso.js).
// Correr con: node --test tests/js/idiomaDeAcceso.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { RAIZ } from '../../tools/i18n/arnes.mjs'
import { ajustarIdiomaDeLaPagina, esPantallaDeAcceso, idiomaParaAcceso } from '../../resources/js/i18n/idiomaDeAcceso.js'

const entorno = (guardado = null, navegador = []) => {
    const e = { guardado, navegador, leer: () => e.guardado, guardar: (l) => { e.guardado = l } }
    return e
}
const acceso = (component = 'V2/Auth/Login', extra = {}) => ({ component, props: { auth: { user: null }, locale: { language: 'es', region: 'MX' }, ...extra } })

test('orden: idioma de la cuenta, el último usado, el del navegador; si no, el del servidor', () => {
    assert.equal(idiomaParaAcceso({ cuenta: 'ja', guardado: 'es', navegador: ['es-MX'] }), 'ja')
    assert.equal(idiomaParaAcceso({ guardado: 'ja', navegador: ['es-MX'] }), 'ja')
    assert.equal(idiomaParaAcceso({ guardado: 'es', navegador: ['ja-JP'] }), 'es', 'quien eligió español lo conserva')
    assert.equal(idiomaParaAcceso({ navegador: ['ja-JP', 'en'] }), 'ja')
    assert.equal(idiomaParaAcceso({ navegador: ['en-US', 'ja'] }), null, 'solo el primero del navegador')
    assert.equal(idiomaParaAcceso({ guardado: 'en', navegador: ['en-US'] }), null, 'inglés: sin pantallas de acceso, como antes')
})

test('México: un navegador en español o en inglés sin historial ve exactamente lo de antes', () => {
    for (const nav of [['es-MX'], ['en-US'], []]) {
        const p = acceso()
        assert.equal(ajustarIdiomaDeLaPagina(p, entorno(null, nav)), null)
        assert.equal(p.props.locale.language, 'es')
    }
})

test('con el navegador en japonés, la pantalla de acceso y el segundo paso salen en japonés', () => {
    for (const comp of ['V2/Auth/Login', 'V2/Auth/SegundoPaso', 'V2/Auth/ForgotPassword']) {
        const p = acceso(comp)
        assert.equal(ajustarIdiomaDeLaPagina(p, entorno(null, ['ja-JP'])), 'ja')
        assert.equal(p.props.locale.language, 'ja')
        assert.equal(p.props.locale.region, 'MX', 'la región no se toca')
    }
    const segundo = acceso('V2/Auth/SegundoPaso', { idioma_de_la_cuenta: 'ja' })
    assert.equal(ajustarIdiomaDeLaPagina(segundo, entorno('es', ['es-MX'])), 'ja', 'la cuenta manda')
})

test('con sesión se recuerda el idioma; otras páginas sin sesión no cambian', () => {
    const e = entorno()
    ajustarIdiomaDeLaPagina({ component: 'V2/Dashboard', props: { auth: { user: { id: 1 } }, locale: { language: 'ja' } } }, e)
    assert.equal(e.guardado, 'ja')
    ajustarIdiomaDeLaPagina({ component: 'V2/Dashboard', props: { auth: { user: { id: 2 } }, locale: { language: 'es' } } }, e)
    assert.equal(e.guardado, 'es')
    const publica = { component: 'Public/Questionnaire', props: { auth: { user: null }, locale: { language: 'es' } } }
    assert.equal(esPantallaDeAcceso(publica), false)
    assert.equal(ajustarIdiomaDeLaPagina(publica, entorno('ja', ['ja-JP'])), null)
})


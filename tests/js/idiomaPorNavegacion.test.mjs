// Idioma de la pestaña en cada navegación (resources/js/i18n/idiomaPorNavegacion.js). Correr con:
// node --test tests/js/idiomaPorNavegacion.test.mjs
// Tras iniciar sesión, la primera pantalla de un usuario en japonés
// salía con las frases de la plantilla en español hasta recargar, porque el idioma se fijaba después de pintarla.
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { computed } from 'vue'
import { seguirIdiomaEnNavegaciones } from '../../resources/js/i18n/idiomaPorNavegacion.js'
import {
    __exArea, __exT, __reiniciar, conTextos, fijarIdioma, registrarCargadores,
} from '../../resources/js/i18n/interfaz/index.js'

// Router de mentiras con el orden de Inertia 2 (Response.setPage): beforeUpdate → resolve → pintar → navigate.
function routerFalso() {
    const oyentes = {}
    return {
        on(evento, fn) { (oyentes[evento] ||= []).push(fn) },
        disparar(evento, page) { (oyentes[evento] || []).forEach((fn) => fn({ detail: { page } })) },
        oyentes,
    }
}

const paginaJa = { component: 'V2/Dashboard', props: { locale: { language: 'ja' } } }

test('el idioma se fija en beforeUpdate (antes de resolver) y también en navigate (botón atrás)', () => {
    const router = routerFalso()
    const vistos = []
    seguirIdiomaEnNavegaciones(router, (p) => vistos.push(p?.props?.locale?.language))
    assert.deepEqual(Object.keys(router.oyentes).sort(), ['beforeUpdate', 'navigate'])
    router.disparar('beforeUpdate', paginaJa)
    router.disparar('navigate', paginaJa)
    assert.deepEqual(vistos, ['ja', 'ja'])
})

test('inicio de sesión: la página nueva se resuelve con el idioma nuevo y se pinta ya traducida', async () => {
    __reiniciar()
    registrarCargadores({
        './diccionarios/ja/comun.js': () => Promise.resolve({ default: {} }),
        './diccionarios/ja/pages-dashboard.js': () => new Promise((r) => setTimeout(() => r({ default: { 'Agendar cita': '予約を登録' } }), 20)),
    })
    const router = routerFalso()
    seguirIdiomaEnNavegaciones(router, (p) => fijarIdioma(p?.props?.locale?.language))
    // La pantalla de acceso, en español.
    assert.equal(__exT('Agendar cita'), 'Agendar cita')
    // Inertia: beforeUpdate con la página del tablero y luego resolve (conTextos) de su componente.
    router.disparar('beforeUpdate', paginaJa)
    const modulo = await conTextos(Promise.resolve().then(() => { __exArea('pages-dashboard'); return 'Dashboard' }))
    assert.equal(modulo, 'Dashboard')
    // Lo primero que se pinta ya sale en japonés (antes salía «Agendar cita»).
    const boton = computed(() => __exT('Agendar cita'))
    assert.equal(boton.value, '予約を登録')
})

test('app-v2.js usa seguirIdiomaEnNavegaciones y ya no fija el idioma solo en navigate', () => {
    const fuente = readFileSync(new URL('../../resources/js/app-v2.js', import.meta.url), 'utf8')
    assert.match(fuente, /seguirIdiomaEnNavegaciones\(router,/)
    assert.doesNotMatch(fuente, /router\.on\('navigate'/)
})

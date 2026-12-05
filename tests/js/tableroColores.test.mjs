// Colores de la gráfica del tablero (GraficaConsultas.vue y su leyenda en Dashboard.vue): la barra de subsecuentes
// tiene que leerse como dato (3:1 o más contra el fondo, en claro y en oscuro), con otro tono que «Pacientes nuevos» y
// sin parecerse a la barra tenue del periodo en curso. Correr con: node --test tests/js/tableroColores.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import theme from '../../resources/js/plugins/vuetify/theme.js'

const leer = (ruta) => readFileSync(new URL(`../../${ruta}`, import.meta.url), 'utf8')
const grafica = leer('resources/js/Components/V2/Tablero/GraficaConsultas.vue')
const tablero = leer('resources/js/Pages/V2/Dashboard.vue')

const canales = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16))
const lineal = (c) => { const v = c / 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4 }
const luminancia = (hex) => { const [r, g, b] = canales(hex).map(lineal); return 0.2126 * r + 0.7152 * g + 0.0722 * b }
const contraste = (a, b) => { const [x, y] = [luminancia(a), luminancia(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05) }
const mezcla = (frente, fondo, alfa) => '#' + canales(frente)
    .map((c, i) => Math.round(c * alfa + canales(fondo)[i] * (1 - alfa)).toString(16).padStart(2, '0')).join('')

/** Alfa de on-surface-variant en la regla `selector { background: rgba(var(--v-theme-on-surface-variant), α) }`. */
function alfa(fuente, selector) {
    const re = new RegExp(`(?:^|\\n)${selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')} \\{\\s*background: rgba\\(var\\(--v-theme-on-surface-variant\\), ([0-9.]+)\\);`)
    const m = fuente.match(re)
    assert.ok(m, `falta la regla ${selector}`)
    return Number(m[1])
}

const casos = {
    light: { barra: alfa(grafica, '.s'), muestra: alfa(tablero, '.muestra-s') },
    dark: { barra: alfa(grafica, '.v-theme--dark .s'), muestra: alfa(tablero, '.v-theme--dark .muestra-s') },
}

for (const nombre of ['light', 'dark']) {
    const { colors } = theme.themes[nombre]
    const { barra, muestra } = casos[nombre]

    test(`${nombre}: subsecuentes se lee contra el fondo (3:1) y la leyenda usa el mismo tono`, () => {
        assert.equal(muestra, barra, 'la muestra de la leyenda y la barra son el mismo color')
        for (const fondo of [colors.surface, colors.background]) {
            const s = mezcla(colors['on-surface-variant'], fondo, barra)
            assert.ok(contraste(s, fondo) >= 3, `subsecuentes ${s} sobre ${fondo}: ${contraste(s, fondo).toFixed(2)}`)
        }
    })

    test(`${nombre}: subsecuentes se distingue de «Pacientes nuevos» y de la barra tenue`, () => {
        const fondo = colors.surface
        const s = mezcla(colors['on-surface-variant'], fondo, barra)
        // Otro tono (gris pizarra contra verde azulado) y además distinta luminosidad.
        assert.ok(contraste(s, colors.primary) >= 1.2, `contra nuevos: ${contraste(s, colors.primary).toFixed(2)}`)
        // La barra del periodo en curso va al 55 %: su parte de subsecuentes queda claramente más tenue que la llena.
        const tenue = mezcla(colors['on-surface-variant'], fondo, barra * 0.55)
        assert.ok(contraste(s, tenue) >= 1.5, `llena contra tenue: ${contraste(s, tenue).toFixed(2)}`)
    })
}

test('la barra de subsecuentes ya no usa primary-container (1.08:1 en claro) ni colores fijos', () => {
    assert.doesNotMatch(grafica, /\.s \{\s*background: rgb\(var\(--v-theme-primary-container\)\)/)
    assert.doesNotMatch(tablero, /\.muestra-s \{\s*background: rgb\(var\(--v-theme-primary-container\)\)/)
    assert.doesNotMatch(grafica.split('<style')[1], /#[0-9a-fA-F]{3,6}\b/)
    assert.match(grafica, /\.col\.parcial \.pila \{\s*opacity: 0\.55;/)
})

// Pruebas del tema sereno (28-nov-2026): contraste AA de los pares de color que usa Vuetify, textos del marco y, desde
// la revisión del mismo día, el comportamiento de la búsqueda y del menú del usuario (componentes montados en Node con
// un renderizador mínimo, sin navegador ni dependencias nuevas).
// Correr con: node --test tests/js/temaExclie.test.mjs
// Para comprobar que una prueba falla con una versión anterior de los archivos: EXCLIE_RAIZ_PRUEBA=<carpeta con esa
// versión de resources/> node --test tests/js/temaExclie.test.mjs (solo cambia de dónde se leen .vue y .css).
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { pathToFileURL } from 'node:url'
import { parse as parseSfc, compileScript } from '@vue/compiler-sfc'
import { createRenderer, defineComponent, h, nextTick, reactive, ref } from 'vue'
import theme from '../../resources/js/plugins/vuetify/theme.js'
import { tr } from '../../resources/js/i18n/config.js'
import portalEs from '../../resources/js/i18n/portal/es.js'
import { agregarDiccionario } from '../../resources/js/i18n/interfaz/index.js'
import { leerDiccionarios } from '../../resources/js/i18n/interfaz/compilar/diccionarios.js'

// Las frases de tr() viven en diccionarios por área que el navegador descarga solo fuera del español (i18n/interfaz);
// aquí se cargan todos para comprobar que las traducciones existen.
const { porIdioma } = await leerDiccionarios()
for (const [idioma, areas] of Object.entries(porIdioma)) {
    for (const diccionario of Object.values(areas)) agregarDiccionario(idioma, diccionario)
}

const RAIZ = process.env.EXCLIE_RAIZ_PRUEBA
    ? pathToFileURL(`${process.env.EXCLIE_RAIZ_PRUEBA.replace(/\/+$/, '')}/`)
    : new URL('../../', import.meta.url)
const leer = (ruta) => readFileSync(new URL(ruta, RAIZ), 'utf8')

// Contraste WCAG 2.x entre dos colores hexadecimales opacos.
const canales = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16))
const lineal = (c) => {
    const v = c / 255
    return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4
}
const luminancia = (hex) => {
    const [r, g, b] = canales(hex).map(lineal)
    return 0.2126 * r + 0.7152 * g + 0.0722 * b
}
const contraste = (a, b) => {
    const [x, y] = [luminancia(a), luminancia(b)].sort((p, q) => q - p)
    return (x + 0.05) / (y + 0.05)
}
// Color de primer plano mezclado con el fondo a cierta opacidad (como pinta Vuetify el texto y los fondos tonales).
const mezcla = (frente, fondo, alfa) => '#' + canales(frente)
    .map((c, i) => Math.round(c * alfa + canales(fondo)[i] * (1 - alfa)).toString(16).padStart(2, '0'))
    .join('')

const AA = 4.5

for (const nombre of ['light', 'dark']) {
    const { colors, variables } = theme.themes[nombre]

    test(`${nombre}: texto principal y secundario legibles sobre el fondo`, () => {
        const texto = mezcla(colors['on-surface'], colors.surface, variables['high-emphasis-opacity'])
        const secundario = mezcla(colors['on-surface'], colors.surface, variables['medium-emphasis-opacity'])
        assert.ok(contraste(texto, colors.surface) >= AA, `texto ${contraste(texto, colors.surface)}`)
        assert.ok(contraste(secundario, colors.surface) >= AA, `secundario ${contraste(secundario, colors.surface)}`)
        assert.ok(contraste(colors['on-surface-variant'], colors.surface) >= AA)
        assert.ok(contraste(colors['on-surface-variant'], colors['surface-variant']) >= AA)
        assert.ok(contraste(colors['on-background'], colors.background) >= AA)
    })

    for (const clave of ['primary', 'secondary', 'tertiary', 'info', 'success', 'warning', 'error']) {
        test(`${nombre}: ${clave} con su texto encima (botón lleno) y como texto sobre el fondo`, () => {
            assert.ok(contraste(colors[`on-${clave}`], colors[clave]) >= AA,
                `on-${clave} sobre ${clave}: ${contraste(colors[`on-${clave}`], colors[clave]).toFixed(2)}`)
            assert.ok(contraste(colors[clave], colors.surface) >= AA,
                `${clave} sobre surface: ${contraste(colors[clave], colors.surface).toFixed(2)}`)
        })

        test(`${nombre}: ${clave} como texto sobre su propio fondo tonal (chips, avisos, elemento activo)`, () => {
            const tonal = mezcla(colors[clave], colors.surface, variables['activated-opacity'])
            assert.ok(contraste(colors[clave], tonal) >= AA,
                `${clave} sobre su tono: ${contraste(colors[clave], tonal).toFixed(2)}`)
        })
    }

    test(`${nombre}: contenedores con su texto`, () => {
        assert.ok(contraste(colors['on-primary-container'], colors['primary-container']) >= AA)
        assert.ok(contraste(colors['on-error-container'], colors['error-container']) >= AA)
    })

    test(`${nombre}: el acento claro solo para trazos (contraste no textual de 3:1)`, () => {
        assert.ok(contraste(colors.accent, colors.surface) >= 3)
    })
}

test('claro: fondo blanco y un solo acento verde azulado (el tono fuerte de la muestra)', () => {
    const { colors } = theme.themes.light
    assert.equal(colors.background, '#FFFFFF')
    assert.equal(colors.surface, '#FFFFFF')
    assert.equal(colors.primary, '#087A70')
    assert.equal(colors.accent, '#0B8F83')
})

test('las pantallas de acceso conservan su tema propio', () => {
    assert.equal(theme.themes.exclieNight.dark, true)
    assert.equal(theme.themes.exclieNight.colors.primary, '#47C496')
})

test('textos nuevos de la barra superior y del menú tienen traducción', () => {
    assert.equal(tr('Buscar paciente por nombre, teléfono o CURP', 'es'), 'Buscar paciente por nombre, teléfono o CURP')
    assert.equal(tr('Buscar paciente por nombre, teléfono o CURP', 'en'), 'Search patient by name, phone or CURP')
    for (const idioma of ['en', 'fr', 'ja']) {
        for (const texto of ['Pacientes fijados', 'Créditos de IA', 'Modo oscuro', 'Fondo animado', 'Sala de juegos',
            'Soporte por WhatsApp', 'Cerrar sesión', 'Avisos', 'Buscar paciente por nombre, teléfono o CURP',
            'Menú de la cuenta', 'saldo negativo', 'saldo crítico']) {
            assert.notEqual(tr(texto, idioma), texto, `${texto} sin traducción en ${idioma}`)
        }
        // N-7: ninguna traducción del buscador promete la fecha de nacimiento.
        assert.doesNotMatch(tr('Buscar paciente por nombre, teléfono o CURP', idioma), /birth|naissance|生年月日/)
    }
})

test('el portal llama «establecimiento» al lugar de la consulta', () => {
    assert.equal(portalEs['cd.clinic'], 'Establecimiento')
})

// ─── Estilos globales (exclie-tema.css) leídos como texto: cada medición usa los valores que de verdad se publican ───

// Reglas hoja de un CSS (las de dentro de @media también), en orden: { selector, cuerpo, indice }.
function reglasCss(texto) {
    const limpio = texto.replace(/\/\*[\s\S]*?\*\//g, '')
    const reglas = []
    for (const m of limpio.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
        reglas.push({ selector: m[1].replace(/\s+/g, ' ').trim(), cuerpo: m[2], indice: reglas.length })
    }
    return reglas
}
const reglasTema = () => reglasCss(leer('resources/css/exclie-tema.css'))
const valor = (cuerpo, propiedad) => new RegExp(`${propiedad}\\s*:\\s*([^;]+);`).exec(cuerpo)?.[1].trim()
const fondos = (colors) => [['surface', colors.surface], ['surface-light', colors['surface-light']]]

test('B-2: interruptor apagado y encendido con 3:1 o más contra el fondo, en claro y en oscuro', () => {
    const reglas = reglasTema()
    const pista = reglas.find((r) => r.selector === '.v-switch .v-switch__track')
    assert.ok(pista, 'falta la regla de opacidad de la pista')
    const opacidad = Number(valor(pista.cuerpo, 'opacity'))
    const apagado = (r) => r.selector.includes(':not(.v-selection-control--dirty, .v-selection-control--error)')
    const pistaApagada = reglas.find((r) => apagado(r) && r.selector.endsWith('.v-switch__track'))
    const perillaApagada = reglas.find((r) => apagado(r) && r.selector.endsWith('.v-switch__thumb'))
    assert.ok(pistaApagada && perillaApagada, 'faltan las reglas del interruptor apagado')
    assert.equal(valor(pistaApagada.cuerpo, 'background-color'), 'rgb(var(--v-theme-on-surface-variant))')
    assert.equal(valor(perillaApagada.cuerpo, 'background-color'), 'rgb(var(--v-theme-surface))')
    assert.equal(valor(perillaApagada.cuerpo, 'box-shadow'), 'inset 0 0 0 2px rgb(var(--v-theme-on-surface-variant))')
    // La sombra de Vuetify (.v-switch:not(.v-switch--inset) .v-switch__thumb) tiene especificidad 0,3,0; el aro la
    // iguala (.v-switch.v-input ...) y va después, así que gana.
    assert.ok(perillaApagada.selector.startsWith('.v-switch.v-input '))
    // Deshabilitado (Vuetify le quita el color aunque esté encendido) también lleva pista gris y perilla con aro.
    for (const regla of [pistaApagada, perillaApagada]) {
        assert.ok(regla.selector.includes(', .v-selection-control--disabled)'), regla.selector)
    }

    for (const nombre of ['light', 'dark']) {
        const { colors } = theme.themes[nombre]
        for (const [nombreFondo, fondo] of fondos(colors)) {
            const dondeEs = `${nombre} sobre ${nombreFondo}`
            const pistaOff = mezcla(colors['on-surface-variant'], fondo, opacidad)
            assert.ok(contraste(pistaOff, fondo) >= 3, `pista apagada ${dondeEs}: ${contraste(pistaOff, fondo).toFixed(2)}`)
            assert.ok(contraste(colors['on-surface-variant'], fondo) >= 3, `aro de la perilla ${dondeEs}`)
            assert.ok(contraste(colors.surface, pistaOff) >= 3,
                `perilla contra la pista ${dondeEs}: ${contraste(colors.surface, pistaOff).toFixed(2)}`)
            // Encendido: pista y perilla toman el color del interruptor (primary por omisión, defaults.js).
            for (const clave of ['primary', 'secondary', 'success', 'warning', 'error', 'info']) {
                const pistaOn = mezcla(colors[clave], fondo, opacidad)
                assert.ok(contraste(pistaOn, fondo) >= 3,
                    `pista encendida ${clave} ${dondeEs}: ${contraste(pistaOn, fondo).toFixed(2)}`)
                assert.ok(contraste(colors[clave], fondo) >= 3, `perilla encendida ${clave} ${dondeEs}`)
            }
        }
    }
})

test('N-2: con el ratón encima, el foco y el error no pierden fuerza; el reposo no baja del de Vuetify', () => {
    const reglas = reglasTema()
    const hover = reglas.find((r) => r.selector === '.v-field:hover .v-field__outline')
    const foco = reglas.find((r) => r.selector.includes('.v-field.v-field--focused .v-field__outline'))
    assert.ok(hover && foco)
    assert.ok(foco.selector.includes('.v-input.v-input--error .v-field__outline'), 'el error también se reafirma')
    assert.ok(foco.indice > hover.indice, 'el foco y el error deben ir después del hover')
    assert.equal(Number(valor(foco.cuerpo, '--v-field-border-opacity')), 1)

    // Reposo: el de Vuetify 3.11.8 (VField.css) salvo que este archivo lo cambie, y nunca por debajo.
    const vuetify = reglasCss(readFileSync(new URL('node_modules/vuetify/lib/components/VField/VField.css',
        new URL('../../', import.meta.url)), 'utf8'))
    const reposoVuetify = Number(valor(vuetify.find((r) => r.selector === '.v-field__outline').cuerpo,
        '--v-field-border-opacity'))
    const propio = reglas.find((r) => r.selector === '.v-field__outline' && valor(r.cuerpo, '--v-field-border-opacity'))
    const reposo = propio ? Number(valor(propio.cuerpo, '--v-field-border-opacity')) : reposoVuetify
    assert.ok(reposo >= reposoVuetify, `reposo ${reposo} < Vuetify ${reposoVuetify}`)
    assert.ok(Number(valor(hover.cuerpo, '--v-field-border-opacity')) > reposo, 'el hover marca más que el reposo')
    for (const nombre of ['light', 'dark']) {
        const { colors } = theme.themes[nombre]
        const linea = mezcla(colors['on-surface'], colors.surface, reposo)
        const lineaVuetify = mezcla(colors['on-surface'], colors.surface, reposoVuetify)
        assert.ok(contraste(linea, colors.surface) >= contraste(lineaVuetify, colors.surface) - 1e-9, nombre)
    }
})

test('N-3: el elemento activo de la barra lateral da 4.5:1 sobre el fondo real de la barra', () => {
    const layout = leer('resources/js/Layouts/LayoutV2.vue')
    assert.match(layout, /\.nav-item\.v-list-item--active\s*\{\s*color:\s*rgb\(var\(--v-theme-on-primary-container\)\)\s*!important;/)
    for (const nombre of ['light', 'dark']) {
        const { colors, variables } = theme.themes[nombre]
        const texto = colors['on-primary-container']
        // Vuetify pinta el fondo activo con currentColor a --v-activated-opacity (multiplicador 1) encima de la barra.
        const fondoActivo = mezcla(texto, colors.sidebar, variables['activated-opacity'])
        assert.ok(contraste(texto, fondoActivo) >= AA, `${nombre}: ${contraste(texto, fondoActivo).toFixed(2)}`)
    }
})

test('N-4: con «reducir movimiento» siguen moviéndose los indicadores de carga que no son de Vuetify', () => {
    const css = leer('resources/css/exclie-tema.css').replace(/\/\*[\s\S]*?\*\//g, '')
    const bloque = /@media \(prefers-reduced-motion: reduce\)\s*\{([\s\S]*?)\n\}/.exec(css)?.[1]
    assert.ok(bloque, 'falta el bloque de movimiento reducido')
    const selectores = /([^{}]+)\{[^{}]*animation-iteration-count/.exec(bloque)[1].split(/,\s*\n/).map((s) => s.trim())
    assert.equal(selectores.length, 3, 'elemento, ::before y ::after')
    for (const selector of selectores) {
        for (const clase of ['.v-progress-circular *', '.v-progress-linear *', '.mdi-spin', '.spin', '.wave-bar',
            '.residente-mic-rec', '.panel-skeleton']) {
            assert.ok(selector.includes(clase), `${selector} no exceptúa ${clase}`)
        }
    }
})

// ─── Componentes del marco montados en Node ───────────────────────────────────────────────────────────────────
// Se compilan con @vue/compiler-sfc (ya instalado con vue) y se montan con un renderizador mínimo de Vue, sin DOM. Los
// componentes de Vuetify se sustituyen por cajas que pintan su título, subtítulo y ranuras; v-menu se comporta como
// el de Vuetify: el activador recibe aria-* y onClick/onKeydown, y el contenido solo existe con el menú abierto.

class Nodo {
    constructor(tag) {
        Object.assign(this, { tag, hijos: [], padre: null, props: {}, manejadores: {}, oyentes: {}, texto: '', style: {}, value: '' })
    }
    addEventListener(tipo, fn) { (this.oyentes[tipo] ||= []).push(fn) }
    removeEventListener(tipo, fn) { this.oyentes[tipo] = (this.oyentes[tipo] || []).filter((f) => f !== fn) }
    emitir(tipo, datos = {}) {
        const evento = {
            type: tipo, target: this, currentTarget: this, defaultPrevented: false, ...datos,
            preventDefault() { this.defaultPrevented = true }, stopPropagation() {}, stopImmediatePropagation() {},
        }
        const propios = [this.manejadores[tipo]].flat().filter(Boolean)
        for (const fn of [...propios, ...(this.oyentes[tipo] || [])]) fn(evento)
        return evento
    }
    focus() { globalThis.document.activeElement = this; this.emitir('focus') }
    blur() { if (globalThis.document.activeElement === this) globalThis.document.activeElement = null; this.emitir('blur') }
    select() {}
    get textoTotal() { return this.tag === '#texto' ? this.texto : this.hijos.map((n) => n.textoTotal).join(' ') }
    buscar(prueba) {
        if (prueba(this)) return this
        for (const hijo of this.hijos) { const x = hijo.buscar(prueba); if (x) return x }
        return null
    }
    ancestros() { const lista = []; for (let n = this.padre; n; n = n.padre) lista.push(n); return lista }
}

const nodoTexto = (t) => Object.assign(new Nodo('#texto'), { texto: t })
const renderizador = createRenderer({
    createElement: (tag) => new Nodo(tag),
    createText: nodoTexto,
    createComment: () => new Nodo('#comentario'),
    setText: (n, t) => { n.texto = t },
    setElementText: (n, t) => { n.hijos = t ? [Object.assign(nodoTexto(t), { padre: n })] : [] },
    insert: (hijo, padre, ancla) => {
        if (hijo.padre) hijo.padre.hijos.splice(hijo.padre.hijos.indexOf(hijo), 1)
        const i = ancla ? padre.hijos.indexOf(ancla) : -1
        if (i >= 0) padre.hijos.splice(i, 0, hijo); else padre.hijos.push(hijo)
        hijo.padre = padre
    },
    remove: (hijo) => { if (hijo.padre) { hijo.padre.hijos.splice(hijo.padre.hijos.indexOf(hijo), 1); hijo.padre = null } },
    parentNode: (n) => n.padre,
    nextSibling: (n) => (n.padre ? n.padre.hijos[n.padre.hijos.indexOf(n) + 1] ?? null : null),
    patchProp: (el, clave, _antes, ahora) => {
        if (/^on[A-Z]/.test(clave)) el.manejadores[clave.slice(2).toLowerCase()] = ahora
        else if (clave === 'value') el.value = ahora ?? ''
        else if (ahora === undefined || ahora === null) delete el.props[clave]
        else el.props[clave] = ahora
    },
})

const Caja = (nombre) => defineComponent({
    name: nombre,
    inheritAttrs: false,
    props: { title: null, subtitle: null, modelValue: { type: null, default: undefined }, label: null, id: null },
    setup(props, { slots, attrs }) {
        return () => h('div', {
            ...attrs, id: props.id, 'data-c': nombre, 'data-model-value': props.modelValue, 'data-label': props.label,
        }, [
            slots.prepend?.(),
            props.title != null ? h('span', { 'data-parte': 'titulo' }, String(props.title)) : null,
            props.subtitle != null ? h('span', { 'data-parte': 'subtitulo' }, String(props.subtitle)) : null,
            slots.default?.(),
            slots.append?.(),
        ])
    },
})

const MenuFalso = defineComponent({
    name: 'v-menu',
    props: { modelValue: Boolean },
    emits: ['update:modelValue'],
    setup(props, { slots, emit }) {
        return () => {
            const activador = {
                'aria-haspopup': 'menu', 'aria-expanded': String(props.modelValue),
                'aria-controls': 'v-menu-falso', 'aria-owns': 'v-menu-falso',
                onClick: () => emit('update:modelValue', !props.modelValue),
                onKeydown: (e) => { if (['ArrowDown', 'ArrowUp'].includes(e.key)) emit('update:modelValue', true) },
            }
            return h('div', { 'data-c': 'v-menu' }, [
                slots.activator?.({ props: activador }),
                props.modelValue ? h('div', { 'data-c': 'v-menu-contenido' }, slots.default?.()) : null,
            ])
        }
    },
})

const COMPONENTES_VUETIFY = ['v-btn', 'v-icon', 'v-card', 'v-list', 'v-list-item', 'v-list-item-title',
    'v-list-item-subtitle', 'v-avatar', 'v-divider', 'v-progress-circular', 'v-badge', 'v-chip', 'v-expand-transition']

// Módulos que el componente importa: falsos que leen de globalThis.__marco lo que prepara cada prueba.
const MODULOS_FALSOS = {
    '@inertiajs/vue3': 'export const usePage = () => globalThis.__marco.page; export const router = globalThis.__marco.router;',
    axios: 'export default { get: (...a) => globalThis.__marco.get(...a) };',
    '@/composables/useLocale': 'export const useLocale = () => ({ tr: (t) => t, syncLanguage() {} });',
    '@/composables/useAppConfig': 'export const useAppConfig = () => globalThis.__marco.appConfig;',
    '@/composables/useBackgroundAnimation': 'export const useBackgroundAnimation = () => globalThis.__marco.fondo;',
}
const comoModulo = (codigo) => `data:text/javascript,${encodeURIComponent(codigo)}`
const URL_VUE = import.meta.resolve('vue')
const compilados = new Map()

async function cargarComponente(ruta) {
    if (!compilados.has(ruta)) {
        const { descriptor } = parseSfc(leer(ruta), { filename: ruta })
        const { content } = compileScript(descriptor, { id: 'prueba', inlineTemplate: true })
        const codigo = content.replace(/from\s+(['"])([^'"]+)\1/g, (_todo, _q, origen) => {
            if (origen === 'vue') return `from '${URL_VUE}'`
            if (MODULOS_FALSOS[origen]) return `from '${comoModulo(MODULOS_FALSOS[origen])}'`
            throw new Error(`${ruta} importa ${origen} y la prueba no tiene un falso para él`)
        })
        compilados.set(ruta, import(comoModulo(codigo)).then((m) => m.default))
    }
    return compilados.get(ruta)
}

const vaciar = async () => { for (let i = 0; i < 6; i++) { await Promise.resolve(); await nextTick() } }

async function montar(ruta, { url = '/v2/dashboard', props = {}, paginaProps = {} } = {}) {
    const llamadas = []
    globalThis.document = { activeElement: null, querySelector: () => null, addEventListener() {}, removeEventListener() {} }
    globalThis.window = { location: { origin: 'http://localhost' }, addEventListener() {}, removeEventListener() {},
        matchMedia: () => ({ matches: false }), dispatchEvent() {} }
    globalThis.__marco = {
        page: reactive({ url, props: { auth: { user: { name: 'Usuaria Ficticia', email: 'ficticia@example.test', roles: ['Médico'] } }, ...paginaProps } }),
        router: { visit: (destino) => llamadas.push({ visita: destino }), post() {}, patch() {} },
        get: (direccion, config) => new Promise((resolver, rechazar) => {
            llamadas.push({ direccion, query: config?.params?.query, resolver, rechazar })
        }),
        appConfig: { toggleTheme() {}, isDark: ref(false) },
        fondo: { activeAnimation: ref('off'), setAnimation() {} },
    }
    const Componente = await cargarComponente(ruta)
    const estado = reactive({ ...props })
    const app = renderizador.createApp({ render: () => h(Componente, { ...estado }) })
    for (const nombre of COMPONENTES_VUETIFY) app.component(nombre, Caja(nombre))
    app.component('v-menu', MenuFalso)
    app.config.warnHandler = () => {}
    const raiz = new Nodo('raiz')
    app.mount(raiz)
    await vaciar()
    return {
        raiz, estado, llamadas, app,
        texto: () => raiz.textoTotal.replace(/\s+/g, ' '),
        buscar: (prueba) => raiz.buscar(prueba),
        porDato: (dato) => raiz.buscar((n) => n.props['data-test'] === dato),
        porTitulo: (titulo) => raiz.buscar((n) => n.props['data-parte'] === 'titulo' && n.textoTotal === titulo)?.padre,
    }
}

const BUSQUEDA = 'resources/js/Components/V2/Layout/BusquedaPacientes.vue'
const MENU = 'resources/js/Components/V2/Layout/NavUserMenu.vue'

async function escribir(m, texto) {
    const campo = m.buscar((n) => n.tag === 'input')
    campo.focus()
    campo.value = texto
    campo.emitir('input')
    await vaciar()
}

test('B-1: con el término de la URL, clic o flecha abajo no dicen «Sin resultados» ni ofrecen el alta', async (t) => {
    const m = await montar(BUSQUEDA, { url: '/v2/patients?search=ma' })
    t.after(() => m.app.unmount())
    const campo = m.buscar((n) => n.tag === 'input')
    assert.equal(campo.value, 'ma', 'la barra refleja el término de la URL')
    campo.focus()
    m.porDato('patient-search-input').emitir('click')
    await vaciar()
    m.porDato('patient-search-input').emitir('keydown', { key: 'ArrowDown' })
    await vaciar()
    assert.doesNotMatch(m.texto(), /Sin resultados/)
    assert.doesNotMatch(m.texto(), /Registrar nuevo paciente/)
})

test('B-1: «Sin resultados» y el alta solo cuando la búsqueda de ese término exacto devolvió cero', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] })
    const m = await montar(BUSQUEDA)
    t.after(() => m.app.unmount())
    await escribir(m, 'zq')
    assert.match(m.texto(), /Buscando\.\.\./)
    assert.doesNotMatch(m.texto(), /Sin resultados|Registrar nuevo paciente/)
    t.mock.timers.tick(300)
    await vaciar()
    assert.equal(m.llamadas.length, 1)
    assert.equal(m.llamadas[0].direccion, '/api/patients/search')
    assert.equal(m.llamadas[0].query, 'zq')
    assert.doesNotMatch(m.texto(), /Sin resultados/, 'mientras no contesta el servidor')
    m.llamadas[0].resolver({ data: [] })
    await vaciar()
    assert.match(m.texto(), /Sin resultados/)
    assert.match(m.texto(), /Registrar nuevo paciente/)
})

test('B-1: si la búsqueda falla, no dice «Sin resultados» ni ofrece el alta', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] })
    const m = await montar(BUSQUEDA)
    t.after(() => m.app.unmount())
    await escribir(m, 'zq')
    t.mock.timers.tick(300)
    await vaciar()
    m.llamadas[0].rechazar(new Error('sin red'))
    await vaciar()
    assert.doesNotMatch(m.texto(), /Sin resultados|Registrar nuevo paciente/)
    assert.match(m.texto(), /Ver todos los resultados/, 'queda la búsqueda completa en la lista')
})

test('B-1: la respuesta de un término anterior no cuenta como búsqueda del término nuevo', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] })
    const m = await montar(BUSQUEDA)
    t.after(() => m.app.unmount())
    await escribir(m, 'ma')
    t.mock.timers.tick(300)
    await escribir(m, 'mar')
    t.mock.timers.tick(300)
    await vaciar()
    assert.equal(m.llamadas.length, 2)
    m.llamadas[0].resolver({ data: [] })
    await vaciar()
    assert.doesNotMatch(m.texto(), /Sin resultados|Registrar nuevo paciente/)
    m.llamadas[1].resolver({ data: [{ id: 7, name: 'Paciente Ficticio Uno', first_name: 'Paciente', age: 40 }] })
    await vaciar()
    assert.match(m.texto(), /Paciente Ficticio Uno/)
    assert.doesNotMatch(m.texto(), /Sin resultados/)
})

test('N-6 y N-7: el campo que recibe el foco es un combobox con sus atributos y su texto no promete la fecha de nacimiento', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] })
    const m = await montar(BUSQUEDA)
    t.after(() => m.app.unmount())
    const campo = m.buscar((n) => n.tag === 'input')
    const recuadro = m.porDato('patient-search-input')
    assert.equal(campo.props.role, 'combobox')
    assert.equal(campo.props['aria-autocomplete'], 'list')
    assert.equal(campo.props['aria-expanded'], 'false')
    for (const atributo of ['aria-haspopup', 'aria-expanded', 'aria-controls', 'aria-owns']) {
        assert.equal(recuadro.props[atributo], undefined, `${atributo} no va en el recuadro, que no recibe el foco`)
    }
    assert.equal(campo.props.placeholder, 'Buscar paciente por nombre, teléfono o CURP')
    assert.doesNotMatch(`${campo.props.placeholder} ${campo.props['aria-label']}`, /nacimiento/)
    await escribir(m, 'zq')
    t.mock.timers.tick(300)
    await vaciar()
    m.llamadas[0].resolver({ data: [{ id: 3, name: 'Paciente Ficticio Dos', first_name: 'Paciente' }] })
    await vaciar()
    assert.equal(campo.props['aria-expanded'], 'true')
    const resultados = m.buscar((n) => n.props['data-c'] === 'v-card')
    assert.ok(resultados.props.id && campo.props['aria-controls'] === resultados.props.id)
})

// Tal como responde AiCreditsPageController::balanceQuick.
const SALDOS = {
    negativo: { balance: -864, is_low: true, is_critical: true, is_negative: true, has_wallet: true },
    critico: { balance: 50, is_low: true, is_critical: true, is_negative: false, has_wallet: true },
    bajo: { balance: 300, is_low: true, is_critical: false, is_negative: false, has_wallet: true },
    bien: { balance: 1500, is_low: false, is_critical: false, is_negative: false, has_wallet: true },
    // Sin monedero el servidor responde is_critical (nunca ha usado créditos): no es un aviso.
    sinMonedero: { balance: 0, is_low: true, is_critical: true, is_negative: false, has_wallet: false },
    // Respuesta de un servidor anterior, sin has_wallet (durante un despliegue).
    anterior: { balance: -864, is_low: true, is_critical: true, is_negative: true },
}

test('N-1: marca en el avatar solo con monedero y saldo negativo o crítico, con su texto para lectores de pantalla', async (t) => {
    const casos = [
        [{ saldoIaVisible: true, saldoIa: SALDOS.negativo }, 'Créditos de IA: saldo negativo'],
        [{ saldoIaVisible: true, saldoIa: SALDOS.critico }, 'Créditos de IA: saldo crítico'],
        [{ saldoIaVisible: true, saldoIa: SALDOS.bajo }, ''],
        [{ saldoIaVisible: true, saldoIa: SALDOS.bien }, ''],
        [{ saldoIaVisible: true, saldoIa: SALDOS.sinMonedero }, ''],
        [{ saldoIaVisible: true, saldoIa: SALDOS.anterior }, ''],
        [{ saldoIaVisible: true, saldoIa: null }, ''],
        [{ saldoIaVisible: false, saldoIa: SALDOS.negativo }, ''],
    ]
    for (const [props, alerta] of casos) {
        const m = await montar(MENU, { props })
        t.after(() => m.app.unmount())
        const marca = m.porDato('ai-balance-alert')
        const boton = m.porDato('user-menu-toggle')
        assert.ok(marca, 'el avatar va dentro de la marca')
        assert.equal(marca.props['data-model-value'], Boolean(alerta), JSON.stringify(props))
        if (alerta) {
            assert.equal(marca.props['data-label'], alerta)
            assert.equal(boton.props['aria-label'], `Menú de la cuenta. ${alerta}`)
        } else {
            assert.equal(boton.props['aria-label'], 'Menú de la cuenta')
        }
    }
})

async function abrirMenu(m) {
    m.porDato('user-menu-toggle').emitir('click')
    await vaciar()
}

test('N-8: si falla la consulta del saldo, el menú no se queda en «Consultando saldo...»', async (t) => {
    const cargando = await montar(MENU, { props: { saldoIaVisible: true, saldoIa: null } })
    t.after(() => cargando.app.unmount())
    await abrirMenu(cargando)
    assert.match(cargando.texto(), /Consultando saldo\.\.\./, 'mientras carga sí lo dice')

    const fallo = await montar(MENU, { props: { saldoIaVisible: true, saldoIa: null, saldoIaFallo: true } })
    t.after(() => fallo.app.unmount())
    await abrirMenu(fallo)
    assert.match(fallo.texto(), /Créditos de IA/, 'la opción sigue ahí')
    assert.doesNotMatch(fallo.texto(), /Consultando saldo/)
})

test('N-5: «Cerrar sesión» queda fuera de la zona que se desplaza, también con una sección abierta', async (t) => {
    const m = await montar(MENU, { props: { saldoIaVisible: true, saldoIa: SALDOS.bien }, paginaProps: { abilities: { accessStudio: true } } })
    t.after(() => m.app.unmount())
    await abrirMenu(m)
    m.porDato('background-animation-toggle').emitir('click')
    await vaciar()
    const cuerpo = m.porDato('user-menu-body')
    const cerrar = m.porTitulo('Cerrar sesión')
    assert.ok(cuerpo && cerrar)
    assert.ok(!cerrar.ancestros().includes(cuerpo), '«Cerrar sesión» no se desplaza con el cuerpo')
    assert.ok(cerrar.ancestros().some((n) => n.props['data-test'] === 'user-menu-footer'))
    assert.ok(m.porTitulo('Sakura').ancestros().includes(cuerpo), 'las opciones abiertas sí van en el cuerpo')
    const css = leer(MENU)
    assert.match(css, /\.menu-usuario__cuerpo\s*\{[^}]*overflow-y:\s*auto/)
    assert.match(css, /\.menu-usuario__pie\s*\{[^}]*flex:\s*none/)
})

test('N-6: las secciones plegables del menú son botones con aria-expanded y aria-controls dentro de un elemento de lista', async (t) => {
    const m = await montar(MENU, { props: { saldoIaVisible: true, saldoIa: SALDOS.bien } })
    t.after(() => m.app.unmount())
    await abrirMenu(m)
    const encabezado = m.porDato('background-animation-toggle')
    assert.equal(encabezado.props.role, 'button')
    assert.equal(encabezado.props['aria-expanded'], 'false')
    assert.equal(encabezado.padre.props.role, 'listitem')
    const opciones = m.buscar((n) => n.props.id === encabezado.props['aria-controls'])
    assert.ok(opciones, 'aria-controls apunta a las opciones')
    encabezado.emitir('click')
    await vaciar()
    assert.equal(encabezado.props['aria-expanded'], 'true')
})

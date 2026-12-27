<script setup>
/**
 * Mapa clínico, modo «Línea de tiempo»: carriles sobre una escala de tiempo real.
 *
 * Gestos (los de la muestra aprobada, probados ahí con prueba_gestos.py):
 *  - arrastrar con un dedo o con el ratón recorre el tiempo; cerca de una visita la elige;
 *  - el cursor del ratón muestra la fecha y lo que hay debajo;
 *  - pellizco o Ctrl + rueda acercan alrededor del punto; deslizar de lado (panel táctil) mueve el tiempo;
 *  - doble clic o doble toque acercan al doble ahí;
 *  - 3 meses, año y todo cambian el periodo con transición; «Recorrer la historia» la reproduce;
 *  - al abrir, la historia se dibuja de izquierda a derecha. Con «reducir movimiento» todo cambia sin transición.
 * Todo texto va por interpolación de Vue: nada de HTML armado con datos.
 */
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import {
    DIA, dia, isoDe, fechaCorta, limites, ventana, acercar, desplazar, rangoDePeriodo, esPeriodo, periodoInicial,
    x as posX, marcas, huecos, visitaCercana, escalaY, suave, suaveIdaVuelta,
} from './escala.js'
import {
    CARRILES_ESTUDIO, SIGNOS, encendidos, coincide, num, nombreDe, normal, textosDeDx, textosDeTx, textosDeEstudio,
    visitaCoincide,
} from './datos.js'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    idx: { type: Object, required: true },
    seleccion: { type: Object, default: null },
    busqueda: { type: String, default: '' },
    angosto: { type: Boolean, default: false },
})
const emit = defineEmits(['elegir'])

const mapa = computed(() => props.idx.mapa || {})
const visitas = computed(() => props.idx.visitas)
const lim = computed(() => limites(mapa.value))
const anioHoy = computed(() => new Date(lim.value.hoy).getFullYear())

const PERIODOS = [
    { id: '3m', texto: '3 meses' },
    { id: 'anio', texto: 'Año' },
    { id: 'todo', texto: 'Todo' },
]

const t0 = ref(0)
const t1 = ref(1)
const cursor = ref(null)
const cortina = ref(100)
const reproduciendo = ref(false)
const expandido = ref({ dx: false, tx: false })
const anchoPista = ref(800)
const anchoRaiz = ref(900)
// La columna de nombres se angosta según el ancho propio (teléfono, o panel a un lado en pantallas medianas).
const estrecho = computed(() => props.angosto || anchoRaiz.value < 460)
const medio = computed(() => !estrecho.value && anchoRaiz.value < 640)

const raiz = ref(null)
const cuerpo = ref(null)
const pistaEje = ref(null)

const sinMov = () => typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
const X = (t) => posX(t, t0.value, t1.value)
const enVista = (t) => t >= t0.value && t <= t1.value
const pct = (v) => `${v.toFixed(3)}%`

// ── Ventana ───────────────────────────────────────────────────────────
function fijar([a, b]) { t0.value = a; t1.value = b }
let anim = 0
function animar(a1, b1, ms = 450) {
    cancelAnimationFrame(anim)
    const [a, b] = ventana(a1, b1, lim.value)
    if (sinMov()) { fijar([a, b]); return }
    const a0 = t0.value
    const b0 = t1.value
    const i = performance.now()
    const paso = (n) => {
        const q = Math.min(1, (n - i) / ms)
        const e = suave(q)
        fijar([a0 + (a - a0) * e, b0 + (b - b0) * e])
        if (q < 1) anim = requestAnimationFrame(paso)
    }
    anim = requestAnimationFrame(paso)
}
const periodoElegido = ref('')
function irAPeriodo(p) { detener(); periodoElegido.value = p; const [a, b] = rangoDePeriodo(p, lim.value); animar(a, b) }
// Con una historia corta los tres periodos pueden dar la misma ventana: se marca solo el que se eligió.
function periodoActivo(p) { return p === periodoElegido.value && esPeriodo(p, t0.value, t1.value, lim.value) }
function encuadrar() {
    periodoElegido.value = periodoInicial(mapa.value, lim.value)
    fijar(rangoDePeriodo(periodoElegido.value, lim.value))
}

/** + / − / 0 desde el teclado (los manda el contenedor). */
function zoomTeclado(dir) {
    detener()
    if (dir === 0) { irAPeriodo('todo'); return }
    const [a, b] = acercar(t0.value, t1.value, 0.5, dir > 0 ? 0.6 : 1 / 0.6, lim.value)
    animar(a, b, 300)
}

// ── Filas ─────────────────────────────────────────────────────────────
const LIMITE_FILAS = 8
const q = computed(() => (normal(props.busqueda).length >= 2 ? props.busqueda : ''))
const luz = computed(() => {
    const s = props.seleccion
    // Elegir una visita no apaga nada (traza la guía y abre el panel); lo demás enfoca.
    if (!s || s.tipo === 'visita') return null
    return encendidos(s, props.idx)
})

const grupos = computed(() => {
    const m = mapa.value
    const out = []
    const dx = (m.diagnoses || []).map((d) => ({
        key: d.key, tipo: 'dx', nombre: d.label, titulo: d.code ? `${d.code} · ${d.label}` : d.label,
        textos: textosDeDx(d), dx: d,
    }))
    if (dx.length) out.push({ id: 'dx', titulo: tr('Diagnósticos'), nota: tr('deducido: de la primera a la última consulta en que se anotó'), filas: dx })

    const tx = (m.treatment || []).map((t) => ({
        key: t.key, tipo: 'tx', nombre: t.label, titulo: t.variants?.length > 1 ? tr`${t.label} (escrito de ${t.variants.length} formas)` : t.label,
        textos: textosDeTx(t), tx: t,
    }))
    if (tx.length) out.push({ id: 'tx', titulo: tr('Tratamiento'), nota: tr('deducido: tramo según la duración escrita; punto si no se pudo leer'), filas: tx })

    const est = CARRILES_ESTUDIO.map((c) => {
        const lista = (m.studies || []).filter((s) => s.lane === c.lane)
        return lista.length ? { key: c.key, tipo: 'seg', nombre: tr(c.nombre), titulo: tr(c.nombre), textos: [c.nombre, ...lista.flatMap((s) => textosDeEstudio(s, props.idx))], estudios: lista } : null
    }).filter(Boolean)
    if (est.length) out.push({ id: 'est', titulo: tr('Estudios'), nota: '', filas: est })

    // Notas quirúrgicas (el mapa de antes las mostraba como nodo): una marca por consulta que la tiene.
    const cirugias = visitas.value.filter((v) => v.surgical_note)
    if (cirugias.length) {
        out.push({ id: 'proc', titulo: tr('Procedimientos'), nota: '', filas: [{
            key: 'proc:surgery', tipo: 'cirugia', nombre: tr('Notas quirúrgicas'), titulo: tr('Notas quirúrgicas'),
            textos: ['Notas quirúrgicas', 'Cirugía', ...cirugias.flatMap((v) => [v.surgical_note.procedure || '', v.surgical_note.diagnosis || ''])],
            cirugias,
        }] })
    }

    const sig = SIGNOS.map((sg) => {
        const serie = m.vitals?.[sg.serie] || []
        return serie.length ? { key: sg.key, tipo: 'seg', nombre: `${tr(sg.nombre)} (${sg.unidad})`, titulo: `${tr(sg.nombre)} (${sg.unidad})`, textos: [sg.nombre], serie, signo: sg, alto: true } : null
    }).filter(Boolean)
    if (sig.length) out.push({ id: 'sig', titulo: tr('Signos'), nota: '', filas: sig })

    for (const g of out) {
        g.filas.forEach((f) => { f.apagada = apagada(f) })
        const plegable = (g.id === 'dx' || g.id === 'tx') && !q.value && !expandido.value[g.id] && g.filas.length > LIMITE_FILAS + 1
        // Plegado: se quedan las primeras (las más recientes) y cualquiera que esté encendida.
        g.visibles = plegable ? g.filas.filter((f, i) => i < LIMITE_FILAS || (luz.value && luz.value.claves.has(f.key))) : g.filas
        g.ocultas = g.filas.length - g.visibles.length
    }
    return out
})

function apagada(f) {
    if (f.tipo === 'cirugia') {
        if (luz.value && !f.cirugias.some((v) => luz.value.visitas.has(v.id))) return true
        return !!q.value && !coincide(f.textos, q.value)
    }
    if (luz.value && !luz.value.claves.has(f.key)) return true
    if (q.value && !coincide(f.textos, q.value)) return true
    return false
}

// ── Elementos dibujados ────────────────────────────────────────────────
/** Barra entre dos fechas recortada a la ventana; null si no se ve. */
function barra(aIso, bIso) {
    const a0 = dia(aIso)
    const b0 = dia(bIso)
    if (b0 < t0.value || a0 > t1.value) return null
    const a = Math.max(0, X(a0))
    const b = Math.min(100, X(b0))
    return { left: pct(a), width: pct(Math.max(0.5, b - a)), antes: a0 < t0.value, sigue: b0 > t1.value }
}
function seVe(iso) { return enVista(dia(iso)) }

const marcasEje = computed(() => marcas(t0.value, t1.value, anchoPista.value).map((m) => ({ ...m, left: pct(X(m.t)) })))
const huecosEje = computed(() => huecos(visitas.value, t0.value, t1.value, anchoPista.value).map((h) => ({ ...h, left: pct(h.x0), width: pct(h.x1 - h.x0) })))
const visSel = computed(() => (props.seleccion?.tipo === 'visita' ? props.seleccion.id : null))
const indiceSel = computed(() => (visSel.value !== null ? props.idx.visitaPorId.get(visSel.value)?.indice ?? -1 : -1))
const visitasEnVista = computed(() => visitas.value
    .map((v, i) => ({ v, i, t: dia(v.date) }))
    .filter((o) => enVista(o.t))
    .map((o) => ({
        ...o,
        left: pct(X(o.t)),
        // Con enfoque se apagan las visitas que no tocan lo elegido; con búsqueda, las que no coinciden.
        apagada: (!!luz.value && !luz.value.visitas.has(o.v.id)) || (!!q.value && !visitaCoincide(o.v, q.value, props.idx)),
    })))
const hoyLeft = computed(() => (enVista(lim.value.hoy) ? pct(X(lim.value.hoy)) : null))

function estudioApagado(s) {
    if (luz.value && luz.value.estudios.size && !luz.value.estudios.has(s.ref)) return true
    if (q.value && !coincide(textosDeEstudio(s, props.idx), q.value) && !coincide(['Resultados', 'Imagen', 'Bioseñales'], q.value)) return true
    return false
}
function textoEstudio(s) {
    const fuera = s.out_of_range ? ` · valor fuera de rango (${s.out_of_range})` : ''
    return `${s.title}, ${fechaCorta(dia(s.date))}${fuera}`
}

/** Lo que se dibuja en cada renglón con la ventana actual (se recalcula al mover el tiempo). */
const pintura = computed(() => {
    const out = {}
    for (const g of grupos.value) {
        for (const f of g.visibles) {
            const p = { barras: [], puntos: [], recetas: [], hitos: [], cirugias: [], tendencia: null }
            if (f.tipo === 'dx') {
                const b = barra(f.dx.start, f.dx.end)
                if (b) p.barras.push({ ...b, clase: 'mct-barra--dx', titulo: tr`${f.nombre}: anotado del ${fechaCorta(dia(f.dx.start))} al ${fechaCorta(dia(f.dx.end))}` })
                for (const d of f.dx.dates) if (seVe(d)) p.puntos.push({ left: pct(X(dia(d))), titulo: tr`${f.nombre}: anotado el ${fechaCorta(dia(d))}` })
            } else if (f.tipo === 'tx') {
                for (const s of f.tx.segments) {
                    if (s.kind === 'duration') {
                        const b = barra(s.start, s.end)
                        if (b) p.barras.push({ ...b, clase: 'mct-barra--tx', titulo: tr`${f.nombre}: del ${fechaCorta(dia(s.start))} al ${fechaCorta(dia(s.end))}, según la duración escrita` })
                    } else if (seVe(s.start)) {
                        p.recetas.push({ left: pct(X(dia(s.start))), titulo: tr`${f.nombre}: recetado el ${fechaCorta(dia(s.start))}; la duración escrita no se pudo leer` })
                    }
                }
            } else if (f.estudios) {
                for (const s of f.estudios) {
                    if (!seVe(s.date)) continue
                    p.hitos.push({
                        ref: s.ref, left: pct(X(dia(s.date))), titulo: textoEstudio(s), fuera: !!s.out_of_range,
                        sel: props.seleccion?.tipo === 'estudio' && props.seleccion.ref === s.ref, apagado: estudioApagado(s),
                    })
                }
            } else if (f.serie) {
                p.tendencia = tendencia(f)
            } else if (f.cirugias) {
                for (const v of f.cirugias) {
                    if (!seVe(v.date)) continue
                    const que = v.surgical_note.procedure || v.surgical_note.diagnosis || tr('Nota quirúrgica')
                    p.cirugias.push({ id: v.id, left: pct(X(dia(v.date))), titulo: `${fechaCorta(dia(v.date))}: ${que}`, sel: v.id === visSel.value })
                }
            }
            out[f.key] = p
        }
    }
    return out
})

/** Tendencia de un signo: puntos, línea y qué valores rotular sin que se encimen. */
function tendencia(fila) {
    const bp = fila.signo.serie === 'bp'
    const y = escalaY(bp ? fila.serie.flatMap((p) => [p.value, p.value2]) : fila.serie.map((p) => p.value))
    const pts = fila.serie.map((p) => ({ ...p, t: dia(p.date) }))
    const linea = (campo) => pts.map((p) => `${X(p.t).toFixed(2)},${y(p[campo]).toFixed(2)}`).join(' ')
    const visibles = pts.filter((p) => enVista(p.t))
    let ultimoX = -Infinity
    const puntos = visibles.map((p, i) => {
        const px = (X(p.t) / 100) * anchoPista.value
        const esSel = visSel.value !== null && props.idx.visitaPorId.get(visSel.value)?.date === p.date
        const rotulo = esSel || i === visibles.length - 1 || px - ultimoX > (bp ? 58 : 34)
        if (rotulo) ultimoX = px
        return {
            left: pct(X(p.t)), top: `${y(p.value).toFixed(2)}%`, top2: bp ? `${y(p.value2).toFixed(2)}%` : null,
            valor: bp ? `${num(p.value)}/${num(p.value2)}` : num(p.value), rotulo, fecha: p.date,
        }
    })
    return { linea: linea('value'), linea2: bp ? linea('value2') : null, puntos }
}

// ── Cursor ───────────────────────────────────────────────────────────
const cursorInfo = computed(() => {
    if (cursor.value === null || !enVista(cursor.value)) return null
    const t = cursor.value
    const lim9 = (12 / Math.max(1, anchoPista.value)) * (t1.value - t0.value)
    let cerca = ''
    for (const s of mapa.value.studies || []) if (Math.abs(dia(s.date) - t) < lim9) cerca = s.out_of_range ? tr`${s.title}: valor fuera de rango` : s.title
    visitas.value.forEach((v, k) => { if (Math.abs(dia(v.date) - t) < lim9) cerca = tr`Visita ${k + 1} de ${visitas.value.length}` })
    const xx = X(t)
    return { left: pct(xx), lado: xx > 68 ? 'd' : xx < 32 ? 'i' : 'c', texto: fechaCorta(t, anioHoy.value) + (cerca ? ` · ${cerca}` : '') }
})

// ── Gestos ───────────────────────────────────────────────────────────
const punteros = new Map()
let gesto = null
let tapPrevio = null
let ultimoTipo = 'mouse'

function fr(e) {
    const r = pistaEje.value?.getBoundingClientRect()
    if (!r || !r.width) return { f: -1, w: 1 }
    return { f: (e.clientX - r.left) / r.width, w: r.width }
}
const tDe = (f) => t0.value + Math.max(0, Math.min(1, f)) * (t1.value - t0.value)

function recorrer(e) {
    const { f, w } = fr(e)
    const t = tDe(f)
    cursor.value = t
    const k = visitaCercana(visitas.value, t)
    if (k < 0) return
    const v = visitas.value[k]
    if (v.id !== visSel.value && (Math.abs(dia(v.date) - t) / (t1.value - t0.value)) * w < 24) emit('elegir', { tipo: 'visita', id: v.id })
}

function elegirObjetivo(el) {
    const d = el.dataset
    if (d.tipo === 'visita') emit('elegir', { tipo: 'visita', id: Number(d.id) })
    else if (d.tipo === 'estudio') emit('elegir', props.seleccion?.tipo === 'estudio' && props.seleccion.ref === d.ref ? null : { tipo: 'estudio', ref: d.ref })
    else if (d.tipo === 'dx' || d.tipo === 'tx') alternarFoco(d.tipo, d.key)
}
function clicRotulo(f) {
    detener()
    if (f.tipo === 'seg') emit('elegir', props.seleccion?.key === f.key ? null : { tipo: 'seg', key: f.key })
    else if (f.tipo === 'cirugia') emit('elegir', { tipo: 'visita', id: f.cirugias[f.cirugias.length - 1].id })
    else alternarFoco(f.tipo, f.key)
}
function alternarFoco(tipo, key) {
    detener()
    const s = props.seleccion
    emit('elegir', s && s.tipo === tipo && s.key === key ? null : { tipo, key })
}

function onPointerDown(e) {
    ultimoTipo = e.pointerType || 'mouse'
    if (e.pointerType === 'mouse' && e.button !== 0) return
    if (e.target?.closest?.('[data-sin-gesto]')) return
    const { f } = fr(e)
    if (f < 0 || f > 1) return // columna de nombres: clic normal
    detener()
    const objetivo = e.target?.closest?.('[data-elegible]') || null
    punteros.set(e.pointerId, { x: e.clientX, x0: e.clientX, y0: e.clientY, objetivo })
    try { cuerpo.value?.setPointerCapture(e.pointerId) } catch (_) { /* sin captura */ }
    if (punteros.size === 1) {
        gesto = objetivo ? { tipo: 'pendiente' } : { tipo: 'recorrer' }
        if (!objetivo) recorrer(e)
    } else if (punteros.size === 2) {
        const [a, b] = [...punteros.values()]
        const r = pistaEje.value.getBoundingClientRect()
        gesto = { tipo: 'pellizco', d0: Math.abs(a.x - b.x) || 1, m0: ((a.x + b.x) / 2 - r.left) / r.width, t0: t0.value, t1: t1.value }
        cursor.value = null
    }
}

function onPointerMove(e) {
    const p = punteros.get(e.pointerId)
    if (!p) {
        if (e.pointerType === 'mouse' && !reproduciendo.value) {
            const { f } = fr(e)
            cursor.value = f >= 0 && f <= 1 ? tDe(f) : null
        }
        return
    }
    p.x = e.clientX
    if (!gesto) return
    if (gesto.tipo === 'pendiente' && Math.hypot(e.clientX - p.x0, e.clientY - p.y0) > 6) gesto = { tipo: 'recorrer' }
    if (gesto.tipo === 'recorrer' && punteros.size === 1) recorrer(e)
    else if (gesto.tipo === 'pellizco' && punteros.size === 2) {
        const [a, b] = [...punteros.values()]
        const r = pistaEje.value.getBoundingClientRect()
        const d = Math.abs(a.x - b.x) || 1
        const m = ((a.x + b.x) / 2 - r.left) / r.width
        const s = ((gesto.t1 - gesto.t0) * gesto.d0) / d
        const ancla = gesto.t0 + gesto.m0 * (gesto.t1 - gesto.t0)
        fijar(ventana(ancla - m * s, ancla - m * s + s, lim.value))
    }
}

function onPointerUp(e) {
    const p = punteros.get(e.pointerId)
    if (!p) return
    punteros.delete(e.pointerId)
    if (punteros.size) return
    const quieto = Math.hypot(e.clientX - p.x0, e.clientY - p.y0) <= 6
    if (gesto?.tipo === 'pendiente' && p.objetivo && e.type === 'pointerup') {
        elegirObjetivo(p.objetivo)
    } else if (e.type === 'pointerup' && e.pointerType !== 'mouse' && quieto && gesto?.tipo === 'recorrer') {
        // Doble toque: acerca al doble ahí.
        const ahora = performance.now()
        if (tapPrevio && ahora - tapPrevio.t < 320 && Math.abs(e.clientX - tapPrevio.x) < 30) {
            tapPrevio = null
            const { f } = fr(e)
            const [a, b] = acercar(t0.value, t1.value, Math.max(0, Math.min(1, f)), 0.5, lim.value)
            animar(a, b)
        } else {
            tapPrevio = { t: ahora, x: e.clientX }
        }
    }
    gesto = null
    if (e.pointerType !== 'mouse') cursor.value = null
}

function onPointerLeave() {
    if (!punteros.size && !reproduciendo.value) cursor.value = null
}

function onWheel(e) {
    const { f, w } = fr(e)
    if (f < 0 || f > 1) return
    if (e.ctrlKey || e.metaKey) {
        e.preventDefault()
        detener()
        fijar(acercar(t0.value, t1.value, f, Math.exp(e.deltaY * 0.01), lim.value))
    } else if (Math.abs(e.deltaX) > Math.abs(e.deltaY)) {
        e.preventDefault()
        detener()
        fijar(desplazar(t0.value, t1.value, (e.deltaX / w) * (t1.value - t0.value), lim.value))
    }
}

function onDblClick(e) {
    if (ultimoTipo !== 'mouse') return // el doble toque se atiende en onPointerUp
    const { f } = fr(e)
    if (f < 0 || f > 1) return
    detener()
    const [a, b] = acercar(t0.value, t1.value, f, 0.5, lim.value)
    animar(a, b)
}

// ── Recorrido de la historia ─────────────────────────────────────────
let repro = null
function detener() {
    if (!repro) return
    clearTimeout(repro.t)
    cancelAnimationFrame(repro.r)
    repro = null
    reproduciendo.value = false
    cortina.value = 100
    cursor.value = null
}
function alternarRecorrido() {
    if (repro) { detener(); return }
    const lista = visitas.value.map((v, k) => k).filter((k) => enVista(dia(visitas.value[k].date)))
    if (!lista.length) return
    cancelAnimationFrame(dibujo)
    repro = { t: 0, r: 0 }
    reproduciendo.value = true
    emit('elegir', null)
    let desde = t0.value
    cortina.value = 0
    const span = t1.value - t0.value
    const tramo = (i) => {
        const fin = i < lista.length ? dia(visitas.value[lista[i]].date) : Math.min(lim.value.hoy, t1.value)
        const ini = performance.now()
        const ms = sinMov() ? 1 : Math.max(450, Math.min(1500, ((fin - desde) / span) * 2800))
        const paso = (n) => {
            if (!repro) return
            const k = Math.min(1, (n - ini) / ms)
            const t = desde + (fin - desde) * suaveIdaVuelta(k)
            cortina.value = X(t)
            cursor.value = t
            if (k < 1) { repro.r = requestAnimationFrame(paso); return }
            desde = fin
            if (i < lista.length) {
                emit('elegir', { tipo: 'visita', id: visitas.value[lista[i]].id })
                repro.t = setTimeout(() => tramo(i + 1), 1500)
            } else {
                detener()
            }
        }
        repro.r = requestAnimationFrame(paso)
    }
    tramo(0)
}

// ── Al abrir: la historia se dibuja de izquierda a derecha ────────────
let dibujo = 0
function dibujar() {
    if (sinMov()) { cortina.value = 100; return }
    const i = performance.now()
    cortina.value = 0
    const paso = (n) => {
        if (repro) return
        const k = Math.min(1, (n - i) / 900)
        cortina.value = suave(k) * 100
        if (k < 1) dibujo = requestAnimationFrame(paso)
    }
    dibujo = requestAnimationFrame(paso)
}

// Una visita o un estudio elegidos fuera de vista (flechas, panel, Enter en la búsqueda): el tiempo se mueve hasta ellos.
watch(() => props.seleccion, (s) => {
    let fecha = null
    if (s?.tipo === 'visita') fecha = props.idx.visitaPorId.get(s.id)?.date
    else if (s?.tipo === 'estudio') fecha = props.idx.estudios.get(s.ref)?.date
    if (!fecha) return
    const t = dia(fecha)
    if (!enVista(t)) {
        const span = t1.value - t0.value
        animar(t - span / 2, t + span / 2)
    }
})

// El mapa cambió (otro paciente o recarga): se vuelve a encuadrar.
watch(() => props.idx, () => { encuadrar() })

let ro = null
onMounted(() => {
    encuadrar()
    cuerpo.value?.addEventListener('wheel', onWheel, { passive: false })
    if (pistaEje.value && raiz.value) {
        anchoPista.value = pistaEje.value.clientWidth || 800
        anchoRaiz.value = raiz.value.clientWidth || 900
        ro = new ResizeObserver(() => {
            anchoPista.value = pistaEje.value?.clientWidth || anchoPista.value
            anchoRaiz.value = raiz.value?.clientWidth || anchoRaiz.value
        })
        ro.observe(pistaEje.value)
        ro.observe(raiz.value)
    }
    dibujar()
})
onBeforeUnmount(() => {
    detener()
    cancelAnimationFrame(anim)
    cancelAnimationFrame(dibujo)
    cuerpo.value?.removeEventListener('wheel', onWheel)
    ro?.disconnect()
})

const pie = computed(() => {
    if (reproduciendo.value) return tr('Recorriendo la historia. Toca en cualquier parte para detenerla.')
    const s = props.seleccion
    if (s?.tipo === 'visita' && indiceSel.value >= 0) return tr`Visita ${indiceSel.value + 1} de ${visitas.value.length} · ← → o arrastra para recorrer`
    if (s && (s.tipo === 'dx' || s.tipo === 'tx' || s.tipo === 'seg')) return tr`Encendido lo que se anotó en las mismas consultas que ${nombreDe(s.key, props.idx)}. Relación deducida de las consultas.`
    return tr('Arrastra sobre el tiempo para recorrer las visitas. Pellizca o usa Ctrl + rueda para acercar; doble clic acerca ahí. Toca un diagnóstico o un tratamiento para ver con qué se relaciona.')
})

defineExpose({ detener, zoomTeclado, irAPeriodo })
</script>

<template>
    <div ref="raiz" class="mct" :class="{ 'mct--angosto': estrecho, 'mct--medio': medio }">
        <div class="mct-ctl">
            <div class="mct-rangos" role="group" aria-label="Periodo">
                <button
                    v-for="p in PERIODOS"
                    :key="p.id"
                    type="button"
                    :aria-pressed="periodoActivo(p.id)"
                    @click="irAPeriodo(p.id)"
                >{{ tr(p.texto) }}</button>
            </div>
            <button
                type="button"
                class="mct-play"
                :aria-pressed="reproduciendo"
                :disabled="!visitas.length"
                @click="alternarRecorrido"
            >
                <v-icon size="18" :icon="reproduciendo ? 'mdi-pause' : 'mdi-play'" />
                {{ reproduciendo ? 'Detener' : 'Recorrer la historia' }}
            </button>
        </div>

        <div
            ref="cuerpo"
            class="mct-cuerpo"
            :data-ventana="`${isoDe(t0)}/${isoDe(t1)}`"
            @pointerdown="onPointerDown"
            @pointermove="onPointerMove"
            @pointerup="onPointerUp"
            @pointercancel="onPointerUp"
            @pointerleave="onPointerLeave"
            @dblclick="onDblClick"
        >
            <!-- Eje: tiempo real, visitas y periodos sin visitas -->
            <div class="mct-fila mct-eje">
                <span class="mct-rot mct-rot--eje">Visitas</span>
                <div ref="pistaEje" class="mct-pista">
                    <span v-for="m in marcasEje" :key="m.t" class="mct-tick" :style="{ left: m.left }">{{ m.texto }}</span>
                    <span v-for="h in huecosEje" :key="h.left" class="mct-hueco" :style="{ left: h.left, width: h.width }"><em>{{ h.texto }}</em></span>
                    <button
                        v-for="o in visitasEnVista"
                        :key="o.v.id"
                        type="button"
                        tabindex="-1"
                        class="mct-vis"
                        :class="{ 'mct-vis--primera': o.v.first_time, 'mct-apagado': o.apagada }"
                        :style="{ left: o.left }"
                        :aria-current="o.v.id === visSel"
                        :aria-label="`Visita ${o.i + 1} de ${visitas.length}, ${fechaCorta(o.t)}`"
                        :title="`Visita ${o.i + 1} de ${visitas.length} · ${fechaCorta(o.t)}${o.v.first_time ? ' · primera vez' : ''}`"
                        data-elegible
                        data-tipo="visita"
                        :data-id="o.v.id"
                    ><i /></button>
                </div>
            </div>

            <template v-for="g in grupos" :key="g.id">
                <div class="mct-grupo">
                    <span>{{ g.titulo }}</span>
                    <span v-if="g.nota" class="mct-nota">{{ g.nota }}</span>
                </div>
                <div
                    v-for="f in g.visibles"
                    :key="f.key"
                    class="mct-fila"
                    :class="{ 'mct-fila--alta': f.alto, 'mct-apagado': f.apagada }"
                >
                    <button
                        type="button"
                        class="mct-rot"
                        :aria-pressed="!!seleccion && seleccion.key === f.key"
                        :title="f.titulo"
                        @click="clicRotulo(f)"
                    >{{ f.nombre }}</button>

                    <div v-if="pintura[f.key]" class="mct-pista">
                        <!-- Diagnóstico: barra deducida y un punto por consulta en que se anotó.
                             Tratamiento: tramos con duración leída y puntos de receta sin ella. -->
                        <i
                            v-for="(b, bi) in pintura[f.key].barras"
                            :key="'b' + bi"
                            class="mct-barra"
                            :class="[b.clase, { 'mct-antes': b.antes, 'mct-sigue': b.sigue }]"
                            :style="{ left: b.left, width: b.width }"
                            :title="b.titulo"
                            data-elegible
                            :data-tipo="f.tipo"
                            :data-key="f.key"
                        />
                        <i
                            v-for="(p, pi) in pintura[f.key].puntos"
                            :key="'a' + pi"
                            class="mct-anot"
                            :style="{ left: p.left }"
                            :title="p.titulo"
                            data-elegible
                            :data-tipo="f.tipo"
                            :data-key="f.key"
                        />
                        <i
                            v-for="(p, pi) in pintura[f.key].recetas"
                            :key="'r' + pi"
                            class="mct-receta"
                            :style="{ left: p.left }"
                            :title="p.titulo"
                            data-elegible
                            :data-tipo="f.tipo"
                            :data-key="f.key"
                        />

                        <!-- Estudios: marcas; rojo solo con valor fuera de rango -->
                        <button
                            v-for="h in pintura[f.key].hitos"
                            :key="h.ref"
                            type="button"
                            tabindex="-1"
                            class="mct-hito"
                            :class="{ 'mct-hito--fuera': h.fuera, 'mct-hito--sel': h.sel, 'mct-apagado': h.apagado }"
                            :style="{ left: h.left }"
                            :title="h.titulo"
                            :aria-label="h.titulo"
                            data-elegible
                            data-tipo="estudio"
                            :data-ref="h.ref"
                        ><i /></button>

                        <!-- Notas quirúrgicas: tocar la marca elige su consulta -->
                        <button
                            v-for="c in pintura[f.key].cirugias"
                            :key="'q' + c.id"
                            type="button"
                            tabindex="-1"
                            class="mct-hito mct-hito--cirugia"
                            :class="{ 'mct-hito--sel': c.sel }"
                            :style="{ left: c.left }"
                            :title="c.titulo"
                            :aria-label="c.titulo"
                            data-elegible
                            data-tipo="visita"
                            :data-id="c.id"
                        ><i /></button>

                        <!-- Signos: tendencia con el valor -->
                        <template v-if="pintura[f.key].tendencia">
                            <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                                <polyline v-if="pintura[f.key].tendencia.linea2" class="mct-linea mct-linea--2" :points="pintura[f.key].tendencia.linea2" />
                                <polyline class="mct-linea" :points="pintura[f.key].tendencia.linea" />
                            </svg>
                            <template v-for="p in pintura[f.key].tendencia.puntos" :key="p.fecha">
                                <i class="mct-pt" :style="{ left: p.left, top: p.top }" />
                                <i v-if="p.top2" class="mct-pt mct-pt--2" :style="{ left: p.left, top: p.top2 }" />
                                <span v-if="p.rotulo" class="mct-val" :style="{ left: p.left, top: p.top }">{{ p.valor }}</span>
                            </template>
                        </template>
                    </div>
                </div>
                <button
                    v-if="g.ocultas > 0"
                    type="button"
                    class="mct-mas"
                    data-sin-gesto
                    @click="expandido[g.id] = true"
                >Ver {{ g.ocultas }} más</button>
                <button
                    v-else-if="expandido[g.id] && g.filas.length > LIMITE_FILAS + 1"
                    type="button"
                    class="mct-mas"
                    data-sin-gesto
                    @click="expandido[g.id] = false"
                >Ver menos</button>
            </template>

            <!-- Capas: guías de visitas y hoy (debajo de las cifras de signos); cortina y cursor (encima de todo) -->
            <div class="mct-capa" aria-hidden="true">
                <i
                    v-for="o in visitasEnVista"
                    :key="'g' + o.v.id"
                    class="mct-guia"
                    :class="{ 'mct-guia--sel': o.v.id === visSel }"
                    :style="{ left: o.left }"
                />
                <i v-if="hoyLeft" class="mct-hoy" :style="{ left: hoyLeft }"><b>hoy</b></i>
            </div>
            <div class="mct-capa mct-capa--arriba" aria-hidden="true">
                <i class="mct-cortina" :style="{ left: pct(Math.max(0, Math.min(100, cortina))) }" />
                <i v-if="cursorInfo" class="mct-cursor" :data-l="cursorInfo.lado" :style="{ left: cursorInfo.left }"><b>{{ cursorInfo.texto }}</b></i>
            </div>
        </div>

        <p class="mct-pie" role="status">{{ pie }}</p>
    </div>
</template>

<style scoped>
.mct { --rot: 164px; --sep: 14px; --fila: 30px; --acento: var(--v-theme-primary); --tinta: var(--v-theme-on-surface); }
.mct--medio { --rot: 136px; --sep: 12px; }
.mct--angosto { --rot: 112px; --sep: 8px; --fila: 36px; }

.mct-ctl { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: center; margin: 0 0 10px; }
.mct-rangos { display: flex; padding: 3px; border-radius: 999px; background: rgba(var(--tinta), 0.06); }
.mct-rangos button {
    min-height: 36px; padding: 0 14px; border: 0; border-radius: 999px; background: transparent; cursor: pointer;
    font: inherit; font-size: 13.5px; color: rgba(var(--tinta), 0.7);
}
.mct-rangos button[aria-pressed='true'] {
    background: rgb(var(--v-theme-surface)); color: rgb(var(--tinta)); font-weight: 600;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.14);
}
.mct-play {
    display: inline-flex; align-items: center; gap: 6px; min-height: 36px; padding: 0 14px; border: 0; border-radius: 999px;
    background: transparent; color: rgb(var(--acento)); font: inherit; font-size: 14px; font-weight: 600; cursor: pointer;
}
.mct-play:hover, .mct-play[aria-pressed='true'] { background: rgba(var(--acento), 0.12); }
.mct-play:disabled { opacity: 0.4; cursor: default; }

.mct-cuerpo { position: relative; padding-bottom: 24px; touch-action: pan-y; user-select: none; -webkit-user-select: none; }
.mct-fila {
    display: grid; grid-template-columns: var(--rot) minmax(0, 1fr); column-gap: var(--sep); align-items: center;
    min-height: var(--fila); transition: opacity 200ms ease;
}
.mct-fila > .mct-pista { align-self: stretch; }
.mct-fila--alta { min-height: 60px; }
.mct-eje { min-height: 52px; align-items: stretch; }
.mct-apagado { opacity: 0.2; }

/* Nombre completo en hasta dos renglones; si aún no cabe, el nombre entero está en el panel y en el modo Mapa. */
.mct-rot {
    font: inherit; font-size: 13.5px; line-height: 1.2; color: rgb(var(--tinta)); text-align: left; padding: 3px 0;
    border: 0; background: none; cursor: pointer; overflow: hidden; word-break: break-word;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
}
.mct--angosto .mct-rot { font-size: 12.5px; }
.mct-rot:hover { color: rgb(var(--acento)); }
.mct-rot[aria-pressed='true'] { color: rgb(var(--acento)); font-weight: 600; }
.mct-rot--eje { align-self: end; padding-bottom: 4px; font-size: 12px; color: rgba(var(--tinta), 0.55); cursor: default; }

.mct-pista { position: relative; min-height: 100%; }
.mct-eje .mct-pista::after { content: ''; position: absolute; left: 0; right: 0; bottom: 12px; height: 1.5px; background: rgba(var(--tinta), 0.1); }

.mct-grupo {
    display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 10px; margin: 14px 0 2px;
    font-size: 12px; letter-spacing: 0.06em; text-transform: uppercase; color: rgba(var(--tinta), 0.55); font-weight: 600;
}
.mct-nota { text-transform: none; letter-spacing: 0; font-weight: 400; font-size: 12px; color: rgba(var(--tinta), 0.5); }

.mct-tick { position: absolute; top: 0; font-size: 12px; color: rgba(var(--tinta), 0.55); transform: translateX(-50%); white-space: nowrap; }
.mct-hueco { position: absolute; bottom: 11.5px; height: 0; border-top: 1.5px dotted rgba(var(--tinta), 0.3); text-align: center; z-index: 1; }
.mct-hueco em {
    position: relative; top: -11px; padding: 0 8px; background: rgb(var(--v-theme-surface)); font-style: normal;
    font-size: 12px; color: rgba(var(--tinta), 0.55); white-space: nowrap;
}

/* Visitas: área de toque de 32 px con el punto al centro */
.mct-vis {
    position: absolute; bottom: -3px; width: 32px; height: 32px; margin-left: -16px; padding: 0; border: 0; background: none;
    cursor: pointer; z-index: 2; display: grid; place-items: center;
}
.mct-vis i {
    width: 13px; height: 13px; border-radius: 50%; background: rgb(var(--acento)); border: 2px solid rgb(var(--acento));
    box-sizing: border-box; transition: box-shadow 200ms ease, transform 200ms ease;
}
.mct-vis--primera i { background: rgb(var(--v-theme-surface)); }
.mct-vis:hover i, .mct-vis[aria-current='true'] i { box-shadow: 0 0 0 5px rgba(var(--acento), 0.18); transform: scale(1.1); }

/* Barras y marcas */
.mct-barra { position: absolute; top: 50%; height: 6px; margin-top: -3px; border-radius: 3px; cursor: pointer; }
.mct-barra--dx { background: rgba(var(--acento), 0.32); }
.mct-barra--tx { background: rgb(var(--acento)); }
.mct-barra:not(.mct-antes)::before {
    content: ''; position: absolute; left: -4px; top: -3px; width: 12px; height: 12px; border-radius: 50%; background: inherit;
    border: 2px solid rgb(var(--v-theme-surface)); box-sizing: border-box;
}
.mct-barra--dx:not(.mct-antes)::before { background: rgba(var(--acento), 0.45); }
.mct-antes { border-radius: 0 3px 3px 0; -webkit-mask: linear-gradient(90deg, transparent, #000 28px); mask: linear-gradient(90deg, transparent, #000 28px); }
.mct-sigue { border-top-right-radius: 0; border-bottom-right-radius: 0; }
.mct-anot {
    position: absolute; top: 50%; width: 6px; height: 6px; margin: -3px 0 0 -3px; border-radius: 50%;
    background: rgb(var(--acento)); cursor: pointer;
}
.mct-receta {
    position: absolute; top: 50%; width: 11px; height: 11px; margin: -5.5px 0 0 -5.5px; border-radius: 50%;
    background: rgb(var(--acento)); border: 2px solid rgb(var(--v-theme-surface)); box-sizing: border-box; cursor: pointer;
}
.mct-hito {
    position: absolute; top: 50%; width: 28px; height: 28px; margin: -14px 0 0 -14px; padding: 0; border: 0; background: none;
    display: grid; place-items: center; cursor: pointer;
}
.mct-hito i {
    width: 12px; height: 12px; border-radius: 50%; background: rgb(var(--v-theme-surface));
    border: 2px solid rgba(var(--tinta), 0.45); box-sizing: border-box;
}
.mct-hito--fuera i { background: rgb(var(--v-theme-error)); border-color: rgb(var(--v-theme-error)); }
/* Nota quirúrgica: cuadro (la forma distingue, no el color) */
.mct-hito--cirugia i { border-radius: 2px; border-color: rgb(var(--acento)); }
.mct-hito--sel i { box-shadow: 0 0 0 4px rgba(var(--acento), 0.3); }

.mct-pista svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: hidden; }
.mct-linea { fill: none; stroke: rgb(var(--acento)); stroke-width: 1.5; vector-effect: non-scaling-stroke; stroke-linejoin: round; }
.mct-linea--2 { stroke: rgba(var(--acento), 0.45); stroke-dasharray: 3 3; }
.mct-pt {
    position: absolute; width: 7px; height: 7px; margin: -3.5px 0 0 -3.5px; border-radius: 50%; background: rgb(var(--acento));
    border: 1.5px solid rgb(var(--v-theme-surface)); box-sizing: content-box;
}
.mct-pt--2 { background: rgba(var(--acento), 0.5); }
/* La cifra va sobre las guías de visita y la línea «hoy» (capa z-index 3), con el fondo de la superficie para que ninguna
   línea la cruce, y debajo de la cortina y el cursor (z-index 5), que al recorrer la historia tapan lo que aún no pasa. */
.mct-val {
    position: absolute; z-index: 4; transform: translate(-50%, -150%); font-size: 11.5px; color: rgba(var(--tinta), 0.7);
    font-variant-numeric: tabular-nums; white-space: nowrap; pointer-events: none;
    padding: 0 3px; border-radius: 4px; background: rgb(var(--v-theme-surface));
}

.mct-mas {
    margin: 2px 0 0 calc(var(--rot) + var(--sep)); padding: 4px 0; border: 0; background: none; cursor: pointer;
    font: inherit; font-size: 13px; color: rgb(var(--acento)); font-weight: 600;
}
.mct--angosto .mct-mas { margin-left: 0; }

/* Capa sobre la pista */
.mct-capa { position: absolute; left: calc(var(--rot) + var(--sep)); right: 0; top: 0; bottom: 0; pointer-events: none; z-index: 3; }
.mct-capa--arriba { z-index: 5; }
.mct-guia { position: absolute; top: 40px; bottom: 18px; width: 1px; background: rgba(var(--tinta), 0.08); }
.mct-guia--sel { background: rgb(var(--acento)); width: 1.5px; }
.mct-hoy { position: absolute; top: 40px; bottom: 18px; width: 0; border-left: 1.5px dashed rgba(var(--tinta), 0.3); }
.mct-hoy b { position: absolute; bottom: -18px; left: 0; transform: translateX(-50%); font-size: 11px; font-weight: 600; color: rgba(var(--tinta), 0.55); font-style: normal; }
.mct-cortina { position: absolute; top: 0; bottom: 0; right: 0; background: rgba(var(--v-theme-surface), 0.92); }
.mct-cursor { position: absolute; top: 22px; bottom: 0; width: 0; border-left: 1.5px solid rgba(var(--tinta), 0.5); }
.mct-cursor b {
    position: absolute; top: -22px; left: 0; transform: translateX(-50%); background: rgb(var(--tinta));
    color: rgb(var(--v-theme-surface)); font-size: 11.5px; font-weight: 600; padding: 2px 9px; border-radius: 999px; white-space: nowrap;
}
.mct-cursor[data-l='d'] b { transform: translateX(-96%); }
.mct-cursor[data-l='i'] b { transform: translateX(-4%); }

.mct-pie { margin: 10px 0 0; color: rgba(var(--tinta), 0.65); font-size: 13.5px; }

@media (prefers-reduced-motion: reduce) {
    .mct-fila, .mct-vis i { transition: none; }
}
</style>

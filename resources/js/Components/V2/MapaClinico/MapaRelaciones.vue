<script setup>
/**
 * Mapa clínico, modo «Mapa»: tres columnas con lugar fijo (Diagnósticos, Tratamiento, Seguimiento) unidas por líneas
 * curvas. Sustituye a la red con acomodo por fuerzas: cada cosa tiene su lugar y su nombre completo.
 *
 * Las líneas son relaciones DEDUCIDAS de lo que se anotó en la misma consulta (el sistema no guarda la liga):
 * continuas solo si ese diagnóstico fue el único en al menos dos consultas y en más de la mitad de las consultas en que
 * se anotaron juntos (ClinicalMapBuilder::strength); tenues y punteadas en los demás casos. Los signos no se ligan.
 * Tocar un nodo o una visita enciende lo relacionado; «Recorrer las visitas» lo reproduce; las líneas se dibujan al
 * abrir. Todo texto va por interpolación de Vue.
 */
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { dia, fechaCorta, suave } from './escala.js'
import { nodosMapa, acomodoMapa, curva, encendidos, coincide, normal, nombreDe, visitaCoincide } from './datos.js'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    idx: { type: Object, required: true },
    seleccion: { type: Object, default: null },
    busqueda: { type: String, default: '' },
    angosto: { type: Boolean, default: false },
})
const emit = defineEmits(['elegir'])

// Identificador propio para la máscara SVG (puede haber más de un mapa en la página).
const uid = `mcm-${Math.random().toString(36).slice(2, 9)}`

const lienzo = ref(null)
const fichas = ref(null)
const ancho = ref(900)
const prog = ref(1)
const reproduciendo = ref(false)
const expandido = ref({ dx: false, tx: false, seg: false })
const LIMITE = 12

const sinMov = () => typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
const visitas = computed(() => props.idx.visitas)
const anioHoy = computed(() => (dia(props.idx.mapa?.today) ? new Date(dia(props.idx.mapa.today)).getFullYear() : null))
const q = computed(() => (normal(props.busqueda).length >= 2 ? props.busqueda : ''))
const luz = computed(() => encendidos(props.seleccion, props.idx))

const columnasTodas = computed(() => nodosMapa(props.idx))
const columnas = computed(() => {
    const c = columnasTodas.value
    const recorta = (lista, id) => {
        if (expandido.value[id] || lista.length <= LIMITE + 1) return lista
        return lista.filter((n, i) => i < LIMITE || (luz.value && luz.value.claves.has(n.key)))
    }
    return { dx: recorta(c.dx, 'dx'), tx: recorta(c.tx, 'tx'), seg: recorta(c.seg, 'seg') }
})
const ocultas = computed(() => ({
    dx: columnasTodas.value.dx.length - columnas.value.dx.length,
    tx: columnasTodas.value.tx.length - columnas.value.tx.length,
    seg: columnasTodas.value.seg.length - columnas.value.seg.length,
}))
const acomodo = computed(() => acomodoMapa(columnas.value, ancho.value))

const encendido = (key) => !luz.value || luz.value.claves.has(key)
const busca = (n) => !q.value || coincide(n.textos, q.value)

const nodos = computed(() => {
    const out = []
    for (const lista of [columnas.value.dx, columnas.value.tx, columnas.value.seg]) {
        for (const n of lista) {
            const p = acomodo.value.pos.get(n.key)
            const on = encendido(n.key) && busca(n)
            out.push({
                ...n,
                style: { left: `${p.x}px`, top: `${p.y}px`, width: `${p.w}px`, height: `${p.h}px` },
                on,
                marcado: on && !!luz.value,
                activo: !!props.seleccion && props.seleccion.key === n.key,
            })
        }
    }
    return out
})

const lineas = computed(() => {
    const pos = acomodo.value.pos
    const out = []
    for (const l of props.idx.mapa?.links || []) {
        const a = pos.get(l.from)
        const b = pos.get(l.to)
        if (!a || !b) continue
        const nodoA = columnas.value.dx.find((n) => n.key === l.from)
        const nodoB = [...columnas.value.tx, ...columnas.value.seg].find((n) => n.key === l.to)
        const on = encendido(l.from) && encendido(l.to) && (!q.value || (nodoA && busca(nodoA)) || (nodoB && busca(nodoB)))
        out.push({
            id: `${l.from}>${l.to}`,
            d: curva(a, b),
            firme: l.strength === 'firm',
            on,
            marcado: on && !!luz.value,
        })
    }
    // Las encendidas se dibujan al final para quedar encima.
    return out.sort((x, y) => Number(x.marcado) - Number(y.marcado))
})

const titulosColumna = computed(() => [
    { texto: tr('Diagnósticos'), x: acomodo.value.xs[0] },
    { texto: tr('Tratamiento'), x: acomodo.value.xs[1] },
    { texto: tr('Seguimiento'), x: acomodo.value.xs[2] },
])

function elegirNodo(n) {
    detener()
    const s = props.seleccion
    if (s && s.key === n.key) { emit('elegir', null); return }
    emit('elegir', n.tipo === 'seg' ? { tipo: 'seg', key: n.key } : { tipo: n.tipo, key: n.key })
}
function elegirVisita(v) {
    detener()
    const s = props.seleccion
    emit('elegir', s?.tipo === 'visita' && s.id === v.id ? null : { tipo: 'visita', id: v.id })
}
const visSel = computed(() => (props.seleccion?.tipo === 'visita' ? props.seleccion.id : null))
const fechasRepetidas = computed(() => {
    const n = {}
    for (const v of visitas.value) n[v.date] = (n[v.date] || 0) + 1
    return n
})
function textoVisita(v) {
    const hora = fechasRepetidas.value[v.date] > 1 && v.time ? ` ${v.time}` : ''
    return `${fechaCorta(dia(v.date), anioHoy.value)}${hora}${v.first_time ? tr(' · Primera vez') : ''}${v.surgical_note ? tr(' · Cirugía') : ''}`
}
const fichaApagada = (v) => !!q.value && !visitaCoincide(v, q.value, props.idx)

// La ficha de la visita elegida queda a la vista dentro de su fila (sin mover la página).
watch(visSel, async (id) => {
    if (id === null || id === undefined) return
    await nextTick()
    const cont = fichas.value
    const el = cont?.querySelector(`[data-visita="${id}"]`)
    if (!cont || !el) return
    const izq = el.offsetLeft // .mcm-fichas es el contenedor posicionado
    if (izq < cont.scrollLeft || izq + el.offsetWidth > cont.scrollLeft + cont.clientWidth) {
        cont.scrollTo({ left: Math.max(0, izq - cont.clientWidth / 2 + el.offsetWidth / 2), behavior: sinMov() ? 'auto' : 'smooth' })
    }
}, { immediate: true })

// ── Recorrer las visitas ─────────────────────────────────────────────
let repro = null
function detener() {
    if (repro) { clearTimeout(repro); repro = null }
    reproduciendo.value = false
}
function alternarRecorrido() {
    if (reproduciendo.value) { detener(); return }
    if (!visitas.value.length) return
    reproduciendo.value = true
    const paso = (k) => {
        emit('elegir', { tipo: 'visita', id: visitas.value[k].id })
        if (k < visitas.value.length - 1) repro = setTimeout(() => paso(k + 1), sinMov() ? 900 : 1900)
        else repro = setTimeout(() => { repro = null; reproduciendo.value = false }, 1900)
    }
    paso(0)
}

// ── Las líneas se dibujan al abrir ───────────────────────────────────
let anim = 0
function dibujar() {
    if (sinMov()) { prog.value = 1; return }
    const i = performance.now()
    prog.value = 0
    const paso = (n) => {
        const k = Math.min(1, (n - i) / 1000)
        prog.value = suave(k)
        if (k < 1) anim = requestAnimationFrame(paso)
    }
    anim = requestAnimationFrame(paso)
}

let ro = null
onMounted(() => {
    if (lienzo.value) {
        // Un margen de 8 px para que la última columna no toque la orilla (el lienzo tiene relleno).
        ancho.value = (lienzo.value.clientWidth || 908) - 8
        ro = new ResizeObserver(() => { ancho.value = (lienzo.value?.clientWidth || ancho.value + 8) - 8 })
        ro.observe(lienzo.value)
    }
    dibujar()
})
onBeforeUnmount(() => {
    detener()
    cancelAnimationFrame(anim)
    ro?.disconnect()
})

const vacio = computed(() => !columnasTodas.value.dx.length && !columnasTodas.value.tx.length && !columnasTodas.value.seg.length)
const pie = computed(() => {
    const s = props.seleccion
    if (reproduciendo.value && s?.tipo === 'visita') {
        const v = props.idx.visitaPorId.get(s.id)
        return v ? tr`Recorriendo las visitas: ${v.indice + 1} de ${visitas.value.length}. Toca cualquier cosa para detener.` : ''
    }
    if (s?.tipo === 'visita') {
        const v = props.idx.visitaPorId.get(s.id)
        return v ? tr`Encendido lo que se anotó en la visita del ${fechaCorta(dia(v.date), anioHoy.value)} (${v.indice + 1} de ${visitas.value.length}).` : ''
    }
    if (s?.key) return tr`Encendido lo que se relaciona con ${nombreDe(s.key, props.idx)}.`
    return tr('Toca un diagnóstico, un tratamiento o una visita: se enciende lo que se relaciona y lo demás se apaga.')
})

defineExpose({ detener })
</script>

<template>
    <div class="mcm">
        <div class="mcm-ctl">
            <div class="mcm-visitas">
                <span :id="`${uid}-rot`" class="mcm-rot">Ver lo que tocó cada visita</span>
                <div ref="fichas" class="mcm-fichas" role="group" :aria-labelledby="`${uid}-rot`">
                    <button
                        v-for="v in visitas"
                        :key="v.id"
                        type="button"
                        class="mcm-ficha"
                        :class="{ 'mcm-ficha--apagada': fichaApagada(v) }"
                        :aria-pressed="v.id === visSel"
                        :data-visita="v.id"
                        @click="elegirVisita(v)"
                    >{{ textoVisita(v) }}</button>
                    <span v-if="!visitas.length" class="mcm-sin">Sin consultas visibles</span>
                </div>
            </div>
            <button
                type="button"
                class="mcm-play"
                :aria-pressed="reproduciendo"
                :disabled="!visitas.length"
                @click="alternarRecorrido"
            >
                <v-icon size="18" :icon="reproduciendo ? 'mdi-pause' : 'mdi-play'" />
                {{ reproduciendo ? 'Detener' : 'Recorrer las visitas' }}
            </button>
        </div>

        <p class="mcm-nota">
            Relación deducida de lo que se anotó en las mismas consultas.
            <span class="mcm-muestra mcm-muestra--firme" aria-hidden="true" />
            Continua: ese diagnóstico fue el único en al menos dos consultas y en la mayoría de las que los anotan juntos.
            <span class="mcm-muestra mcm-muestra--dudosa" aria-hidden="true" />
            Tenue: en los demás casos. Toca un nodo para ver en cuántas consultas se basa. Los signos no se ligan a un
            diagnóstico.
        </p>

        <p v-if="!vacio && acomodo.ancho > ancho + 16" class="mcm-desliza">Desliza de lado para ver las tres columnas.</p>
        <div ref="lienzo" class="mcm-lienzo">
            <div v-if="vacio" class="mcm-vacio">No hay diagnósticos, tratamiento ni seguimiento registrados en las consultas que puedes ver.</div>
            <div v-else class="mcm-plano" :style="{ width: `${acomodo.ancho}px`, height: `${acomodo.alto + 44}px` }">
                <span v-for="c in titulosColumna" :key="c.texto" class="mcm-col" :style="{ left: `${c.x}px` }">{{ c.texto }}</span>

                <svg
                    class="mcm-svg"
                    :width="acomodo.ancho"
                    :height="acomodo.alto"
                    :viewBox="`0 0 ${acomodo.ancho} ${acomodo.alto}`"
                    aria-hidden="true"
                >
                    <defs>
                        <!-- userSpaceOnUse: con la caja del objeto (por omisión) una línea recta horizontal mide 0 de alto
                             y la máscara la borraba (se vio en un paciente con una sola consulta). -->
                        <mask :id="`${uid}-m`" maskUnits="userSpaceOnUse" x="0" y="0" :width="acomodo.ancho" :height="acomodo.alto">
                            <rect x="0" y="0" :width="Math.max(0, prog * acomodo.ancho)" :height="acomodo.alto" fill="white" />
                        </mask>
                    </defs>
                    <g :mask="`url(#${uid}-m)`">
                        <path
                            v-for="l in lineas"
                            :key="l.id"
                            :d="l.d"
                            class="mcm-linea"
                            :class="{ 'mcm-linea--dudosa': !l.firme, 'mcm-linea--marcada': l.marcado, 'mcm-linea--apagada': !l.on }"
                        />
                    </g>
                </svg>

                <button
                    v-for="n in nodos"
                    :key="n.key"
                    type="button"
                    class="mcm-nodo"
                    :class="[`mcm-nodo--${n.tipo}`, { 'mcm-nodo--apagado': !n.on, 'mcm-nodo--marcado': n.marcado, 'mcm-nodo--activo': n.activo }]"
                    :style="n.style"
                    :aria-pressed="n.activo"
                    :title="n.codigo ? `${n.codigo} · ${n.titulo}` : n.titulo"
                    @click="elegirNodo(n)"
                >
                    <span class="mcm-forma" aria-hidden="true" />
                    <span class="mcm-textos">
                        <span class="mcm-titulo">{{ n.titulo }}</span>
                        <span class="mcm-meta" :class="{ 'mcm-meta--alerta': n.alerta }">{{ n.codigo ? `${n.codigo} · ` : '' }}{{ n.meta }}</span>
                    </span>
                </button>

                <template v-for="(id, col) in ['dx', 'tx', 'seg']" :key="'mas' + id">
                    <button
                        v-if="ocultas[id] > 0 || (expandido[id] && columnasTodas[id].length > LIMITE + 1)"
                        type="button"
                        class="mcm-mas"
                        :style="{ left: `${acomodo.xs[col]}px`, top: `${acomodo.alto + 4}px` }"
                        @click="expandido[id] = !expandido[id]"
                    >{{ ocultas[id] > 0 ? `Ver ${ocultas[id]} más` : 'Ver menos' }}</button>
                </template>
            </div>
        </div>

        <p class="mct-pie" role="status">{{ pie }}</p>
    </div>
</template>

<style scoped>
.mcm { --acento: var(--v-theme-primary); --tinta: var(--v-theme-on-surface); }
.mcm-ctl { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: flex-end; margin-bottom: 8px; }
.mcm-visitas { flex: 1 1 320px; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
.mcm-rot { font-size: 12px; color: rgba(var(--tinta), 0.6); }
.mcm-fichas { position: relative; display: flex; gap: 6px; overflow-x: auto; padding: 2px 2px 6px; scrollbar-width: thin; }
.mcm-ficha {
    flex: none; min-height: 36px; padding: 0 14px; border-radius: 999px; border: 1px solid rgba(var(--tinta), 0.16);
    background: rgb(var(--v-theme-surface)); color: rgb(var(--tinta)); font: inherit; font-size: 13.5px; cursor: pointer;
    white-space: nowrap; transition: background 200ms ease, border-color 200ms ease;
}
.mcm-ficha[aria-pressed='true'] { border-color: rgb(var(--acento)); background: rgba(var(--acento), 0.1); font-weight: 600; }
.mcm-ficha--apagada { opacity: 0.3; }
.mcm-sin { font-size: 13px; color: rgba(var(--tinta), 0.55); padding: 8px 0; }
.mcm-play {
    display: inline-flex; align-items: center; gap: 6px; min-height: 36px; padding: 0 14px; border: 0; border-radius: 999px;
    background: transparent; color: rgb(var(--acento)); font: inherit; font-size: 14px; font-weight: 600; cursor: pointer;
}
.mcm-play:hover, .mcm-play[aria-pressed='true'] { background: rgba(var(--acento), 0.12); }
.mcm-play:disabled { opacity: 0.4; cursor: default; }

.mcm-nota { margin: 0 0 12px; font-size: 12.5px; line-height: 1.5; color: rgba(var(--tinta), 0.6); }
.mcm-muestra { display: inline-block; width: 22px; height: 0; vertical-align: middle; margin: 0 4px 2px 0; }
.mcm-muestra--firme { border-top: 2px solid rgba(var(--tinta), 0.45); }
.mcm-muestra--dudosa { border-top: 1.5px dashed rgba(var(--tinta), 0.3); margin-left: 4px; }

.mcm-lienzo { overflow-x: auto; padding: 4px 2px 8px; }
.mcm-desliza { margin: -4px 0 6px; font-size: 12.5px; color: rgba(var(--tinta), 0.6); }
.mcm-plano { position: relative; }
.mcm-col {
    position: absolute; top: 0; font-size: 12px; letter-spacing: 0.06em; text-transform: uppercase; font-weight: 600;
    color: rgba(var(--tinta), 0.55);
}
.mcm-svg { position: absolute; left: 0; top: 0; overflow: visible; pointer-events: none; }
.mcm-linea {
    fill: none; stroke: rgba(var(--tinta), 0.32); stroke-width: 1.5; stroke-linecap: round;
    transition: opacity 300ms ease, stroke 300ms ease;
}
.mcm-linea--dudosa { stroke: rgba(var(--tinta), 0.22); stroke-width: 1.25; stroke-dasharray: 4 5; }
.mcm-linea--marcada { stroke: rgb(var(--acento)); stroke-width: 2.5; }
.mcm-linea--marcada.mcm-linea--dudosa { stroke: rgba(var(--acento), 0.6); stroke-width: 1.75; }
.mcm-linea--apagada { opacity: 0.12; }

.mcm-nodo {
    position: absolute; box-sizing: border-box; display: flex; align-items: center; gap: 12px; padding: 0 14px;
    text-align: left; font: inherit; cursor: pointer; border-radius: 14px; border: 1.5px solid rgba(var(--tinta), 0.14);
    background: rgb(var(--v-theme-surface)); color: rgb(var(--tinta));
    transition: opacity 300ms ease, border-color 200ms ease, background 200ms ease;
}
.mcm-nodo:hover { border-color: rgba(var(--acento), 0.6); }
.mcm-nodo--apagado { opacity: 0.22; }
.mcm-nodo--marcado { border-color: rgba(var(--acento), 0.7); background: rgba(var(--acento), 0.06); }
.mcm-nodo--activo { border-color: rgb(var(--acento)); box-shadow: 0 0 0 3px rgba(var(--acento), 0.15); }
.mcm-forma { flex: none; width: 12px; height: 12px; box-sizing: border-box; border-radius: 50%; border: 2px solid rgb(var(--acento)); background: rgb(var(--acento)); }
.mcm-nodo--dx .mcm-forma { border-radius: 3px; background: rgba(var(--acento), 0.32); }
.mcm-nodo--seg .mcm-forma { border-color: rgba(var(--tinta), 0.45); background: rgb(var(--v-theme-surface)); }
.mcm-textos { min-width: 0; display: flex; flex-direction: column; }
.mcm-titulo {
    font-weight: 600; font-size: 14px; line-height: 1.25; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2;
    -webkit-box-orient: vertical; word-break: break-word;
}
.mcm-meta { font-size: 12px; color: rgba(var(--tinta), 0.6); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.mcm-meta--alerta { color: rgb(var(--v-theme-error)); }
.mcm-mas {
    position: absolute; padding: 6px 0; border: 0; background: none; cursor: pointer; font: inherit; font-size: 13px;
    font-weight: 600; color: rgb(var(--acento));
}
.mcm-vacio { padding: 24px; border: 1px dashed rgba(var(--tinta), 0.2); border-radius: 16px; color: rgba(var(--tinta), 0.65); }
.mct-pie { margin: 10px 0 0; color: rgba(var(--tinta), 0.65); font-size: 13.5px; }

@media (prefers-reduced-motion: reduce) {
    .mcm-linea, .mcm-nodo, .mcm-ficha { transition: none; }
}
</style>

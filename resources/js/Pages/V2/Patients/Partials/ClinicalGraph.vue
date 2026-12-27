<script setup>
/**
 * Mapa clínico del expediente (rehecho el 28-nov-2026, sin ECharts).
 *  - «Línea de tiempo» (por omisión): carriles sobre una escala de tiempo real, con gestos y recorrido.
 *  - «Mapa»: diagnósticos, tratamiento y seguimiento en tres columnas fijas unidas por relaciones deducidas.
 * Lee la clave `mapa` de graph-data (PatientTimelineService::getClinicalMap); los nodos de antes se usan para el
 * detalle de cada estudio (descarga, resumen con IA, visor de bioseñales).
 *
 * Contrato con HistorialTab (no cambia): props graph-data, patient, permissions y biosignal-studies; no emite eventos;
 * usa los inject openLabSummary y openBiosignalViewer.
 * Teclado: ← → visita anterior y siguiente; + − acercan; 0 muestra todo; Esc quita la selección.
 * Seguridad: ningún texto se pinta como HTML (sin v-html ni innerHTML); todo va por interpolación de Vue.
 */
import { ref, computed, watch, onMounted, onUnmounted, nextTick, inject } from 'vue'
import { router } from '@inertiajs/vue3'
import LineaDeTiempo from '@/Components/V2/MapaClinico/LineaDeTiempo.vue'
import MapaRelaciones from '@/Components/V2/MapaClinico/MapaRelaciones.vue'
import PanelDetalle from '@/Components/V2/MapaClinico/PanelDetalle.vue'
import { indexar, coincidencias as buscarCoincidencias } from '@/Components/V2/MapaClinico/datos.js'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    graphData: { type: Object, required: true },
    patient: { type: Object, required: true },
    permissions: { type: Object, default: () => ({}) },
    biosignalStudies: { type: Array, default: () => [] },
})

const openLabSummary = inject('openLabSummary', null)
const openBiosignalViewerFn = inject('openBiosignalViewer', null)

const wrapper = ref(null)
const linea = ref(null)
const mapaRef = ref(null)
const modo = ref('linea') // 'linea' | 'mapa'
const busqueda = ref('')
const seleccion = ref(null)
const ancho = ref(1100)
const isFullscreen = ref(false)

const hayMapa = computed(() => !!props.graphData?.mapa)
const nodoPorId = computed(() => new Map((props.graphData?.nodes || []).map((n) => [n.id, n])))
// Textos de cada estudio que trae el payload de antes (subtítulo y texto del resultado), para la búsqueda.
const extras = computed(() => {
    const out = {}
    for (const n of props.graphData?.nodes || []) {
        const v = n.value || {}
        if (['result', 'biosignal', 'radiology'].includes(v.type) && !v.is_child) out[n.id] = [v.subtitle || '', v.raw?.result_text || '']
    }
    return out
})
const idx = computed(() => indexar(props.graphData?.mapa, extras.value))
// Panel de detalle a la derecha desde 800 px (el expediente le da unos 840 a esta vista en una pantalla de 1440);
// debajo en teléfono y tableta vertical. Por debajo de 600 px, los nombres de los renglones se angostan.
// En el modo Mapa las tres columnas necesitan ancho: el panel baja antes.
const panelAbajo = computed(() => ancho.value < (modo.value === 'mapa' ? 1000 : 800))
const angosto = computed(() => ancho.value < 600)
const restringido = computed(() => !!props.graphData?.mapa?.restricted_to_own_consultations)
const vacio = computed(() => {
    const m = props.graphData?.mapa || {}
    return !(m.visits?.length || m.studies?.length || m.vitals?.weight?.length || m.vitals?.bp?.length)
})

// Coincidencias de la búsqueda en orden cronológico (visitas por motivo, médico, órdenes o nota quirúrgica;
// diagnósticos; tratamientos por nombre, dosis, frecuencia o duración; estudios por título o texto del resultado).
// Enter salta a la siguiente, como en el mapa de antes.
const coincidencias = computed(() => buscarCoincidencias(busqueda.value, idx.value))
const indiceCoincidencia = ref(-1)
watch(busqueda, () => { indiceCoincidencia.value = -1 })
function siguienteCoincidencia(e) {
    e?.preventDefault?.()
    const lista = coincidencias.value
    if (!lista.length) return
    detenerTodo()
    indiceCoincidencia.value = (indiceCoincidencia.value + 1) % lista.length
    seleccion.value = lista[indiceCoincidencia.value].sel
}
const textoCuenta = computed(() => {
    const n = coincidencias.value.length
    if (busqueda.value.trim().length < 2) return null
    if (!n) return tr('Sin coincidencias')
    const i = indiceCoincidencia.value
    return i >= 0 ? tr`${i + 1} de ${n} · Enter` : tr`${n} ${n === 1 ? tr('coincidencia') : tr('coincidencias')} · Enter`
})

function elegir(sel) {
    seleccion.value = sel
}

// Al abrir se elige la visita más reciente: el panel muestra de una vez qué cambió.
function elegirUltima() {
    const vs = idx.value.visitas
    seleccion.value = vs.length ? { tipo: 'visita', id: vs[vs.length - 1].id } : null
}

function pasoVisita(d) {
    const vs = idx.value.visitas
    if (!vs.length) return
    const actual = seleccion.value?.tipo === 'visita' ? idx.value.visitaPorId.get(seleccion.value.id)?.indice ?? -1 : -1
    const k = actual < 0 ? (d > 0 ? 0 : vs.length - 1) : Math.max(0, Math.min(vs.length - 1, actual + d))
    seleccion.value = { tipo: 'visita', id: vs[k].id }
}

function detenerTodo() {
    linea.value?.detener?.()
    mapaRef.value?.detener?.()
}

function onKey(e) {
    if (e.target?.closest?.('input, textarea, select, [contenteditable="true"]')) return
    if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
        e.preventDefault()
        detenerTodo()
        pasoVisita(e.key === 'ArrowRight' ? 1 : -1)
    } else if (e.key === 'Escape') {
        detenerTodo()
        seleccion.value = null
    } else if (modo.value === 'linea' && (e.key === '+' || e.key === '=')) {
        e.preventDefault(); linea.value?.zoomTeclado(1)
    } else if (modo.value === 'linea' && (e.key === '-' || e.key === '_')) {
        e.preventDefault(); linea.value?.zoomTeclado(-1)
    } else if (modo.value === 'linea' && e.key === '0') {
        e.preventDefault(); linea.value?.zoomTeclado(0)
    }
}

// ── Acciones que se conservan del mapa de antes ──────────────────────
function abrirConsulta(id) {
    router.visit(route('v2.consultations.show', id))
}
function descargar(resultId) {
    window.open(route('clinical.results.download', resultId), '_blank')
}
function resumenIa(raw) {
    if (openLabSummary && raw) openLabSummary(raw)
}
function verBiosenal(study) {
    if (openBiosignalViewerFn && study) openBiosignalViewerFn(study)
}

// ── Pantalla completa ────────────────────────────────────────────────
async function toggleFullscreen() {
    if (!document.fullscreenElement) await wrapper.value?.requestFullscreen?.()
    else await document.exitFullscreen?.()
}
function onFullscreenChange() {
    isFullscreen.value = document.fullscreenElement === wrapper.value
}

let ro = null
onMounted(() => {
    elegirUltima()
    document.addEventListener('fullscreenchange', onFullscreenChange)
    nextTick(() => {
        if (wrapper.value) {
            ancho.value = wrapper.value.clientWidth || ancho.value
            ro = new ResizeObserver(() => { ancho.value = wrapper.value?.clientWidth || ancho.value })
            ro.observe(wrapper.value)
            // Las flechas funcionan desde que se abre, sin mover la página.
            wrapper.value.focus({ preventScroll: true })
        }
    })
})
onUnmounted(() => {
    ro?.disconnect()
    document.removeEventListener('fullscreenchange', onFullscreenChange)
})

watch(() => props.graphData, () => { elegirUltima() })
watch(modo, () => { detenerTodo() })
</script>

<template>
    <div
        ref="wrapper"
        class="mc"
        :class="{ 'mc--abajo': panelAbajo, 'mc--ancho': ancho >= 1100, 'is-fullscreen': isFullscreen }"
        tabindex="0"
        role="region"
        aria-label="Mapa clínico"
        @keydown="onKey"
    >
        <div class="mc-barra">
            <div class="mc-modos" role="group" aria-label="Vista del mapa clínico">
                <button type="button" :aria-pressed="modo === 'linea'" @click="modo = 'linea'">Línea de tiempo</button>
                <button type="button" :aria-pressed="modo === 'mapa'" @click="modo = 'mapa'">Mapa</button>
            </div>
            <label class="mc-buscar">
                <v-icon size="18" icon="mdi-magnify" class="mc-buscar-ico" />
                <input
                    v-model="busqueda"
                    type="search"
                    placeholder="Buscar medicamento, estudio o diagnóstico"
                    aria-label="Buscar en el mapa clínico"
                    @keydown.enter="siguienteCoincidencia"
                >
                <span v-if="textoCuenta" class="mc-cuenta">{{ textoCuenta }}</span>
            </label>
            <v-btn
                :icon="isFullscreen ? 'mdi-fullscreen-exit' : 'mdi-fullscreen'"
                size="small"
                variant="text"
                :title="isFullscreen ? 'Salir de pantalla completa' : 'Pantalla completa'"
                :aria-label="isFullscreen ? 'Salir de pantalla completa' : 'Pantalla completa'"
                @click="toggleFullscreen"
            />
        </div>

        <p v-if="restringido" class="mc-restringido">
            Solo ves las consultas que tú registraste: diagnósticos, tratamiento y signos salen de ellas.
        </p>

        <v-alert v-if="!hayMapa" type="info" variant="tonal" class="ma-2">
            El mapa clínico necesita datos nuevos. Recarga la página para verlo.
        </v-alert>

        <div v-else-if="vacio" class="mc-vacio">
            <v-icon size="40" icon="mdi-timeline-outline" class="mb-2" />
            <div class="text-body-1">Todavía no hay consultas, estudios ni signos para dibujar el mapa.</div>
            <div class="text-body-2 mc-vacio-sub">Aparecerán aquí en cuanto se registre la primera consulta.</div>
        </div>

        <div v-else class="mc-cuerpo">
            <div class="mc-principal">
                <LineaDeTiempo
                    v-if="modo === 'linea'"
                    ref="linea"
                    :idx="idx"
                    :seleccion="seleccion"
                    :busqueda="busqueda"
                    :angosto="angosto"
                    @elegir="elegir"
                />
                <MapaRelaciones
                    v-else
                    ref="mapaRef"
                    :idx="idx"
                    :seleccion="seleccion"
                    :busqueda="busqueda"
                    :angosto="angosto"
                    @elegir="elegir"
                />
            </div>
            <aside class="mc-panel" aria-label="Detalle">
                <PanelDetalle
                    :seleccion="seleccion"
                    :idx="idx"
                    :nodo-por-id="nodoPorId"
                    :biosignal-studies="biosignalStudies"
                    :puede-resumen="!!openLabSummary"
                    :puede-biosenal="!!openBiosignalViewerFn"
                    @elegir="(s) => { detenerTodo(); elegir(s) }"
                    @abrir-consulta="abrirConsulta"
                    @descargar="descargar"
                    @resumen="resumenIa"
                    @ver-biosenal="verBiosenal"
                />
            </aside>
        </div>
    </div>
</template>

<style scoped>
.mc {
    --acento: var(--v-theme-primary);
    --tinta: var(--v-theme-on-surface);
    position: relative;
    padding: 12px 8px 16px;
    outline: none;
    background: rgb(var(--v-theme-surface));
    color: rgb(var(--tinta));
    border-radius: 12px;
    font-size: 15px;
    line-height: 1.45;
}
.mc.is-fullscreen { height: 100vh; overflow: auto; border-radius: 0; padding: 20px; }

.mc-barra { display: flex; flex-wrap: wrap; gap: 10px 12px; align-items: center; margin-bottom: 14px; }
.mc-modos { display: flex; gap: 4px; padding: 4px; border-radius: 999px; background: rgba(var(--tinta), 0.06); }
.mc-modos button {
    min-height: 36px; padding: 0 16px; border: 0; border-radius: 999px; background: transparent; cursor: pointer;
    font: inherit; font-size: 14px; color: rgba(var(--tinta), 0.72);
}
.mc-modos button[aria-pressed='true'] {
    background: rgb(var(--v-theme-surface)); color: rgb(var(--tinta)); font-weight: 600; box-shadow: 0 1px 2px rgba(0, 0, 0, 0.14);
}
.mc-buscar {
    flex: 1 1 260px; min-width: 0; display: flex; align-items: center; gap: 8px; padding: 0 14px; min-height: 40px;
    border-radius: 999px; background: rgba(var(--tinta), 0.05);
}
.mc-buscar:focus-within { box-shadow: 0 0 0 1.5px rgb(var(--acento)); }
.mc-buscar-ico { color: rgba(var(--tinta), 0.5); }
.mc-buscar input { flex: 1; min-width: 0; border: 0; outline: 0; background: transparent; font: inherit; font-size: 14px; color: rgb(var(--tinta)); }
.mc-buscar input::placeholder { color: rgba(var(--tinta), 0.5); }
.mc-cuenta { flex: none; font-size: 12.5px; color: rgba(var(--tinta), 0.6); white-space: nowrap; }

.mc-restringido {
    margin: -4px 0 12px; padding: 8px 12px; border-radius: 10px; font-size: 13px;
    background: rgba(var(--tinta), 0.04); color: rgba(var(--tinta), 0.7);
}

.mc-cuerpo { display: grid; grid-template-columns: minmax(0, 1fr) 272px; gap: 20px; align-items: start; }
.mc--ancho .mc-cuerpo { grid-template-columns: minmax(0, 1fr) 320px; gap: 28px; }
.mc-principal { min-width: 0; }
.mc-panel { position: sticky; top: 16px; min-width: 0; }
.mc--abajo .mc-cuerpo { grid-template-columns: minmax(0, 1fr); gap: 16px; }
.mc--abajo .mc-panel { position: static; }

.mc-vacio {
    display: flex; flex-direction: column; align-items: center; text-align: center; padding: 48px 16px;
    color: rgba(var(--tinta), 0.7);
}
.mc-vacio-sub { color: rgba(var(--tinta), 0.55); margin-top: 4px; }
</style>

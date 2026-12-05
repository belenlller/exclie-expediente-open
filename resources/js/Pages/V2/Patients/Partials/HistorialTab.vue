<script setup>
/**
 * Historial del paciente como línea de tiempo (rediseño del 28-nov-2026).
 *
 * La fecha es el eje: columna de fecha, riel delgado y un nodo por evento. El tipo se distingue por
 * la forma del nodo (consulta: lleno; laboratorio: aro; estudio: cuadro), no por el color; el rojo
 * queda para avisos (valor fuera de rango, estudio que no se pudo leer). La receta y lo ligado a una
 * consulta cuelgan de ella. Elegir un evento lo abre a la derecha (lo pinta Show.vue) y con las
 * flechas se recorre la historia. El «Mapa clínico» sigue montando ClinicalGraph.vue tal cual.
 */
import { computed, ref, reactive, provide, defineAsyncComponent, nextTick } from 'vue'
import axios from 'axios'
import { markdownSeguro } from '@/Utils/htmlSeguro'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { leerFecha, mesCorto, horaCorta, haceCuanto, claveEvento, fechaLegible } from '@/Components/V2/Expediente/fechas'
import { armarRenglones, ligaSegura } from '@/Components/V2/Expediente/lineaDeTiempo'

const ClinicalGraph = defineAsyncComponent(() =>
    import('@/Pages/V2/Patients/Partials/ClinicalGraph.vue')
)

const props = defineProps({
    timeline: { type: Object, required: true },
    patient: { type: Object, required: true },
    permissions: { type: Object, default: () => ({}) },
    biosignalStudies: { type: Array, default: () => [] },
    resultFlags: { type: Object, default: () => ({}) },
    selectedKey: { type: String, default: null },
})

const emit = defineEmits(['open-biosignal-viewer', 'select', 'iniciar-consulta'])

const authUserId = computed(() => props.permissions?.auth_user_id)

function isOwnConsultation(event) {
    return event.raw?.created_by_user_id === authUserId.value
}

// --- Lista o mapa clínico ---
const viewMode = ref('list')
const graphData = ref(null)
const graphLoading = ref(false)
const graphError = ref(null)

async function loadGraphData() {
    if (graphData.value) return
    graphLoading.value = true
    graphError.value = null
    try {
        const response = await axios.get(route('v2.patients.graph-data', props.patient.id))
        graphData.value = response.data
    } catch (e) {
        graphError.value = e?.response?.data?.message || 'Error al cargar datos del grafo.'
    } finally {
        graphLoading.value = false
    }
}

function alternarMapa() {
    viewMode.value = viewMode.value === 'list' ? 'graph' : 'list'
    if (viewMode.value === 'graph') loadGraphData()
}

// --- Filtros por tipo, con su cuenta ---
const timelineFilter = ref('all')
const TIPOS = [
    { value: 'consultation', label: 'Consultas' },
    { value: 'result', label: 'Laboratorio' },
    { value: 'biosignal', label: 'Bioseñales' },
    { value: 'radiology', label: 'Radiología' },
]
const counts = computed(() => props.timeline?.counts || {})
const filtros = computed(() => TIPOS.filter((t) => (counts.value[t.value] || 0) > 0))

const todos = computed(() => (props.timeline?.groups || []).flatMap((g) => g.events || []))
const hayDelTipo = computed(() => timelineFilter.value === 'all' || todos.value.some((e) => e.type === timelineFilter.value))

// Lo que cuelga de cada consulta cuando la liga existe (consultation_id).
const ligadosPorConsulta = computed(() => {
    const map = {}
    for (const e of todos.value) {
        const pid = e.parent_consultation_id
        if (e.type !== 'consultation' && pid) (map[pid] ||= []).push(e)
    }
    return map
})

// Receta, órdenes y nota quirúrgica: la cuenta despliega los nombres (antes eran chips a la vista).
function ligas(e) {
    if (e.type !== 'consultation') return []
    const out = []
    const hijos = e.children || []
    const rx = hijos.filter((c) => c.type === 'prescription').length
    if (rx) out.push({ key: 'rx', texto: `Receta · ${rx} ${rx === 1 ? 'medicamento' : 'medicamentos'}`, despliega: true })
    const ordenes = hijos.filter((c) => c.type === 'study_order').length
    if (ordenes) out.push({ key: 'ord', texto: `Orden de estudios · ${ordenes}`, despliega: true })
    if (hijos.some((c) => c.type === 'surgical_note')) out.push({ key: 'qx', texto: 'Nota quirúrgica', despliega: true })
    const ligados = ligadosPorConsulta.value[e.id] || []
    const porTipo = [
        ['result', (n) => `Laboratorio · ${n} ${n === 1 ? 'resultado' : 'resultados'}`],
        ['radiology', (n) => `Estudio de imagen · ${n}`],
        ['biosignal', (n) => `Bioseñales · ${n}`],
    ]
    for (const [tipo, texto] of porTipo) {
        const items = ligados.filter((x) => x.type === tipo)
        if (items.length) out.push({ key: tipo, texto: texto(items.length), destino: items[0] })
    }
    return out
}

const ETIQUETA_HIJO = { prescription: 'Receta', study_order: 'Orden', surgical_note: 'Nota quirúrgica' }
const desplegadas = reactive(new Set())
function alternarHijos(e) {
    if (desplegadas.has(e.id)) desplegadas.delete(e.id)
    else desplegadas.add(e.id)
}
function hijosLegibles(e) {
    return (e.children || []).map((c) => ({
        tipo: ETIQUETA_HIJO[c.type] || 'Indicación',
        texto: c.type === 'surgical_note' ? (c.detail || 'Nota quirúrgica') : c.label,
        detalle: c.type === 'surgical_note' ? null : c.detail,
    }))
}

// --- Años anteriores plegados ---
const anteriores = ref(false)

// Renglones de la línea de tiempo (hoy, meses, periodos sin visitas, eventos, años anteriores): lineaDeTiempo.js.
const renglones = computed(() => armarRenglones(todos.value, { filtro: timelineFilter.value, anteriores: anteriores.value }))

const eventosEnLista = computed(() => renglones.value.filter((r) => r.tipo === 'ev'))

const ultimaVisita = computed(() => {
    const c = todos.value.find((e) => e.type === 'consultation')
    return c ? haceCuanto(leerFecha(c.date)) : null
})

// --- Datos de cada renglón ---
function tituloConsulta(e) {
    return e.reason || null
}

function metaConsulta(e) {
    const tipo = e.visit_kind === 'PRIMERA_VEZ' ? 'Primera vez' : 'Subsecuente'
    const especialidad = (e.title || '').match(/\(([^)]+)\)\s*$/)?.[1]
    return [
        especialidad ? `${tipo} · ${especialidad.toLowerCase()}` : tipo,
        e.subtitle,
        isOwnConsultation(e) ? null : 'solo lectura',
    ].filter(Boolean).join(' · ')
}

function diagnosticos(e) {
    const dx = [...(e.badges || [])].sort((a, b) => Number(b.is_primary) - Number(a.is_primary))
    return { texto: dx.map((d) => d.description).filter(Boolean).join(' · ') }
}

function tituloEvento(e) {
    if (e.type === 'biosignal') return (e.title || '').replace(/^Bioseñal:\s*/, '') || 'Registro de bioseñales'
    if (e.type === 'radiology') return (e.title || '').replace(/^Radiología:\s*/, '') || 'Estudio de imagen'
    return e.title || 'Resultado'
}

function metaEvento(e) {
    if (e.type === 'result') return ['Laboratorio', e.subtitle].filter(Boolean).join(' · ')
    if (e.type === 'biosignal') return ['Bioseñales', e.subtitle].filter(Boolean).join(' · ')
    if (e.type === 'radiology') return ['Estudio de imagen', e.subtitle].filter(Boolean).join(' · ')
    return e.subtitle || ''
}

const ESTADO_BIO = { processing: 'Procesando', pending: 'Pendiente', failed: 'No se pudo leer' }

function aviso(e) {
    if (e.type === 'result') {
        const f = props.resultFlags?.[e.id]
        if (f === 'alto') return 'Valor alto, fuera de rango'
        if (f === 'bajo') return 'Valor bajo, fuera de rango'
    }
    if (e.type === 'biosignal' && e.raw?.status === 'failed') return 'No se pudo leer'
    return null
}

// Lo que lee el lector de pantalla en el botón de cada renglón.
function etiqueta(r) {
    const e = r.e
    const titulo = e.type === 'consultation' ? (tituloConsulta(e) || 'Consulta sin motivo registrado') : tituloEvento(e)
    const meta = e.type === 'consultation' ? metaConsulta(e) : metaEvento(e)
    const hora = horaCorta(e.date)
    return [fechaLegible(r.fecha) + (hora ? ` ${hora}` : ''), titulo, meta, aviso(e)].filter(Boolean).join('. ')
}

// Resultado: el archivo se descarga por la ruta protegida; si solo tiene liga, se abre la liga (solo http/https).
function archivoDe(e) {
    return e.type === 'result' && e.raw?.file ? route('clinical.results.download', e.id) : null
}
function ligaDe(e) {
    return e.type === 'result' && !e.raw?.file ? ligaSegura(e.raw?.link) : null
}

function nodo(e) {
    if (e.type === 'consultation') return e.visit_kind === 'PRIMERA_VEZ' ? 'nodo--consulta nodo--primera' : 'nodo--consulta'
    if (e.type === 'result') return 'nodo--lab'
    return 'nodo--estudio'
}

// --- Selección y teclado ---
// Elementos de cada renglón (no reactivo: solo sirve para enfocar y desplazar).
const filas = {}
function registrarFila(key, el) {
    if (el) filas[key] = el
    else delete filas[key]
}

function elegir(e) {
    emit('select', e)
}

function irA(destino) {
    if (destino.type !== 'consultation') timelineFilter.value = 'all'
    elegir(destino)
    nextTick(() => filas[claveEvento(destino)]?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }))
}

function moverSeleccion(paso) {
    const lista = eventosEnLista.value
    if (!lista.length) return null
    const i = lista.findIndex((r) => r.key === props.selectedKey)
    const siguiente = lista[Math.min(lista.length - 1, Math.max(0, (i < 0 ? (paso > 0 ? -1 : lista.length) : i) + paso))]
    if (!siguiente) return null
    elegir(siguiente.e)
    nextTick(() => {
        const el = filas[siguiente.key]
        el?.focus({ preventScroll: true })
        el?.scrollIntoView({ block: 'nearest', behavior: 'smooth' })
    })
    return siguiente.e
}

// Enter y Espacio ya los atiende el <button>; aquí solo las flechas.
function alTeclear(ev) {
    if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
        ev.preventDefault()
        moverSeleccion(ev.key === 'ArrowDown' ? 1 : -1)
    }
}

defineExpose({ moverSeleccion })

function abrirBiosenal(raw) {
    const fullStudy = props.biosignalStudies.find((s) => s.id === raw.id)
    if (fullStudy) emit('open-biosignal-viewer', fullStudy)
}

function canSummarizeResult(raw) {
    if (!raw) return false
    if (raw.result_text) return true
    const file = raw.file || {}
    const mime = (file.mime_type || '').toLowerCase()
    if (mime && ['application/pdf', 'application/octet-stream'].includes(mime)) return true
    const names = [file.original_name, file.path].filter(Boolean).map((v) => String(v).toLowerCase())
    return names.some((v) => v.endsWith('.pdf'))
}

// --- Resumen con IA (también lo usa ClinicalGraph por inject) ---
const aiSummaryVisible = ref(false)
const aiSummaryLoading = ref(false)
// El texto de la IA se guarda en caché y lo ven otros usuarios: se pinta con markdownSeguro (escapa y luego da formato).
const aiSummaryContent = ref('')
const aiSummaryError = ref(null)
const aiSummaryTitle = ref('')
const aiSummaryModel = ref('Gemini')

async function openLabSummary(raw) {
    if (!canSummarizeResult(raw)) {
        aiSummaryError.value = 'Este resultado no tiene un archivo compatible para IA.'
        aiSummaryVisible.value = true
        return
    }
    aiSummaryTitle.value = raw.title || 'Resultado'
    aiSummaryVisible.value = true
    aiSummaryLoading.value = true
    aiSummaryError.value = null
    aiSummaryContent.value = ''
    aiSummaryModel.value = 'Gemini'
    try {
        const response = await axios.post(route('clinical.results.ai-summary', raw.id))
        if (response.data?.success) {
            aiSummaryContent.value = response.data.summary
            aiSummaryModel.value = response.data.model || 'Gemini'
        } else {
            aiSummaryError.value = response.data?.error || 'La IA no pudo generar el resumen.'
        }
    } catch (error) {
        aiSummaryError.value = error?.response?.data?.error || 'Error al comunicarse con el servicio de IA.'
    } finally {
        aiSummaryLoading.value = false
    }
}

provide('openLabSummary', openLabSummary)
provide('openBiosignalViewer', abrirBiosenal)
</script>

<template>
    <div class="hist">
        <!-- Filtros por tipo y cambio a mapa clínico -->
        <div class="hist__barra">
            <template v-if="viewMode === 'list'">
                <button
                    type="button"
                    class="hist__chip"
                    :aria-pressed="timelineFilter === 'all'"
                    @click="timelineFilter = 'all'"
                >Todo</button>
                <button
                    v-for="f in filtros"
                    :key="f.value"
                    type="button"
                    class="hist__chip"
                    :aria-pressed="timelineFilter === f.value"
                    @click="timelineFilter = f.value"
                >{{ f.label }} · {{ counts[f.value] }}</button>
            </template>
            <v-btn
                variant="text"
                color="primary"
                size="small"
                class="hist__alt text-none"
                :prepend-icon="viewMode === 'list' ? 'mdi-chart-timeline-variant' : 'mdi-format-list-bulleted'"
                @click="alternarMapa"
            >{{ viewMode === 'list' ? 'Mapa clínico' : 'Ver como lista' }}</v-btn>
        </div>

        <!-- Mapa clínico (ClinicalGraph, sin cambios) -->
        <template v-if="viewMode === 'graph'">
            <div v-if="graphLoading" class="text-center py-12">
                <v-progress-circular indeterminate color="primary" size="48" />
                <div class="text-body-2 text-medium-emphasis mt-4">Cargando mapa clínico…</div>
            </div>
            <v-alert v-else-if="graphError" type="error" variant="tonal" class="ma-3">{{ graphError }}</v-alert>
            <ClinicalGraph
                v-else-if="graphData"
                :graph-data="graphData"
                :patient="patient"
                :permissions="permissions"
                :biosignal-studies="biosignalStudies"
            />
        </template>

        <!-- Línea de tiempo -->
        <template v-else>
            <EmptyState
                v-if="!hayDelTipo"
                icon="mdi-timeline-outline"
                title="No hay eventos de este tipo"
            />
            <ol class="riel" aria-label="Línea de tiempo del paciente">
                <template v-for="r in renglones" :key="r.key">
                    <li v-if="r.tipo === 'hoy'" class="fila fila--hoy">
                        <span class="fila__fecha"><b>Hoy</b></span>
                        <span class="nodo nodo--hoy" aria-hidden="true" />
                        <span class="fila__cuerpo">
                            <button type="button" class="enlace" @click="emit('iniciar-consulta')">Iniciar la consulta de hoy</button>
                            <small v-if="ultimaVisita">Última visita {{ ultimaVisita }}</small>
                            <small v-else-if="!todos.length">Aún no hay nada en el historial de este paciente</small>
                        </span>
                    </li>

                    <li v-else-if="r.tipo === 'mes'" class="fila fila--mes">
                        <span /><span />
                        <span class="fila__cuerpo">{{ r.texto }}</span>
                    </li>

                    <li v-else-if="r.tipo === 'pausa'" class="fila fila--pausa">
                        <span /><span class="nodo nodo--pausa" aria-hidden="true" />
                        <span class="fila__cuerpo">{{ r.texto }}</span>
                    </li>

                    <li v-else-if="r.tipo === 'antes'" class="fila fila--antes">
                        <span /><span class="nodo nodo--antes" aria-hidden="true" />
                        <span class="fila__cuerpo">
                            <button type="button" class="enlace" @click="anteriores = true">{{ r.texto }}</button>
                        </span>
                    </li>

                    <!--
                        Evento: el renglón es un elemento de lista. Lo elige un <button> que se estira sobre todo el
                        renglón (sin anidar controles); las ligas y los botones de acción van encima, como hermanos.
                    -->
                    <li
                        v-else
                        class="fila fila--evento"
                        :class="{ 'fila--elegida': selectedKey === r.key }"
                    >
                        <button
                            :ref="(el) => registrarFila(r.key, el)"
                            type="button"
                            class="fila__elegir"
                            :aria-label="etiqueta(r)"
                            :aria-current="selectedKey === r.key ? 'true' : undefined"
                            @click="elegir(r.e)"
                            @keydown="alTeclear($event)"
                        />
                        <span class="fila__fecha" aria-hidden="true">
                            <template v-if="!r.mismoDia"><b class="num">{{ r.fecha.getDate() }}</b>{{ mesCorto(r.fecha) }}</template>
                            <i v-if="horaCorta(r.e.date)" class="num">{{ horaCorta(r.e.date) }}</i>
                        </span>
                        <span class="nodo" :class="nodo(r.e)" aria-hidden="true" />
                        <span class="fila__cuerpo">
                            <!-- Consulta -->
                            <template v-if="r.e.type === 'consultation'">
                                <b v-if="tituloConsulta(r.e)" class="fila__titulo" aria-hidden="true">{{ tituloConsulta(r.e) }}</b>
                                <b v-else class="fila__titulo fila__titulo--tenue" aria-hidden="true">Consulta sin motivo registrado</b>
                                <small aria-hidden="true">{{ metaConsulta(r.e) }}</small>
                                <small v-if="diagnosticos(r.e).texto" class="fila__dx">{{ diagnosticos(r.e).texto }}</small>
                                <span v-if="ligas(r.e).length" class="fila__ligas">
                                    <template v-for="l in ligas(r.e)" :key="l.key">
                                        <button
                                            v-if="l.despliega"
                                            type="button"
                                            class="enlace"
                                            :aria-expanded="desplegadas.has(r.e.id) ? 'true' : 'false'"
                                            :aria-controls="`hijos_${r.e.id}`"
                                            @click="alternarHijos(r.e)"
                                        >{{ l.texto }}</button>
                                        <button v-else type="button" class="enlace" @click="irA(l.destino)">{{ l.texto }}</button>
                                    </template>
                                </span>
                                <ul v-if="desplegadas.has(r.e.id)" :id="`hijos_${r.e.id}`" class="fila__hijos">
                                    <li v-for="(h, i) in hijosLegibles(r.e)" :key="i">
                                        <span class="fila__hijo-tipo">{{ h.tipo }}</span> {{ h.texto }}<small v-if="h.detalle"> · {{ h.detalle }}</small>
                                    </li>
                                </ul>
                            </template>

                            <!-- Laboratorio, bioseñales y radiología -->
                            <template v-else>
                                <span class="fila__linea" aria-hidden="true">
                                    <b class="fila__titulo">{{ tituloEvento(r.e) }}</b>
                                    <span v-if="aviso(r.e)" class="fila__aviso">{{ aviso(r.e) }}</span>
                                    <span v-else-if="r.e.type === 'biosignal' && ESTADO_BIO[r.e.raw?.status]" class="fila__estado">{{ ESTADO_BIO[r.e.raw?.status] }}</span>
                                </span>
                                <small aria-hidden="true">{{ metaEvento(r.e) }}</small>
                            </template>
                        </span>
                        <span v-if="r.e.type === 'result' || (r.e.type === 'biosignal' && r.e.raw?.status === 'ready')" class="fila__acciones">
                            <v-btn
                                v-if="archivoDe(r.e)"
                                variant="text"
                                size="small"
                                icon="mdi-paperclip"
                                :href="archivoDe(r.e)"
                                target="_blank"
                                :aria-label="`Abrir el archivo de ${tituloEvento(r.e)}`"
                            />
                            <v-btn
                                v-else-if="ligaDe(r.e)"
                                variant="text"
                                size="small"
                                icon="mdi-link-variant"
                                :href="ligaDe(r.e)"
                                target="_blank"
                                rel="noopener noreferrer"
                                :aria-label="`Abrir la liga de ${tituloEvento(r.e)}`"
                            />
                            <v-btn
                                v-if="r.e.type === 'result' && canSummarizeResult(r.e.raw)"
                                variant="text"
                                size="small"
                                :icon="r.e.has_ai_summary ? 'mdi-auto-fix' : 'mdi-creation'"
                                :aria-label="`Resumen con IA de ${tituloEvento(r.e)}`"
                                @click="openLabSummary(r.e.raw)"
                            />
                            <v-btn
                                v-if="r.e.type === 'biosignal'"
                                variant="text"
                                size="small"
                                icon="mdi-chart-line"
                                aria-label="Abrir en el visor de bioseñales"
                                @click="abrirBiosenal(r.e.raw)"
                            />
                        </span>
                    </li>
                </template>
            </ol>
        </template>

        <!-- Resumen con IA -->
        <v-dialog v-model="aiSummaryVisible" max-width="700" scrollable>
            <v-card rounded="xl">
                <v-card-title class="d-flex align-center ga-2 pa-4">
                    <v-icon size="22">mdi-auto-fix</v-icon>
                    <span>Resumen IA · {{ aiSummaryTitle }}</span>
                    <v-spacer />
                    <v-btn icon="mdi-close" variant="text" size="small" aria-label="Cerrar" @click="aiSummaryVisible = false" />
                </v-card-title>
                <v-divider />
                <v-card-text class="pa-4">
                    <div v-if="aiSummaryLoading" class="text-center py-8">
                        <v-progress-circular indeterminate color="primary" size="48" />
                        <div class="text-body-2 text-medium-emphasis mt-4">Generando resumen con {{ aiSummaryModel }}…</div>
                    </div>
                    <v-alert v-else-if="aiSummaryError" type="error" variant="tonal" rounded="lg">{{ aiSummaryError }}</v-alert>
                    <div v-else-if="aiSummaryContent">
                        <div class="ai-summary-content" v-html="markdownSeguro(aiSummaryContent)" />
                        <v-divider class="my-3" />
                        <div class="text-caption text-medium-emphasis font-italic">
                            Generado con {{ aiSummaryModel }}. Esta interpretación es un apoyo y no reemplaza el juicio del médico tratante.
                        </div>
                    </div>
                </v-card-text>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
.hist { --linea: rgb(var(--v-theme-outline-variant)); --tenue: rgba(var(--v-theme-on-surface), 0.5); --suave: rgba(var(--v-theme-on-surface), 0.66); }
.hist__barra { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0 0 16px; }
.hist__alt { margin-left: auto; }
.hist__chip {
    padding: 6px 14px; border-radius: 999px; border: 1px solid var(--linea); color: var(--suave); font-size: 14px;
    background: transparent; cursor: pointer; transition: background-color 200ms, color 200ms, border-color 200ms;
}
.hist__chip:hover { color: rgb(var(--v-theme-on-surface)); }
.hist__chip[aria-pressed='true'] {
    background: rgba(var(--v-theme-primary), 0.12); color: rgb(var(--v-theme-primary));
    border-color: transparent; font-weight: 600;
}
.hist :deep(.v-btn) { letter-spacing: 0; }
.hist__chip:focus-visible, .enlace:focus-visible, .fila__elegir:focus-visible { outline: 2px solid rgb(var(--v-theme-primary)); outline-offset: 2px; }

.riel { list-style: none; margin: 0; padding: 0; position: relative; }
.riel::before { content: ''; position: absolute; left: 99px; top: 22px; bottom: 22px; width: 1.5px; background: var(--linea); }
.fila { display: grid; grid-template-columns: 64px 24px minmax(0, 1fr) auto; column-gap: 12px; padding: 10px 12px; border-radius: 14px; position: relative; }
.fila__fecha { text-align: right; color: var(--suave); font-size: 13px; line-height: 1.3; padding-top: 1px; }
.fila__fecha b { font-size: 15px; font-weight: 650; color: rgb(var(--v-theme-on-surface)); margin-right: 4px; }
.fila__fecha i { display: block; font-style: normal; color: var(--tenue); font-size: 12px; }
.fila__cuerpo { min-width: 0; display: flex; flex-direction: column; align-items: flex-start; }
.fila__cuerpo small { display: block; color: var(--suave); margin-top: 1px; font-size: 13.5px; line-height: 1.4; }
.fila__titulo { font-weight: 600; color: rgb(var(--v-theme-on-surface)); }
.fila__titulo--tenue { color: var(--suave); font-weight: 500; font-style: italic; }
.fila__linea { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 10px; }
.fila__dx { max-width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.fila__aviso { font-size: 12.5px; color: rgb(var(--v-theme-error)); font-weight: 600; white-space: nowrap; }
.fila__aviso::before { content: ''; display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: rgb(var(--v-theme-error)); margin-right: 6px; vertical-align: 1px; }
.fila__estado { font-size: 12.5px; color: var(--suave); }
.fila__ligas { display: flex; flex-wrap: wrap; gap: 4px 16px; margin-top: 6px; }
.fila__ligas .enlace { font-size: 13px; }
.fila__ligas .enlace::before { content: '↳'; color: var(--tenue); margin-right: 5px; font-weight: 400; }
.fila__acciones { display: flex; align-items: flex-start; gap: 2px; margin-top: -6px; }

.enlace { color: rgb(var(--v-theme-primary)); font-weight: 600; background: none; border: 0; padding: 0; cursor: pointer; text-align: left; font: inherit; font-weight: 600; }
.enlace:hover { text-decoration: underline; }

.fila--evento { transition: background-color 200ms; }
.fila--evento:hover { background: rgba(var(--v-theme-on-surface), 0.04); }
/* Botón de selección estirado sobre el renglón; ligas y acciones quedan encima y siguen siendo clicables. */
.fila__elegir { position: absolute; inset: 0; z-index: 1; width: 100%; border: 0; padding: 0; margin: 0; border-radius: 14px; background: transparent; cursor: pointer; }
.fila__ligas, .fila__acciones, .fila__hijos { position: relative; z-index: 2; }
/* Tono de contenedor del tema, rebajado: suave en claro y legible en oscuro (muestra: --acento-suave). */
.fila--elegida, .fila--elegida:hover { background: rgba(var(--v-theme-primary-container), 0.45); }
.fila__hijos { list-style: none; margin: 6px 0 0; padding: 8px 12px; border-left: 2px solid var(--linea); font-size: 13.5px; }
.fila__hijos li { padding: 2px 0; }
.fila__hijos small { color: var(--suave); }
.fila__hijo-tipo { color: var(--suave); font-size: 12px; text-transform: uppercase; letter-spacing: 0.04em; margin-right: 4px; }
.fila--elegida .nodo { transform: scale(1.15); box-shadow: 0 0 0 4px rgb(var(--v-theme-surface)); }
.fila--mes { padding-top: 20px; padding-bottom: 4px; }
.fila--mes .fila__cuerpo { font-size: 12px; letter-spacing: 0.06em; text-transform: uppercase; color: var(--tenue); font-weight: 600; }
.fila--pausa { padding-top: 12px; padding-bottom: 12px; }
.fila--pausa .fila__cuerpo { color: var(--tenue); font-size: 13.5px; justify-content: center; }
.fila--hoy .fila__fecha b { margin: 0; }

.nodo {
    justify-self: center; margin-top: 5px; width: 11px; height: 11px; border-radius: 50%; position: relative; z-index: 1;
    background: rgb(var(--v-theme-surface)); border: 2px solid rgba(var(--v-theme-on-surface), 0.32);
    transition: transform 200ms, box-shadow 200ms;
}
.nodo--consulta { background: rgb(var(--v-theme-primary)); border-color: rgb(var(--v-theme-primary)); }
.nodo--primera { box-shadow: 0 0 0 3px rgb(var(--v-theme-primary-container)); }
.nodo--lab { border-color: rgb(var(--v-theme-primary)); }
.nodo--estudio { border-radius: 3px; }
.nodo--hoy { width: 13px; height: 13px; margin-top: 4px; border-color: rgb(var(--v-theme-primary)); box-shadow: 0 0 0 4px rgb(var(--v-theme-primary-container)); }
.nodo--pausa {
    width: 9px; height: 24px; margin-top: 0; border: 0; border-radius: 0;
    background: radial-gradient(circle, rgba(var(--v-theme-on-surface), 0.3) 1.3px, transparent 1.7px) center / 9px 8px repeat-y rgb(var(--v-theme-surface));
}
.nodo--antes { width: 7px; height: 7px; margin-top: 7px; background: rgba(var(--v-theme-on-surface), 0.3); border: 0; }
.num { font-variant-numeric: tabular-nums; }

.ai-summary-content :deep(ul) { padding-left: 20px; margin: 8px 0; }
.ai-summary-content :deep(li) { margin-bottom: 4px; }
.ai-summary-content :deep(h2), .ai-summary-content :deep(h3) { margin-top: 16px; margin-bottom: 8px; }

@media (max-width: 600px) {
    .fila { grid-template-columns: 48px 18px minmax(0, 1fr) auto; column-gap: 8px; padding: 10px 6px; }
    .riel::before { left: 71px; }
}
@media (prefers-reduced-motion: reduce) {
    .hist *, .hist *::before { transition: none !important; animation: none !important; }
}
</style>

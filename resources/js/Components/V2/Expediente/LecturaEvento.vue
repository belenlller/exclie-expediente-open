<script setup>
/**
 * Leer sin salir del expediente: el evento elegido en la línea de tiempo se abre aquí, en el lugar
 * del resumen clínico. Las consultas se leen con v2.patients.consultations.lectura (la nota de
 * «consultas anteriores» más órdenes y nota quirúrgica): solo lectura, autorizada por
 * ConsultationPolicy::view y anotada en la bitácora del expediente.
 */
import { ref, computed, watch } from 'vue'
import axios from 'axios'
import { htmlOrdenSeguro } from '@/Utils/htmlSeguro'
import PrintSheetDialog from '@/Components/V2/PrintSheetDialog.vue'
import { fechaLegible, horaCorta } from './fechas'
import { ligaSegura } from './lineaDeTiempo'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

const props = defineProps({
    event: { type: Object, required: true },
    patientId: { type: [Number, String], required: true },
    resultFlags: { type: Object, default: () => ({}) },
    puedeResumirIa: { type: Function, default: () => false },
    enHoja: { type: Boolean, default: false },
})

const emit = defineEmits(['cerrar', 'abrir-completa', 'ia-resumen', 'ver-biosenal', 'ver-pestana'])

const detalle = ref(null)
const cargando = ref(false)
const error = ref('')
const cache = new Map()
let pedido = 0

const esConsulta = computed(() => props.event?.type === 'consultation')

async function cargar() {
    detalle.value = null
    error.value = ''
    if (!esConsulta.value) return
    const id = props.event.id
    if (cache.has(id)) {
        detalle.value = cache.get(id)
        return
    }
    const mio = ++pedido
    cargando.value = true
    try {
        const { data } = await axios.get(route('v2.patients.consultations.lectura', [props.patientId, id]))
        cache.set(id, data.consultation)
        if (mio === pedido) detalle.value = data.consultation
    } catch (e) {
        if (mio !== pedido) return
        error.value = e?.response?.status === 403
            ? tr('No tienes permiso para ver el detalle de esta consulta.')
            : tr('No se pudo cargar la consulta. Revisa tu conexión e inténtalo de nuevo.')
    } finally {
        if (mio === pedido) cargando.value = false
    }
}

watch(() => props.event && `${props.event.type}_${props.event.id}`, cargar, { immediate: true })

const cuando = computed(() => {
    const e = props.event
    if (!e) return ''
    const hora = horaCorta(e.date)
    return `${fechaLegible(e.date)}${hora ? ` · ${hora}` : ''}`
})

const titulo = computed(() => {
    const e = props.event
    if (esConsulta.value) return e.reason || detalle.value?.notes?.Motivo || tr('Consulta')
    if (e.type === 'biosignal') return (e.title || '').replace(/^Bioseñal:\s*/, '') || tr('Registro de bioseñales')
    if (e.type === 'radiology') return (e.title || '').replace(/^Radiología:\s*/, '') || tr('Estudio de imagen')
    return e.title || tr('Resultado')
})

const meta = computed(() => {
    const e = props.event
    if (esConsulta.value) {
        const tipo = e.visit_kind === 'PRIMERA_VEZ' ? tr('Consulta de primera vez') : tr('Consulta subsecuente')
        return [tipo, detalle.value?.doctor || e.subtitle].filter(Boolean).join(' · ')
    }
    if (e.type === 'result') return tr('Laboratorio')
    if (e.type === 'biosignal') return ['Bioseñales', e.subtitle].filter(Boolean).join(' · ')
    return ['Estudio de imagen', e.subtitle].filter(Boolean).join(' · ')
})

// Apartados de la nota en el orden de la consulta; solo los que tienen texto.
const apartados = computed(() => {
    const n = detalle.value?.notes || {}
    const exploracion = [n['Exploración física'], n['Objetivo (O)']].filter(Boolean).join('\n\n')
    return [
        [trEn('consulta')('Motivo'), n.Motivo],
        [tr('Padecimiento'), n['Subjetivo (S)']],
        [tr('Exploración'), exploracion],
        [tr('Análisis'), n['Análisis (A)']],
        [trEn('soap')('Plan'), n['Plan (P)']],
        [tr('Notas'), n.Notas],
    ].filter(([, texto]) => texto)
})

const SIGNOS = [
    ['bp', tr('TA')], ['weight_kg', tr('Peso'), 'kg'], ['bmi', tr('IMC')], ['pulse', tr('Pulso'), tr('lpm')], ['temperature_c', tr('Temp.'), '°C'],
    ['oxygen_saturation', 'SpO₂', '%'], ['respiratory_rate', tr('Resp.'), tr('rpm')], ['glucose_mg_dl', tr('Glucosa'), 'mg/dL'],
]
const signos = computed(() => {
    const d = detalle.value
    if (!d) return ''
    return SIGNOS.map(([k, etiqueta, unidad]) => {
        if (k === 'bp') return d.bp_systolic && d.bp_diastolic ? `${etiqueta} ${d.bp_systolic}/${d.bp_diastolic}` : null
        const v = d[k]
        return v !== null && v !== undefined && v !== '' ? `${etiqueta} ${Number(v)}${unidad ? ` ${unidad}` : ''}` : null
    }).filter(Boolean).join(' · ')
})

const tieneOrden = computed(() => (props.event?.children || []).some((c) => c.type === 'study_order'))

// Órdenes médicas: su contenido es HTML del editor de la consulta; se pinta con htmlOrdenSeguro, el mismo saneado
// que la vista de la consulta.
const ordenes = computed(() => detalle.value?.orders || [])
const nota = computed(() => Object.entries(detalle.value?.surgical_note || {}))

// Resultado: archivo por la ruta protegida; si solo hay liga, la liga (solo http/https).
const archivo = computed(() => (props.event?.type === 'result' && props.event.raw?.file ? route('clinical.results.download', props.event.id) : null))
const liga = computed(() => (props.event?.type === 'result' && !props.event.raw?.file ? ligaSegura(props.event.raw?.link) : null))
const aviso = computed(() => {
    const f = props.resultFlags?.[props.event?.id]
    if (props.event?.type !== 'result' || !f) return ''
    return f === 'alto' ? tr('Valor alto, fuera de rango') : tr('Valor bajo, fuera de rango')
})

// Impresión: misma ruta y selector de hoja que la pestaña Recetas y la vista de la consulta.
const hoja = ref(null)
function conPlantilla(url, templateId) {
    return templateId ? `${url}${url.includes('?') ? '&' : '?'}template_id=${templateId}` : url
}
async function imprimir(tipo) {
    let templateId
    try { templateId = await hoja.value.choose(tipo) } catch { return }
    const url = tipo === 'prescription'
        ? route('v2.consultations.print-prescription', props.event.id)
        : route('clinical.consultations.print-study-order', props.event.id)
    window.open(conPlantilla(url, templateId), '_blank', 'noopener')
}
</script>

<template>
    <section class="lectura" aria-live="polite">
        <header class="lectura__cab">
            <v-btn
                variant="text"
                color="primary"
                size="small"
                class="text-none px-1"
                :prepend-icon="enHoja ? 'mdi-close' : 'mdi-chevron-left'"
                @click="emit('cerrar')"
            >{{ enHoja ? 'Cerrar' : 'Resumen clínico' }}</v-btn>
            <span class="lectura__teclas">↑ ↓ para recorrer</span>
        </header>

        <article class="lectura__bloque">
            <p class="lectura__cuando">{{ cuando }}</p>
            <h3 class="lectura__titulo">{{ titulo }}</h3>
            <p class="lectura__meta">{{ meta }}</p>

            <!-- Consulta -->
            <template v-if="esConsulta">
                <div v-if="cargando" class="d-flex flex-column ga-2 py-2" aria-label="Cargando la consulta">
                    <v-skeleton-loader type="text@4" />
                </div>
                <v-alert v-else-if="error" type="warning" variant="tonal" density="compact" class="mb-3">{{ error }}</v-alert>
                <template v-else-if="detalle">
                    <p v-if="signos" class="lectura__signos num">{{ signos }}</p>
                    <template v-for="[etiqueta, texto] in apartados.slice(0, 3)" :key="etiqueta">
                        <h4>{{ etiqueta }}</h4>
                        <p class="lectura__texto">{{ texto }}</p>
                    </template>
                    <template v-if="detalle.diagnoses?.length">
                        <h4>Diagnósticos</h4>
                        <ul>
                            <li v-for="(dx, i) in detalle.diagnoses" :key="i">
                                {{ dx.description }}<small v-if="dx.code"> · {{ dx.code }}</small><small v-if="dx.is_primary"> · principal</small>
                            </li>
                        </ul>
                    </template>
                    <template v-for="[etiqueta, texto] in apartados.slice(3)" :key="etiqueta">
                        <h4>{{ etiqueta }}</h4>
                        <p class="lectura__texto">{{ texto }}</p>
                    </template>
                    <template v-if="detalle.prescriptions?.length">
                        <h4>Receta</h4>
                        <ul>
                            <li v-for="(rx, i) in detalle.prescriptions" :key="i">
                                {{ rx.medication }}<small v-if="rx.indication"> · {{ rx.indication }}</small>
                                <small v-if="rx.notes" class="d-block">{{ rx.notes }}</small>
                            </li>
                        </ul>
                    </template>
                    <template v-if="detalle.study_orders?.length">
                        <h4>Órdenes de estudio</h4>
                        <ul>
                            <li v-for="(o, i) in detalle.study_orders" :key="i">
                                {{ o.study_name }}<small v-if="o.type"> · {{ o.type }}</small>
                                <small v-if="o.instructions" class="d-block lectura__texto">{{ o.instructions }}</small>
                            </li>
                        </ul>
                    </template>
                    <template v-if="ordenes.length">
                        <h4>Órdenes médicas</h4>
                        <div v-for="(o, i) in ordenes" :key="i" class="lectura__orden">
                            <small class="lectura__orden-tipo">{{ o.type }}</small>
                            <div class="lectura__html" v-html="htmlOrdenSeguro(o.content)" />
                            <small v-if="o.notes" class="d-block">Nota: {{ o.notes }}</small>
                        </div>
                    </template>
                    <template v-if="nota.length">
                        <h4>Nota quirúrgica</h4>
                        <dl class="lectura__nota">
                            <template v-for="[etiqueta, valor] in nota" :key="etiqueta">
                                <dt>{{ etiqueta }}</dt>
                                <dd class="lectura__texto">{{ valor }}</dd>
                            </template>
                        </dl>
                    </template>
                    <details v-if="detalle.specialty?.length" class="lectura__esp">
                        <summary>Datos de especialidad ({{ detalle.specialty.length }})</summary>
                        <dl>
                            <template v-for="(fila, i) in detalle.specialty" :key="i">
                                <dt>{{ fila.label }}</dt>
                                <dd>{{ fila.value }}</dd>
                            </template>
                        </dl>
                    </details>
                    <p v-if="!apartados.length && !detalle.diagnoses?.length && !detalle.prescriptions?.length && !detalle.study_orders?.length && !ordenes.length && !nota.length" class="lectura__tenue">
                        Esta consulta no tiene nota capturada.
                    </p>
                </template>

                <div class="lectura__acc">
                    <v-btn variant="tonal" color="primary" class="text-none" @click="emit('abrir-completa', props.event)">Abrir completa</v-btn>
                    <v-btn v-if="detalle?.prescriptions?.length" variant="text" color="primary" class="text-none" prepend-icon="mdi-printer-outline" @click="imprimir('prescription')">Imprimir receta</v-btn>
                    <v-btn v-if="tieneOrden" variant="text" color="primary" class="text-none" prepend-icon="mdi-printer-outline" @click="imprimir('study_order')">Imprimir orden</v-btn>
                </div>
            </template>

            <!-- Resultado de laboratorio -->
            <template v-else-if="event.type === 'result'">
                <p v-if="aviso" class="lectura__aviso">{{ aviso }}</p>
                <template v-if="event.raw?.result_text">
                    <h4>Notas</h4>
                    <p class="lectura__texto">{{ event.raw.result_text }}</p>
                </template>
                <p v-if="event.raw?.file?.original_name" class="lectura__tenue">Archivo: {{ event.raw.file.original_name }}</p>
                <div class="lectura__acc">
                    <v-btn
                        v-if="archivo"
                        variant="tonal"
                        color="primary"
                        class="text-none"
                        prepend-icon="mdi-paperclip"
                        :href="archivo"
                        target="_blank"
                    >Abrir archivo</v-btn>
                    <v-btn
                        v-else-if="liga"
                        variant="tonal"
                        color="primary"
                        class="text-none"
                        prepend-icon="mdi-link-variant"
                        :href="liga"
                        target="_blank"
                        rel="noopener noreferrer"
                    >Abrir liga</v-btn>
                    <v-btn v-if="puedeResumirIa(event.raw)" variant="text" color="primary" class="text-none" prepend-icon="mdi-creation" @click="emit('ia-resumen', event.raw)">Resumen con IA</v-btn>
                    <v-btn variant="text" class="text-none" @click="emit('ver-pestana', 'resultados')">Ver en Resultados</v-btn>
                </div>
            </template>

            <!-- Bioseñales -->
            <template v-else-if="event.type === 'biosignal'">
                <p v-if="event.raw?.status === 'failed'" class="lectura__aviso">No se pudo leer este archivo</p>
                <p v-else-if="event.raw?.status !== 'ready'" class="lectura__tenue">El estudio todavía se está procesando.</p>
                <div class="lectura__acc">
                    <v-btn v-if="event.raw?.status === 'ready'" variant="tonal" color="primary" class="text-none" prepend-icon="mdi-chart-line" @click="emit('ver-biosenal', event.raw)">Abrir en el visor</v-btn>
                    <v-btn variant="text" class="text-none" @click="emit('ver-pestana', 'biosignals')">Ver en Bioseñales</v-btn>
                </div>
            </template>

            <!-- Radiología -->
            <template v-else>
                <ul v-if="event.raw?.studies_json?.length">
                    <li v-for="(s, i) in event.raw.studies_json" :key="i">
                        {{ s.description || 'Estudio' }}<small v-if="s.modalities?.length"> · {{ s.modalities.join(', ') }}</small>
                    </li>
                </ul>
                <div class="lectura__acc">
                    <v-btn variant="tonal" color="primary" class="text-none" prepend-icon="mdi-radiology-box-outline" @click="emit('ver-pestana', 'radiologia')">Abrir en Radiología</v-btn>
                </div>
            </template>
        </article>

        <PrintSheetDialog ref="hoja" />
    </section>
</template>

<style scoped>
.lectura { --suave: rgba(var(--v-theme-on-surface), 0.66); animation: lectura-entra 240ms cubic-bezier(0.2, 0.7, 0.2, 1); }
@keyframes lectura-entra { from { opacity: 0; transform: translateX(12px); } to { opacity: 1; transform: none; } }
.lectura__cab { display: flex; align-items: center; justify-content: space-between; min-height: 36px; margin-bottom: 12px; }
.lectura__teclas { font-size: 12px; color: rgba(var(--v-theme-on-surface), 0.45); }
.lectura__bloque { border: 1px solid rgb(var(--v-theme-outline-variant)); border-radius: 16px; padding: 18px; background: rgb(var(--v-theme-surface)); }
.lectura__cuando { margin: 0; color: var(--suave); font-size: 13px; }
.lectura__titulo { font-size: 17px; font-weight: 650; margin: 2px 0; line-height: 1.3; }
.lectura__meta { margin: 0 0 14px; color: var(--suave); font-size: 13.5px; }
.lectura__signos { margin: 0 0 12px; color: var(--suave); font-size: 13.5px; }
.lectura h4 { margin: 0 0 4px; font-size: 13px; font-weight: 600; color: var(--suave); }
.lectura__texto { margin: 0 0 12px; white-space: pre-line; overflow-wrap: anywhere; }
.lectura ul { margin: 0 0 12px; padding: 0; list-style: none; }
.lectura li { padding: 2px 0; }
.lectura li small { color: var(--suave); }
.lectura__tenue { color: var(--suave); margin: 0 0 12px; }
.lectura__aviso { color: rgb(var(--v-theme-error)); font-weight: 600; margin: 0 0 12px; }
.lectura__esp { margin: 0 0 12px; font-size: 13.5px; }
.lectura__esp summary { cursor: pointer; color: rgb(var(--v-theme-primary)); font-weight: 600; }
.lectura__esp dl { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 4px 12px; margin: 8px 0 0; }
.lectura__esp dt { color: var(--suave); }
.lectura__esp dd { margin: 0; }
.lectura__acc { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
.lectura__orden { margin: 0 0 12px; }
.lectura__orden-tipo { display: block; color: var(--suave); font-size: 12px; text-transform: uppercase; letter-spacing: 0.04em; }
.lectura__html { overflow-wrap: anywhere; }
.lectura__html :deep(p) { margin: 0 0 6px; }
.lectura__html :deep(ul), .lectura__html :deep(ol) { padding-left: 20px; margin: 0 0 6px; }
.lectura__nota { display: grid; grid-template-columns: minmax(0, 1fr); gap: 2px; margin: 0 0 12px; }
.lectura__nota dt { color: var(--suave); font-size: 12.5px; margin-top: 4px; }
.lectura__nota dd { margin: 0; }
.lectura :deep(.v-btn) { letter-spacing: 0; }
.num { font-variant-numeric: tabular-nums; }
@media (prefers-reduced-motion: reduce) {
    .lectura { animation: none; }
}
</style>

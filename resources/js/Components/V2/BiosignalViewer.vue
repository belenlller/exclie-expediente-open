<script setup>
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from 'vue'
import * as echarts from 'echarts'
import axios from 'axios'
import { usePage } from '@inertiajs/vue3'
import { useDisplay, useTheme } from 'vuetify'
import BiosignalSpecialistReport from '@/Components/V2/Signing/BiosignalSpecialistReport.vue'
import { applyFilters, filterAvailable, minMaxDecimate, robustRange, niceNumber, formatClock } from '@/Utils/biosignalDsp'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    studyData: { type: Object, required: true },
})

const emit = defineEmits(['close'])

const theme = useTheme()
const display = useDisplay()
const compact = computed(() => display.smAndDown.value)

// Cumplimiento 2026: informe del especialista firmado con e.firma.
const signedDocuments = computed(() => !!usePage().props.abilities?.signedDocuments)

const chartCard = ref(null)
const chartContainer = ref(null)
let chartInstance = null
let resizeObserver = null
let renderFrame = null

// --- Estudio ---
const channels = computed(() => (props.studyData?.channels || []).filter(ch => Array.isArray(ch.data) && ch.data.length))
const allChannelNames = computed(() => channels.value.map(ch => ch.name))
const hasSignal = computed(() => channels.value.length > 0)

const samplingRate = computed(() => channels.value[0]?.sampling_rate || 0)
const durationSeconds = computed(() => {
    const declared = Number(props.studyData?.duration_seconds) || 0
    if (declared > 0) return declared
    return channels.value.reduce((max, ch) => Math.max(max, ch.data.length / (ch.sampling_rate || 1)), 0)
})

// El estudio se guarda reducido cuando es largo (tope de muestras por canal): se avisa, no se esconde.
const originalRate = computed(() => {
    const m = props.studyData?.metadata || {}
    return Number(m.sampling_rate_hz ?? m.original_sampling_rate_hz ?? 0) || 0
})
const isReduced = computed(() =>
    (originalRate.value > 0 && originalRate.value > samplingRate.value * 1.01)
    || (!originalRate.value && !!props.studyData?.metadata?.downsampled)
)

const signalType = computed(() => props.studyData?.signal_type || 'general')
const signalLabels = { neurologia: 'EEG · Neurología', cardiologia: 'ECG · Cardiología', ginecologia: 'Ginecología', general: 'Bioseñal' }
const signalLabel = computed(() => tr(signalLabels[signalType.value] || 'Bioseñal'))
const isCardio = computed(() => signalType.value === 'cardiologia')

// Fecha del registro: el EDF la trae como "dd.mm.aa hh.mm.ss"; el motor, en ISO.
const recordedAt = computed(() => {
    const raw = props.studyData?.metadata?.meas_date
    if (!raw) return ''
    const edf = String(raw).match(/^(\d{2})\.(\d{2})\.(\d{2})\s+(\d{2})\.(\d{2})\.(\d{2})$/)
    if (edf) {
        const year = Number(edf[3]) >= 85 ? `19${edf[3]}` : `20${edf[3]}`
        return `${edf[1]}/${edf[2]}/${year} ${edf[4]}:${edf[5]}`
    }
    const iso = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})[T\s](\d{2}):(\d{2})/)
    return iso ? `${iso[3]}/${iso[2]}/${iso[1]} ${iso[4]}:${iso[5]}` : String(raw)
})

// --- Canales visibles ---
const visibleChannels = ref([])
const channelsToRender = computed(() => channels.value.filter(ch => visibleChannels.value.includes(ch.name)))

function toggleChannel(name) {
    visibleChannels.value = visibleChannels.value.includes(name)
        ? visibleChannels.value.filter(c => c !== name)
        : allChannelNames.value.filter(c => c === name || visibleChannels.value.includes(c))
}

// --- Filtros de visualización (se calculan en el navegador; no modifican el estudio) ---
const filterEnabled = ref({ lowpass: false, highpass: false, notch: false })
const filterValues = ref({ lowpass: 40, highpass: 0.5, notch: 60 })

const filterCan = computed(() => ({
    lowpass: filterAvailable('lowpass', samplingRate.value, Number(filterValues.value.lowpass)),
    highpass: filterAvailable('highpass', samplingRate.value, Number(filterValues.value.highpass)),
    notch: filterAvailable('notch', samplingRate.value, Number(filterValues.value.notch) || 60),
}))
const nyquistNote = computed(() => tr`No disponible: este estudio se muestra a ${formatRate(samplingRate.value)} Hz.`)

function activeFilters(rate) {
    const f = {}
    for (const type of ['highpass', 'lowpass', 'notch']) {
        const hz = Number(filterValues.value[type]) || (type === 'notch' ? 60 : 0)
        if (filterEnabled.value[type] && filterAvailable(type, rate, hz)) f[type] = hz
    }
    return f
}
const filterSummary = computed(() => {
    const f = activeFilters(samplingRate.value)
    const parts = []
    if (f.highpass) parts.push(tr`pasa altas ${f.highpass} Hz`)
    if (f.lowpass) parts.push(tr`pasa bajas ${f.lowpass} Hz`)
    if (f.notch) parts.push(`notch ${f.notch} Hz`)
    return parts.length ? parts.join(' · ') : tr('sin filtros')
})

// Señal ya filtrada y su rango, por canal: se recalcula solo si cambian los filtros.
const processedCache = new Map()
function processed(ch) {
    const f = activeFilters(ch.sampling_rate)
    const key = JSON.stringify(f)
    const hit = processedCache.get(ch.name)
    if (hit && hit.key === key && hit.source === ch.data) return hit
    const data = Object.keys(f).length ? applyFilters(ch.data, ch.sampling_rate, f) : ch.data
    const entry = { key, source: ch.data, data, range: robustRange(data) }
    processedCache.set(ch.name, entry)
    return entry
}

// --- Amplitud ---
// 1-100 (50 = ajuste automático). Se conserva la escala de las plantillas guardadas.
const sensitivity = ref(50)
// Misma escala para los canales comparables: una asimetría de voltaje entre hemisferios se ve como tal.
const commonScale = ref(true)
const gain = computed(() => 2 ** ((sensitivity.value - 50) / 12.5))
const scaleLabel = ref('')

function trackSpans(list) {
    const entries = list.map(ch => ({ ch, range: processed(ch).range }))
    const spans = new Map()
    const byUnit = new Map()
    for (const e of entries) {
        const unit = e.ch.unit || ''
        if (!byUnit.has(unit)) byUnit.set(unit, [])
        byUnit.get(unit).push(e)
    }
    let main = null
    for (const [unit, group] of byUnit) {
        const sorted = group.map(e => e.range.span).filter(s => s > 0).sort((a, b) => a - b)
        const median = sorted.length ? sorted[Math.floor(sorted.length / 2)] : 1
        for (const e of group) {
            const own = e.range.span > 0 ? e.range.span : median
            // Un canal muy distinto (ECG dentro de un EEG, un electrodo suelto) conserva su propia escala.
            const comparable = own >= median / 4 && own <= median * 4
            const base = commonScale.value && comparable ? median : own
            spans.set(e.ch.name, { span: (base * 1.6) / gain.value, own: !(commonScale.value && comparable) })
        }
        if (!main || group.length > main.count) main = { unit, count: group.length, span: (median * 1.6) / gain.value }
    }
    scaleLabel.value = main && commonScale.value ? tr`${formatAmplitude(niceNumber(main.span))} ${displayUnit(main.unit)} por pista` : tr('cada canal a su escala')
    return spans
}

// --- Ventana de tiempo (página) ---
const windowSeconds = ref(0) // 0 = registro completo
const windowStart = ref(0)
const windowOptions = computed(() => {
    const d = durationSeconds.value
    const sizes = compact.value ? [5, 10, 30] : [5, 10, 20, 30, 60]
    const opts = sizes.filter(s => s < d).map(s => ({ title: tr`${s} s`, value: s }))
    return [...opts, { title: tr('Todo'), value: 0 }]
})
const windowLength = computed(() => Math.min(windowSeconds.value || durationSeconds.value, durationSeconds.value) || 1)
const maxStart = computed(() => Math.max(0, durationSeconds.value - windowLength.value))
const windowEnd = computed(() => Math.min(durationSeconds.value, windowStart.value + windowLength.value))
const canPage = computed(() => maxStart.value > 0)

function setStart(t) {
    windowStart.value = Math.min(maxStart.value, Math.max(0, t))
}
function pageBy(fraction) {
    setStart(windowStart.value + windowLength.value * fraction)
}
watch(windowSeconds, () => setStart(windowStart.value))

function onKeydown(e) {
    if (!canPage.value || e.target?.closest?.('input, textarea, [contenteditable]')) return
    if (e.key === 'ArrowRight' || e.key === 'PageDown') { pageBy(e.shiftKey ? 0.2 : 1); e.preventDefault() }
    if (e.key === 'ArrowLeft' || e.key === 'PageUp') { pageBy(e.shiftKey ? -0.2 : -1); e.preventDefault() }
}

// Desplazamiento horizontal (trackpad o Mayús + rueda) = avanzar en el tiempo. El vertical sigue haciendo scroll.
function onWheel(e) {
    if (!canPage.value) return
    const dx = Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : (e.shiftKey ? e.deltaY : 0)
    if (!dx) return
    e.preventDefault()
    setStart(windowStart.value + (dx / plotWidth()) * windowLength.value)
}

// --- Plantillas de canales (montajes reutilizables) ---
const templates = ref([])
const selectedTemplateId = ref(null)
const saveDialogVisible = ref(false)
const newTemplateName = ref('')
const newTemplateShared = ref(false)
const savingTemplate = ref(false)
const templateError = ref('')
const confirmDeleteId = ref(null)

async function fetchTemplates() {
    try {
        const { data } = await axios.get(route('clinical.biosignals.templates.index'), {
            params: { signal_type: signalType.value },
        })
        templates.value = data.templates || []
    } catch (e) {
        // Las plantillas son opcionales: si fallan, el visor sigue funcionando.
    }
}

// Aplica una plantilla: canales visibles (solo los que existan en este estudio) + filtros + escala.
function applyTemplate(id) {
    const t = templates.value.find(x => x.id === id)
    if (!t) return
    const wanted = new Set(t.channels || [])
    visibleChannels.value = allChannelNames.value.filter(c => wanted.has(c))
    const f = t.filters || {}
    filterEnabled.value = {
        lowpass: !!f.enabled?.lowpass,
        highpass: !!f.enabled?.highpass,
        notch: !!f.enabled?.notch,
    }
    filterValues.value = {
        lowpass: f.values?.lowpass ?? 40,
        highpass: f.values?.highpass ?? 0.5,
        notch: f.values?.notch ?? 60,
    }
    if (f.sensitivity) sensitivity.value = f.sensitivity
}

watch(selectedTemplateId, (id) => {
    if (id != null) applyTemplate(id)
})

function openSaveDialog() {
    newTemplateName.value = ''
    newTemplateShared.value = false
    templateError.value = ''
    saveDialogVisible.value = true
}

async function saveTemplate() {
    if (!newTemplateName.value.trim()) {
        templateError.value = tr('Escribe un nombre para la plantilla.')
        return
    }
    if (visibleChannels.value.length === 0) {
        templateError.value = tr('Selecciona al menos un canal antes de guardar.')
        return
    }
    savingTemplate.value = true
    templateError.value = ''
    try {
        const { data } = await axios.post(route('clinical.biosignals.templates.store'), {
            name: newTemplateName.value.trim(),
            signal_type: signalType.value,
            is_shared: newTemplateShared.value,
            channels: visibleChannels.value,
            filters: {
                enabled: { ...filterEnabled.value },
                values: { ...filterValues.value },
                sensitivity: sensitivity.value,
            },
        })
        templates.value.push(data.template)
        selectedTemplateId.value = data.template.id
        saveDialogVisible.value = false
    } catch (e) {
        templateError.value = e.response?.data?.message || tr('No se pudo guardar la plantilla.')
    } finally {
        savingTemplate.value = false
    }
}

async function deleteTemplate(id) {
    // Dos toques: una plantilla compartida la usa toda la organización.
    if (confirmDeleteId.value !== id) {
        confirmDeleteId.value = id
        return
    }
    confirmDeleteId.value = null
    try {
        await axios.delete(route('clinical.biosignals.templates.destroy', { template: id }))
        templates.value = templates.value.filter(t => t.id !== id)
        if (selectedTemplateId.value === id) selectedTemplateId.value = null
    } catch (e) {
        templateError.value = tr('No se pudo borrar la plantilla.')
    }
}

const selectedTemplate = computed(() => templates.value.find(t => t.id === selectedTemplateId.value) || null)

// --- Controles plegables: empiezan cerrados para dejar la pantalla al trazo; se recuerda la preferencia ---
const SETTINGS_KEY = 'exclie-biosignal-settings-open'
const showSettings = ref(false)
function toggleSettings() {
    showSettings.value = !showSettings.value
    try {
        localStorage.setItem(SETTINGS_KEY, showSettings.value ? '1' : '0')
    } catch (e) {
        // Sin almacenamiento local (modo privado): solo no se recuerda.
    }
}
const settingsSummary = computed(() =>
    tr`${visibleChannels.value.length} de ${allChannelNames.value.length} canales · ${filterSummary.value}`
)

// --- Medición entre dos puntos ---
const measureMode = ref(false)
const measurePoints = ref([])
const measureResult = ref(null)

function toggleMeasure() {
    measureMode.value = !measureMode.value
    measurePoints.value = []
    measureResult.value = null
    scheduleRender()
}

function onChartClick(e) {
    if (!measureMode.value) return
    const list = channelsToRender.value
    const idx = Math.floor((e.offsetY - layout.top) / layout.trackHeight)
    const ch = list[idx]
    const x = e.offsetX - layout.left
    if (!ch || x < 0 || x > plotWidth()) return

    const time = windowStart.value + (x / plotWidth()) * windowLength.value
    const data = processed(ch).data
    const i = Math.min(data.length - 1, Math.max(0, Math.round(time * ch.sampling_rate)))
    const point = { time: i / ch.sampling_rate, value: data[i], channel: ch.name, unit: displayUnit(ch.unit) }

    if (measurePoints.value.length >= 2) measurePoints.value = []
    measurePoints.value = [...measurePoints.value, point]

    if (measurePoints.value.length === 2) {
        const [p1, p2] = measurePoints.value
        const seconds = Math.abs(p2.time - p1.time)
        measureResult.value = {
            ms: seconds * 1000,
            hz: seconds > 0 ? 1 / seconds : null,
            bpm: seconds > 0 ? 60 / seconds : null,
            amplitude: p1.unit === p2.unit ? Math.abs(p2.value - p1.value) : null,
            unit: p1.unit,
            channel1: p1.channel,
            channel2: p2.channel,
        }
    } else {
        measureResult.value = null
    }
    scheduleRender()
}

// --- Gráfica ---
const layout = { top: 8, bottom: 30, left: 64, right: 14, trackHeight: 40 }

function plotWidth() {
    const w = chartContainer.value?.clientWidth || 0
    return Math.max(50, w - layout.left - layout.right)
}

function rgba(hex, alpha) {
    const h = String(hex || '#000000').replace('#', '')
    const n = parseInt(h.length === 3 ? h.split('').map(c => c + c).join('') : h, 16)
    return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${alpha})`
}

function isAuxChannel(name) {
    return /ECG|EKG|EOG|EMG|RESP|SPO2|PULS/i.test(name)
}

function displayUnit(unit) {
    return unit === 'uV' ? 'µV' : (unit || '')
}

function formatAmplitude(v) {
    if (v == null || !Number.isFinite(v)) return '—'
    const abs = Math.abs(v)
    return abs >= 100 ? v.toFixed(0) : abs >= 10 ? v.toFixed(1) : v.toFixed(2)
}

function formatRate(hz) {
    return Number.isInteger(hz) ? String(hz) : Number(hz || 0).toFixed(1)
}

function gridStep(length) {
    if (length <= 12) return 1
    if (length <= 60) return 5
    if (length <= 300) return 30
    if (length <= 1800) return 120
    return 600
}

function measureLayout(count) {
    layout.left = compact.value ? 44 : 64
    const rect = chartCard.value?.$el?.getBoundingClientRect()
    // Alto disponible en pantalla bajo la tarjeta de la gráfica; si ya se hizo scroll, se toma un valor razonable.
    const top = rect && rect.top > 0 ? rect.top : 320
    const available = Math.max(compact.value ? 300 : 360, window.innerHeight - top - 96)
    const usable = available - layout.top - layout.bottom
    layout.trackHeight = Math.min(120, Math.max(compact.value ? 24 : 28, Math.floor(usable / Math.max(1, count))))
    return count * layout.trackHeight + layout.top + layout.bottom
}

function scheduleRender() {
    if (renderFrame) return
    renderFrame = requestAnimationFrame(() => {
        renderFrame = null
        render()
    })
}

function render() {
    if (!chartInstance || !chartContainer.value) return

    const list = channelsToRender.value
    if (list.length === 0) {
        chartInstance.clear()
        return
    }

    const colors = theme.current.value.colors
    const ink = colors['on-surface']
    const totalHeight = measureLayout(list.length)
    if (chartContainer.value.style.height !== `${totalHeight}px`) {
        chartContainer.value.style.height = `${totalHeight}px`
        chartInstance.resize()
    }

    const t0 = windowStart.value
    const t1 = t0 + windowLength.value
    const buckets = Math.round(plotWidth())
    const spans = trackSpans(list)
    const step = gridStep(windowLength.value)

    const grids = []
    const xAxes = []
    const yAxes = []
    const series = []

    list.forEach((ch, idx) => {
        const isLast = idx === list.length - 1
        const { data, range } = processed(ch)
        const { span, own } = spans.get(ch.name)

        grids.push({ left: layout.left, right: layout.right, top: layout.top + idx * layout.trackHeight, height: layout.trackHeight })

        xAxes.push({
            type: 'value',
            gridIndex: idx,
            min: t0,
            max: t1,
            interval: step,
            axisLine: { show: isLast, lineStyle: { color: rgba(ink, 0.3) } },
            axisTick: { show: isLast },
            axisLabel: {
                show: isLast,
                fontSize: 11,
                color: rgba(ink, 0.7),
                hideOverlap: true,
                formatter: (v) => formatClock(v),
            },
            splitLine: { show: true, lineStyle: { color: rgba(ink, step === 1 ? 0.1 : 0.07) } },
            axisPointer: {
                show: !compact.value,
                lineStyle: { color: rgba(colors.primary, 0.7), width: 1 },
                label: { show: isLast, formatter: (p) => formatClock(p.value, 2), backgroundColor: colors.primary, color: colors['on-primary'] },
            },
        })

        yAxes.push({
            type: 'value',
            gridIndex: idx,
            min: range.center - span / 2,
            max: range.center + span / 2,
            name: own && commonScale.value ? `${ch.name}*` : ch.name,
            nameLocation: 'middle',
            nameRotate: 0,
            nameGap: 8,
            nameTextStyle: { align: 'right', fontSize: compact.value ? 10 : 11, color: rgba(ink, 0.87) },
            axisLine: { show: false },
            axisTick: { show: false },
            axisLabel: { show: false },
            splitLine: { show: false },
        })

        const from = t0 * ch.sampling_rate
        const to = t1 * ch.sampling_rate + 1
        series.push({
            type: 'line',
            xAxisIndex: idx,
            yAxisIndex: idx,
            data: minMaxDecimate(data, ch.sampling_rate, from, to, buckets),
            showSymbol: false,
            silent: true,
            animation: false,
            // Como en el papel de EEG: un trazo amplio puede invadir la pista vecina en vez de recortarse.
            clip: own,
            lineStyle: { width: 1, color: isAuxChannel(ch.name) && !isCardio.value ? colors.primary : ink },
            emphasis: { disabled: true },
        })
    })

    // Marcas de la medición: líneas verticales a todo lo alto.
    const graphic = measurePoints.value
        .filter(p => p.time >= t0 && p.time <= t1)
        .map((p, i) => {
            const x = layout.left + ((p.time - t0) / (t1 - t0)) * plotWidth()
            return {
                type: 'line',
                id: `measure-${i}`,
                silent: true,
                shape: { x1: x, y1: layout.top, x2: x, y2: layout.top + list.length * layout.trackHeight },
                style: { stroke: colors.warning || colors.primary, lineWidth: 1.5, lineDash: [4, 3] },
            }
        })

    chartInstance.setOption({
        backgroundColor: 'transparent',
        animation: false,
        axisPointer: { link: [{ xAxisIndex: 'all' }], triggerOn: 'mousemove' },
        grid: grids,
        xAxis: xAxes,
        yAxis: yAxes,
        series,
        graphic,
    }, true)
}

function initChart() {
    if (!chartContainer.value || !hasSignal.value) return
    chartInstance = echarts.init(chartContainer.value, null, { renderer: 'canvas' })
    chartInstance.getZr().on('click', onChartClick)
    resizeObserver = new ResizeObserver(() => {
        chartInstance?.resize()
        scheduleRender()
    })
    resizeObserver.observe(chartContainer.value)
    render()
}

onMounted(() => {
    visibleChannels.value = [...allChannelNames.value]
    try {
        showSettings.value = !compact.value && localStorage.getItem(SETTINGS_KEY) === '1'
    } catch (e) {
        showSettings.value = false
    }
    // Un EEG o un ECG se lee por páginas; el registro completo en una pantalla solo sirve de panorama.
    windowSeconds.value = durationSeconds.value > 12 ? (compact.value ? 5 : 10) : 0
    if (isReduced.value && durationSeconds.value > 30) windowSeconds.value = 30
    fetchTemplates()
    window.addEventListener('keydown', onKeydown)
    nextTick(initChart)
})

onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown)
    if (renderFrame) cancelAnimationFrame(renderFrame)
    resizeObserver?.disconnect()
    resizeObserver = null
    chartInstance?.dispose()
    chartInstance = null
    processedCache.clear()
})

watch(
    [visibleChannels, sensitivity, commonScale, windowStart, windowLength, filterEnabled, filterValues, () => theme.global.name.value, compact],
    scheduleRender,
    { deep: true },
)
watch(showSettings, () => nextTick(scheduleRender))

// --- Exportar la página visible como PNG ---
const exporting = ref(false)
function exportPNG() {
    if (!chartInstance) return
    exporting.value = true
    try {
        const url = chartInstance.getDataURL({
            type: 'png',
            pixelRatio: 2,
            backgroundColor: theme.current.value.colors.surface,
        })
        const link = document.createElement('a')
        const page = `${formatClock(windowStart.value).replace(/:/g, 'm')}s`
        link.download = `biosenal_${props.studyData?.study_type || 'estudio'}_${page}.png`
        link.href = url
        link.click()
    } finally {
        exporting.value = false
    }
}

function jumpToEvent(_, row) {
    const onset = Number(row?.item?.onset)
    if (Number.isFinite(onset)) setStart(onset - windowLength.value * 0.1)
}

function formatDate(dateStr) {
    if (!dateStr) return ''
    const d = new Date(dateStr)
    if (isNaN(d.getTime())) return dateStr
    return d.toLocaleDateString('es-MX', { day: '2-digit', month: '2-digit', year: 'numeric' })
}
</script>

<template>
    <div class="d-flex flex-column ga-3">
        <!-- Paciente y estudio -->
        <v-card variant="tonal" color="primary" rounded="lg" class="px-4 py-3">
            <div class="d-flex flex-wrap align-center" style="gap: 4px 16px;">
                <span v-if="studyData.patient_name" class="text-body-2 font-weight-medium d-flex align-center ga-1">
                    <v-icon size="small">mdi-account</v-icon>
                    {{ studyData.patient_name }}
                </span>
                <span v-if="studyData.patient_age != null" class="text-caption">{{ studyData.patient_age }} años</span>
                <span v-if="studyData.study_date" class="text-caption">Subido el {{ formatDate(studyData.study_date) }}</span>
                <v-spacer class="d-none d-md-block" />
                <v-chip color="primary" variant="flat" size="small" prepend-icon="mdi-pulse">
                    {{ signalLabel }} · {{ studyData.study_type?.toUpperCase() || 'ESTUDIO' }}
                </v-chip>
            </div>
            <div v-if="hasSignal" class="d-flex flex-wrap align-center mt-2 text-caption" style="gap: 2px 16px;">
                <span><strong>Canales:</strong> {{ channels.length }}</span>
                <span><strong>Duración:</strong> {{ formatClock(durationSeconds) }} min</span>
                <span><strong>Muestreo:</strong> {{ formatRate(originalRate || samplingRate) }} Hz</span>
                <span v-if="recordedAt"><strong>Registro:</strong> {{ recordedAt }}</span>
            </div>
        </v-card>

        <!-- Estudio sin señal legible -->
        <v-card v-if="!hasSignal" variant="outlined" rounded="lg" class="pa-8">
            <div class="d-flex flex-column align-center text-center mx-auto" style="max-width: 460px;">
                <v-avatar color="warning" variant="tonal" size="64" class="mb-4">
                    <v-icon size="32">mdi-file-alert-outline</v-icon>
                </v-avatar>
                <div class="text-h6 mb-2">No hay señal para mostrar</div>
                <p class="text-body-2 text-medium-emphasis mb-4">
                    El archivo se guardó en el expediente, pero no se pudieron leer sus canales. Revisa que sea el
                    registro exportado por el equipo (EDF o BDF) y súbelo de nuevo. Si viene de otro formato, pide
                    apoyo a soporte para convertirlo.
                </p>
                <v-btn color="primary" variant="tonal" prepend-icon="mdi-arrow-left" @click="emit('close')">
                    Volver al expediente
                </v-btn>
            </div>
        </v-card>

        <template v-else>
            <v-alert v-if="isReduced" type="info" variant="tonal" density="compact" icon="mdi-information-outline" class="text-body-2">
                Registro largo: se muestra una versión reducida a {{ formatRate(samplingRate) }} Hz<span v-if="originalRate">
                    (el original está a {{ formatRate(originalRate) }} Hz)</span>. Sirve para ubicar eventos; los
                grafoelementos rápidos se valoran en el archivo original.
            </v-alert>

            <!-- Barra de controles -->
            <v-card variant="outlined" rounded="lg" class="pa-3">
                <div class="d-flex flex-wrap align-center ga-3">
                    <!-- Página de tiempo -->
                    <div class="d-flex align-center ga-1">
                        <v-btn
                            icon="mdi-chevron-left"
                            variant="text"
                            size="small"
                            density="comfortable"
                            :disabled="!canPage || windowStart <= 0"
                            aria-label="Página anterior"
                            @click="pageBy(-1)"
                        />
                        <v-btn-toggle
                            v-model="windowSeconds"
                            mandatory
                            density="compact"
                            variant="outlined"
                            color="primary"
                            divided
                        >
                            <v-btn v-for="opt in windowOptions" :key="opt.value" :value="opt.value" size="small">
                                {{ opt.title }}
                            </v-btn>
                        </v-btn-toggle>
                        <v-btn
                            icon="mdi-chevron-right"
                            variant="text"
                            size="small"
                            density="comfortable"
                            :disabled="!canPage || windowStart >= maxStart"
                            aria-label="Página siguiente"
                            @click="pageBy(1)"
                        />
                    </div>

                    <!-- Amplitud -->
                    <div class="d-flex align-center ga-2" style="min-width: 200px; flex: 1 1 200px; max-width: 320px;">
                        <span class="text-caption text-medium-emphasis">Amplitud</span>
                        <v-slider
                            v-model="sensitivity"
                            :min="1"
                            :max="100"
                            :step="1"
                            density="compact"
                            hide-details
                            color="primary"
                            aria-label="Amplitud del trazo"
                        />
                        <v-btn
                            v-if="sensitivity !== 50"
                            icon="mdi-restore"
                            variant="text"
                            size="x-small"
                            aria-label="Restablecer amplitud"
                            @click="sensitivity = 50"
                        />
                    </div>

                    <v-spacer class="d-none d-lg-block" />

                    <div class="d-flex flex-wrap align-center ga-2">
                        <v-btn
                            :color="measureMode ? 'warning' : undefined"
                            :variant="measureMode ? 'flat' : 'outlined'"
                            size="small"
                            prepend-icon="mdi-ruler"
                            @click="toggleMeasure"
                        >
                            {{ measureMode ? 'Midiendo' : 'Medir' }}
                        </v-btn>
                        <v-btn
                            variant="outlined"
                            size="small"
                            prepend-icon="mdi-camera-outline"
                            :loading="exporting"
                            @click="exportPNG"
                        >
                            Exportar página
                        </v-btn>
                        <BiosignalSpecialistReport
                            v-if="signedDocuments && studyData.id && studyData.patient_id"
                            :patient-id="studyData.patient_id"
                            :study-id="studyData.id"
                            :study-label="studyData.study_type?.toUpperCase() || 'Bioseñales'"
                            :default-technique="`${channels.length} canales · ${formatRate(originalRate || samplingRate)} Hz · ${formatClock(durationSeconds)} min de registro`"
                        />
                    </div>
                </div>

                <v-divider class="my-3" />

                <!-- Canales, montaje y filtros -->
                <button
                    type="button"
                    class="d-flex align-center ga-2 w-100 text-left settings-toggle"
                    :aria-expanded="showSettings"
                    @click="toggleSettings"
                >
                    <v-icon size="small">{{ showSettings ? 'mdi-chevron-up' : 'mdi-chevron-down' }}</v-icon>
                    <span class="text-body-2 font-weight-medium">Canales, montaje y filtros</span>
                    <span class="text-caption text-medium-emphasis text-truncate">{{ settingsSummary }}</span>
                </button>

                <v-expand-transition>
                    <div v-show="showSettings" class="pt-3">
                        <div class="d-flex flex-wrap align-center ga-1">
                            <v-chip
                                v-for="ch in allChannelNames"
                                :key="ch"
                                :color="visibleChannels.includes(ch) ? 'primary' : undefined"
                                :variant="visibleChannels.includes(ch) ? 'tonal' : 'outlined'"
                                size="small"
                                :aria-pressed="visibleChannels.includes(ch)"
                                @click="toggleChannel(ch)"
                            >
                                {{ ch }}
                            </v-chip>
                            <v-btn variant="text" size="x-small" color="primary" @click="visibleChannels = [...allChannelNames]">Todos</v-btn>
                            <v-btn variant="text" size="x-small" @click="visibleChannels = []">Ninguno</v-btn>
                        </div>

                        <div class="d-flex flex-wrap align-center ga-2 mt-3">
                            <v-select
                                v-model="selectedTemplateId"
                                :items="templates"
                                item-title="name"
                                item-value="id"
                                label="Plantilla de canales"
                                density="compact"
                                variant="outlined"
                                hide-details
                                clearable
                                prepend-inner-icon="mdi-view-dashboard-outline"
                                style="max-width: 300px; min-width: 220px;"
                                no-data-text="Aún no hay plantillas para este tipo de estudio"
                            >
                                <template #item="{ props: itemProps, item }">
                                    <v-list-item v-bind="itemProps">
                                        <template #append>
                                            <v-chip v-if="item.raw.is_shared" size="x-small" color="primary" variant="tonal" class="mr-1">
                                                Compartida
                                            </v-chip>
                                            <v-btn
                                                v-if="item.raw.is_owner || item.raw.is_shared"
                                                :icon="confirmDeleteId === item.raw.id ? undefined : 'mdi-delete-outline'"
                                                size="x-small"
                                                variant="text"
                                                :color="confirmDeleteId === item.raw.id ? 'error' : undefined"
                                                :aria-label="`Borrar la plantilla ${item.raw.name}`"
                                                @click.stop="deleteTemplate(item.raw.id)"
                                            >
                                                <template v-if="confirmDeleteId === item.raw.id">¿Borrar?</template>
                                            </v-btn>
                                        </template>
                                    </v-list-item>
                                </template>
                            </v-select>
                            <v-chip v-if="selectedTemplate?.is_shared" size="x-small" color="primary" variant="tonal">Compartida</v-chip>
                            <v-btn variant="tonal" size="small" color="primary" prepend-icon="mdi-content-save-outline" @click="openSaveDialog">
                                Guardar como plantilla
                            </v-btn>
                        </div>

                        <div class="d-flex flex-wrap align-center mt-3 filter-row" style="gap: 4px 20px;">
                            <div class="d-flex align-center ga-2">
                                <v-checkbox
                                    v-model="filterEnabled.highpass"
                                    :disabled="!filterCan.highpass"
                                    density="compact"
                                    hide-details
                                    label="Pasa altas"
                                />
                                <v-text-field
                                    v-if="filterEnabled.highpass"
                                    v-model.number="filterValues.highpass"
                                    type="number"
                                    min="0.1"
                                    step="0.1"
                                    variant="outlined"
                                    density="compact"
                                    hide-details
                                    suffix="Hz"
                                    aria-label="Frecuencia de corte del pasa altas"
                                    style="width: 104px;"
                                />
                            </div>
                            <div class="d-flex align-center ga-2">
                                <v-checkbox
                                    v-model="filterEnabled.lowpass"
                                    :disabled="!filterCan.lowpass && !filterEnabled.lowpass"
                                    density="compact"
                                    hide-details
                                    label="Pasa bajas"
                                />
                                <v-text-field
                                    v-if="filterEnabled.lowpass"
                                    v-model.number="filterValues.lowpass"
                                    type="number"
                                    min="1"
                                    step="1"
                                    variant="outlined"
                                    density="compact"
                                    hide-details
                                    suffix="Hz"
                                    aria-label="Frecuencia de corte del pasa bajas"
                                    style="width: 104px;"
                                />
                            </div>
                            <v-checkbox
                                v-model="filterEnabled.notch"
                                :disabled="!filterCan.notch"
                                density="compact"
                                hide-details
                                label="Notch 60 Hz"
                            />
                            <v-checkbox
                                v-model="commonScale"
                                density="compact"
                                hide-details
                                label="Misma escala entre canales"
                            />
                        </div>
                        <div class="text-caption text-medium-emphasis mt-1">
                            Los filtros solo cambian lo que ves; el estudio guardado no se modifica.
                            <span v-if="!filterCan.notch || (filterEnabled.lowpass && !filterCan.lowpass)">{{ nyquistNote }}</span>
                            <span v-if="commonScale"> Los canales marcados con * usan su propia escala.</span>
                        </div>
                    </div>
                </v-expand-transition>

                <v-alert
                    v-if="measureMode && !measureResult"
                    type="warning"
                    variant="tonal"
                    density="compact"
                    class="mt-3"
                >
                    <template v-if="measurePoints.length === 0">Haz clic en el primer punto del trazo.</template>
                    <template v-else>
                        Primer punto: {{ measurePoints[0].channel }} a los {{ formatClock(measurePoints[0].time, 3) }}
                        ({{ formatAmplitude(measurePoints[0].value) }} {{ measurePoints[0].unit }}). Haz clic en el segundo.
                    </template>
                </v-alert>
                <v-alert
                    v-if="measureResult"
                    type="info"
                    variant="tonal"
                    density="compact"
                    closable
                    class="mt-3"
                    @click:close="measureResult = null; measurePoints = []; scheduleRender()"
                >
                    <strong>Medición:</strong>
                    intervalo {{ measureResult.ms.toFixed(0) }} ms<template v-if="measureResult.hz">
                        ({{ isCardio ? `${measureResult.bpm.toFixed(0)} lpm` : `${measureResult.hz.toFixed(1)} Hz` }})</template><template v-if="measureResult.amplitude != null">
                        · diferencia de amplitud {{ formatAmplitude(measureResult.amplitude) }} {{ measureResult.unit }}</template>
                    <span v-if="measureResult.channel1 !== measureResult.channel2">
                        · {{ measureResult.channel1 }} → {{ measureResult.channel2 }}
                    </span>
                    <span v-else> · {{ measureResult.channel1 }}</span>
                </v-alert>
            </v-card>

            <!-- Trazo -->
            <v-card ref="chartCard" variant="outlined" rounded="lg" class="pa-2">
                <div class="d-flex flex-wrap align-center justify-space-between ga-2 px-2 pb-1 text-caption text-medium-emphasis">
                    <span>
                        {{ formatClock(windowStart) }} – {{ formatClock(windowEnd) }} de {{ formatClock(durationSeconds) }}
                    </span>
                    <span>{{ scaleLabel }} · {{ filterSummary }}</span>
                </div>
                <div
                    v-show="channelsToRender.length"
                    ref="chartContainer"
                    class="biosignal-chart"
                    :class="{ 'biosignal-chart--measuring': measureMode }"
                    role="img"
                    :aria-label="`Trazo de ${channelsToRender.length} canales, del segundo ${Math.round(windowStart)} al ${Math.round(windowEnd)}`"
                    @wheel="onWheel"
                />
                <div v-if="channelsToRender.length === 0" class="d-flex align-center justify-center py-12">
                    <div class="text-center text-medium-emphasis">
                        <v-icon size="48" class="mb-2">mdi-chart-line</v-icon>
                        <div class="text-body-2 mb-3">Selecciona al menos un canal para ver el trazo.</div>
                        <v-btn variant="tonal" color="primary" size="small" @click="visibleChannels = [...allChannelNames]">
                            Mostrar todos los canales
                        </v-btn>
                    </div>
                </div>
                <div v-if="canPage && channelsToRender.length" class="px-2 pt-1">
                    <v-slider
                        :model-value="windowStart"
                        :min="0"
                        :max="maxStart"
                        :step="0.5"
                        density="compact"
                        hide-details
                        color="primary"
                        aria-label="Posición en el registro"
                        @update:model-value="setStart"
                    />
                    <div class="text-caption text-medium-emphasis text-center d-none d-md-block">
                        Flechas ← → para cambiar de página · Mayús + flecha avanza un quinto de página
                    </div>
                </div>
            </v-card>

            <!-- Eventos y anotaciones del registro -->
            <v-card v-if="studyData.events?.length" variant="outlined" rounded="lg">
                <v-card-title class="text-subtitle-2 d-flex align-center ga-1">
                    <v-icon size="small">mdi-flag-outline</v-icon>
                    Eventos y anotaciones ({{ studyData.events.length }})
                </v-card-title>
                <v-data-table
                    :headers="[
                        { title: tr('Inicio (s)'), key: 'onset', width: 110 },
                        { title: tr('Duración (s)'), key: 'duration', width: 120 },
                        { title: tr('Descripción'), key: 'description' },
                    ]"
                    :items="studyData.events"
                    density="compact"
                    :items-per-page="10"
                    hover
                    @click:row="jumpToEvent"
                />
            </v-card>
        </template>

        <!-- Guardar plantilla de canales -->
        <v-dialog v-model="saveDialogVisible" max-width="480">
            <v-card rounded="lg">
                <v-card-title class="d-flex align-center ga-2">
                    <v-icon color="primary">mdi-content-save-outline</v-icon>
                    Guardar plantilla de canales
                </v-card-title>
                <v-divider />
                <v-card-text>
                    <p class="text-body-2 text-medium-emphasis mb-3">
                        Se guardan los <strong>{{ visibleChannels.length }}</strong> canales seleccionados, los filtros
                        y la amplitud actuales para estudios de <strong>{{ signalLabel }}</strong>.
                    </p>
                    <v-text-field
                        v-model="newTemplateName"
                        label="Nombre de la plantilla"
                        placeholder="Ej. Epilepsia temporal, Montaje básico…"
                        variant="outlined"
                        density="compact"
                        autofocus
                        :error-messages="templateError"
                        @keyup.enter="saveTemplate"
                    />
                    <v-checkbox v-model="newTemplateShared" density="compact" hide-details color="primary">
                        <template #label>
                            <span class="text-body-2">
                                Compartir con toda mi organización
                                <span class="text-caption text-medium-emphasis d-block">
                                    Cualquier médico de la organización podrá usarla y borrarla.
                                </span>
                            </span>
                        </template>
                    </v-checkbox>
                </v-card-text>
                <v-divider />
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="saveDialogVisible = false">Cancelar</v-btn>
                    <v-btn color="primary" variant="flat" :loading="savingTemplate" @click="saveTemplate">Guardar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
.biosignal-chart {
    width: 100%;
    min-height: 200px;
}

.biosignal-chart--measuring {
    cursor: crosshair;
}

.filter-row :deep(.v-label) {
    font-size: 0.875rem;
}

.settings-toggle {
    background: none;
    border: 0;
    color: inherit;
    cursor: pointer;
    min-height: 32px;
}

.settings-toggle:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: 2px;
    border-radius: 6px;
}
</style>

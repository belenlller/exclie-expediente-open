<script setup>
/**
 * Panel del paciente (vista del médico). Datos: PatientPanelService (2026-11-09).
 * Cada sección tiene su propio estado vacío: que falte una cosa no deja la página en blanco.
 */
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, h } from 'vue';
import PatientProfileCard from '@/Components/V2/PatientProfileCard.vue';
import { useLocale } from '@/composables/useLocale';

const { tr, trEn } = useLocale();

const TrendChart = defineAsyncComponent({
    loader: () => import('@/Components/V2/PatientPanel/TrendChart.vue'),
    loadingComponent: { render: () => h('div', { class: 'panel-skeleton rounded-lg' }) },
    delay: 0,
});

const props = defineProps({
    patient: { type: Object, required: true },
    panel: { type: Object, default: () => ({}) },
    referenceRanges: { type: Object, default: () => ({}) },
});

// ---------------------------------------------------------------- helpers
const fmtDate = (iso, opts = { day: 'numeric', month: 'short', year: 'numeric' }) => {
    if (!iso) return '—';
    const [y, m, d] = String(iso).split('-').map(Number);
    return new Intl.DateTimeFormat('es-MX', opts).format(new Date(y, (m || 1) - 1, d || 1));
};
const fmtNum = (v, digits = 1) => (v === null || v === undefined ? '—' : Number(v).toLocaleString('es-MX', { maximumFractionDigits: digits }));
const last = (arr) => (arr?.length ? arr[arr.length - 1] : null);
const first = (arr) => (arr?.length ? arr[0] : null);

const goToRecord = (tab = null) => {
    const url = route('v2.patients.show', props.patient.id);
    router.visit(tab ? `${url}?tab=${tab}` : url);
};

const vitals = computed(() => props.panel?.vitals ?? {});
const reported = computed(() => props.panel?.reported ?? {});
const labs = computed(() => props.panel?.labs ?? { trends: [], recent: [], total: 0 });
const studies = computed(() => props.panel?.studies ?? []);
const treatment = computed(() => props.panel?.treatment ?? { current: null, reported_by_patient: [] });
const diagnoses = computed(() => props.panel?.diagnoses ?? []);
const summary = computed(() => props.panel?.summary ?? {});

const SOURCE_LABEL = { consulta: trEn('fuente')('consulta'), antropometria: tr('antropometría'), paciente: tr('reportado por el paciente') };

// ---------------------------------------------------------------- estado por rango de referencia
// Llaves de reference_ranges (seeder): bp_sys, bp_dia, hr, rr, temp, spo2, glucose, bmi
const STATUS = {
    normal: { label: tr('Normal'), color: 'success', icon: 'mdi-check-circle-outline' },
    warn: { label: tr('Vigilar'), color: 'warning', icon: 'mdi-alert-outline' },
    critical: { label: tr('Fuera de rango'), color: 'error', icon: 'mdi-alert-octagon-outline' },
};
function rangeStatus(key, value) {
    const r = props.referenceRanges?.[key];
    if (!r || value === null || value === undefined) return null;
    const inRange = (pair) => Array.isArray(pair) && !(pair[0] === 0 && pair[1] === 0) && value >= pair[0] && value <= pair[1];
    if (inRange(r.normal)) return STATUS.normal;
    if (inRange(r.warn)) return STATUS.warn;
    return STATUS.critical;
}
function worst(a, b) {
    const rank = (s) => (s === STATUS.critical ? 2 : s === STATUS.warn ? 1 : s ? 0 : -1);
    return rank(a) >= rank(b) ? a : b;
}
function bmiCategory(bmi) {
    if (bmi === null || bmi === undefined) return null;
    if (bmi < 18.5) return { label: tr('Bajo peso'), color: 'warning', icon: 'mdi-alert-outline' };
    if (bmi < 25) return { label: tr('Normal'), color: 'success', icon: 'mdi-check-circle-outline' };
    if (bmi < 30) return { label: tr('Sobrepeso'), color: 'warning', icon: 'mdi-alert-outline' };
    if (bmi < 35) return { label: tr('Obesidad I'), color: 'error', icon: 'mdi-alert-octagon-outline' };
    if (bmi < 40) return { label: tr('Obesidad II'), color: 'error', icon: 'mdi-alert-octagon-outline' };
    return { label: tr('Obesidad III'), color: 'error', icon: 'mdi-alert-octagon-outline' };
}

// ---------------------------------------------------------------- tarjetas de resumen
const tiles = computed(() => {
    const w = vitals.value.weight ?? [];
    const bmi = vitals.value.bmi ?? [];
    const waist = vitals.value.waist ?? [];
    const bp = vitals.value.bp ?? [];

    const trendLine = (arr, unit, digits = 1) => {
        if (arr.length < 2) return null;
        const delta = last(arr).value - first(arr).value;
        const sign = delta > 0 ? '+' : delta < 0 ? '−' : '±';
        return tr`${sign}${fmtNum(Math.abs(delta), digits)} ${unit} desde ${fmtDate(first(arr).date, { month: 'short', year: 'numeric' })}`;
    };
    const simple = (key, label, icon, unit, digits, rangeKey) => {
        const p = last(vitals.value[key] ?? []);
        return { key, label, icon, unit, optional: true, value: p ? fmtNum(p.value, digits) : null, date: p?.date, source: p?.source, status: rangeKey ? rangeStatus(rangeKey, p?.value) : null };
    };

    const lw = last(w); const lb = last(bmi); const lwa = last(waist); const lbp = last(bp);
    const reportedBp = last(reported.value.bp ?? []);

    return [
        { key: 'weight', label: tr('Peso'), icon: 'mdi-scale-bathroom', value: lw ? fmtNum(lw.value) : null, unit: 'kg', date: lw?.date, source: lw?.source, trend: trendLine(w, 'kg') },
        { key: 'bmi', label: tr('IMC'), icon: 'mdi-human', value: lb ? fmtNum(lb.value) : null, unit: 'kg/m²', date: lb?.date, source: lb?.source, status: bmiCategory(lb?.value), trend: trendLine(bmi, tr('puntos')), derived: lb?.derived },
        { key: 'waist', label: tr('Cintura'), icon: 'mdi-tape-measure', value: lwa ? fmtNum(lwa.value, 0) : null, unit: 'cm', date: lwa?.date, source: lwa?.source, trend: trendLine(waist, 'cm', 0), optional: true },
        lbp
            ? { key: 'bp', label: tr('Tensión arterial'), icon: 'mdi-heart-pulse', value: `${fmtNum(lbp.value, 0)}/${fmtNum(lbp.value2, 0)}`, unit: 'mmHg', date: lbp.date, source: lbp.source, status: worst(rangeStatus('bp_sys', lbp.value), rangeStatus('bp_dia', lbp.value2)) }
            : { key: 'bp', label: tr('Tensión arterial'), icon: 'mdi-heart-pulse', value: null, unit: 'mmHg', hint: reportedBp ? tr`Última reportada por el paciente: ${fmtNum(reportedBp.value, 0)}/${fmtNum(reportedBp.value2, 0)} mmHg (${fmtDate(reportedBp.date)})` : null },
        simple('pulse', tr('Frecuencia cardiaca'), 'mdi-heart-outline', tr('lpm'), 0, 'hr'),
        simple('glucose', tr('Glucosa capilar'), 'mdi-water-outline', 'mg/dL', 0, 'glucose'),
        simple('sat', tr('Saturación O₂'), 'mdi-lungs', '%', 0, 'spo2'),
        simple('temp', tr('Temperatura'), 'mdi-thermometer', '°C', 1, 'temp'),
    ].filter((t) => !t.optional || t.value !== null);
});

// ---------------------------------------------------------------- gráficas
const weightSeries = computed(() => {
    const out = [];
    if (vitals.value.weight?.length) out.push({ name: tr('Registro clínico'), slot: 0, points: vitals.value.weight });
    if (reported.value.weight?.length) out.push({ name: tr('Reportado por el paciente'), slot: 0, dashed: true, points: reported.value.weight });
    return out;
});
const bmiSeries = computed(() => (vitals.value.bmi?.length ? [{ name: tr('IMC'), slot: 0, points: vitals.value.bmi }] : []));
const bmiHasDerived = computed(() => (vitals.value.bmi ?? []).some((p) => p.derived));
const bpSeries = computed(() => {
    const out = [];
    const clinical = vitals.value.bp ?? [];
    const rep = reported.value.bp ?? [];
    if (clinical.length) {
        out.push({ name: tr('Sistólica'), slot: 0, points: clinical.map((p) => ({ date: p.date, value: p.value })) });
        out.push({ name: tr('Diastólica'), slot: 1, points: clinical.map((p) => ({ date: p.date, value: p.value2 })) });
    }
    if (rep.length) {
        out.push({ name: tr('Sistólica (paciente)'), slot: 0, dashed: true, points: rep.map((p) => ({ date: p.date, value: p.value })) });
        out.push({ name: tr('Diastólica (paciente)'), slot: 1, dashed: true, points: rep.map((p) => ({ date: p.date, value: p.value2 })) });
    }
    return out;
});
const bpOnlyReported = computed(() => !(vitals.value.bp ?? []).length && (reported.value.bp ?? []).length > 0);

// Tabla de signos por fecha (también es la vista accesible de las gráficas)
const vitalsTable = computed(() => {
    const keys = ['bp', 'pulse', 'resp', 'temp', 'sat', 'glucose', 'weight', 'bmi'];
    const byDate = {};
    for (const k of keys) {
        for (const p of vitals.value[k] ?? []) {
            byDate[p.date] ??= { date: p.date };
            byDate[p.date][k] = k === 'bp' ? `${fmtNum(p.value, 0)}/${fmtNum(p.value2, 0)}` : fmtNum(p.value, ['temp', 'weight', 'bmi'].includes(k) ? 1 : 0);
        }
    }
    return Object.values(byDate).sort((a, b) => b.date.localeCompare(a.date)).slice(0, 12);
});
const tableHasVitals = computed(() => vitalsTable.value.some((r) => r.bp || r.pulse || r.resp || r.temp || r.sat || r.glucose));

// ---------------------------------------------------------------- laboratorios
const SPARK = { W: 120, H: 32, pad: 4 };
const sparkCoords = (points) => {
    const vals = points.map((p) => p.value);
    const min = Math.min(...vals); const max = Math.max(...vals);
    const span = max - min || 1;
    return points.map((p, i) => ({
        x: points.length === 1 ? SPARK.W / 2 : SPARK.pad + (i * (SPARK.W - SPARK.pad * 2)) / (points.length - 1),
        y: SPARK.H - SPARK.pad - ((p.value - min) / span) * (SPARK.H - SPARK.pad * 2),
    }));
};
const sparkPath = (points) => sparkCoords(points).map((c, idx) => `${idx ? 'L' : 'M'}${c.x.toFixed(1)},${c.y.toFixed(1)}`).join(' ');
const sparkEnd = (points) => last(sparkCoords(points));
const FLAG = {
    alto: { label: tr('Alto'), color: 'error', icon: 'mdi-arrow-up-bold' },
    bajo: { label: tr('Bajo'), color: 'warning', icon: 'mdi-arrow-down-bold' },
};
const deltaText = (t) => {
    if (t.delta === null || t.delta === undefined || !t.previous) return tr('Un solo registro');
    const sign = t.delta > 0 ? '↑' : t.delta < 0 ? '↓' : '=';
    return `${sign} ${fmtNum(Math.abs(t.delta), 2)} ${t.unit ?? ''} contra ${fmtDate(t.previous.date)}`.replace(/\s+/g, ' ');
};

// ---------------------------------------------------------------- estudios
const STUDY_ICON = { biosignal: 'mdi-pulse', radiology: 'mdi-radiology-box' };

const RANGE_LABEL = { bp_sys: tr('T/A sistólica'), bp_dia: tr('T/A diastólica'), hr: tr('Frecuencia cardiaca'), rr: tr('Frecuencia respiratoria'), temp: tr('Temperatura'), spo2: tr('Saturación O₂'), glucose: tr('Glucosa'), bmi: tr('IMC') };

const hasAnything = computed(() => (summary.value.consultations_count ?? 0) > 0
    || weightSeries.value.length || bpSeries.value.length || labs.value.total > 0 || studies.value.length);
</script>

<template>
    <Head :title="`Panel - ${patient.first_name} ${patient.paternal_last_name}`" />

    <LayoutV2 title="Panel del Paciente">
        <div class="panel-page">
            <!-- Encabezado -->
            <div class="d-flex align-center ga-4 flex-wrap mb-4">
                <v-btn variant="text" prepend-icon="mdi-arrow-left" @click="goToRecord()">
                    Volver al expediente
                </v-btn>
                <PatientProfileCard :patient="patient" size="compact" />
            </div>

            <v-card variant="tonal" color="primary" class="mb-4" rounded="lg">
                <v-card-text class="d-flex flex-wrap align-center ga-4">
                    <div class="d-flex align-center ga-2">
                        <v-icon icon="mdi-stethoscope" />
                        <span class="text-body-1">
                            <strong>{{ summary.consultations_count ?? 0 }}</strong>
                            {{ summary.consultations_count === 1 ? 'consulta' : 'consultas' }}
                        </span>
                    </div>
                    <div v-if="summary.first_consultation_at" class="text-body-2">
                        Primera: {{ fmtDate(summary.first_consultation_at) }} · Última: {{ fmtDate(summary.last_consultation_at) }}
                    </div>
                    <v-spacer />
                    <div v-if="diagnoses.length" class="d-flex flex-wrap ga-2">
                        <v-chip
                            v-for="dx in diagnoses"
                            :key="dx.label"
                            size="small"
                            variant="outlined"
                            :prepend-icon="dx.is_primary ? 'mdi-star-outline' : undefined"
                        >
                            {{ dx.label }}
                        </v-chip>
                    </div>
                </v-card-text>
            </v-card>

            <v-alert
                v-if="summary.restricted_to_own_consultations"
                type="info"
                variant="tonal"
                density="compact"
                class="mb-4"
                icon="mdi-lock-outline"
            >
                Solo se muestran los signos de las consultas que tú registraste con este paciente.
            </v-alert>

            <v-alert v-if="!hasAnything" type="info" variant="tonal" class="mb-4" icon="mdi-information-outline">
                Este expediente aún no tiene consultas, mediciones, laboratorios ni estudios. Lo que se registre aparecerá aquí.
            </v-alert>

            <!-- Resumen de signos -->
            <v-row dense class="mb-2">
                <v-col v-for="t in tiles" :key="t.key" cols="6" md="4" lg="3">
                    <v-card class="h-100" rounded="lg" variant="flat" border>
                        <v-card-text>
                            <div class="d-flex align-center ga-2 text-medium-emphasis mb-1">
                                <v-icon :icon="t.icon" size="18" />
                                <span class="text-body-2">{{ t.label }}</span>
                            </div>
                            <template v-if="t.value !== null">
                                <div class="d-flex align-baseline ga-1">
                                    <span class="text-h4 font-weight-medium">{{ t.value }}</span>
                                    <span class="text-body-2 text-medium-emphasis">{{ t.unit }}</span>
                                </div>
                                <div class="d-flex flex-wrap align-center ga-2 mt-1">
                                    <v-chip v-if="t.status" size="x-small" :color="t.status.color" variant="tonal" :prepend-icon="t.status.icon">
                                        {{ t.status.label }}
                                    </v-chip>
                                    <span class="text-caption text-medium-emphasis">
                                        {{ fmtDate(t.date) }}<template v-if="t.source"> · {{ SOURCE_LABEL[t.source] }}</template><template v-if="t.derived"> · calculado</template>
                                    </span>
                                </div>
                                <div v-if="t.trend" class="text-caption text-medium-emphasis mt-1">{{ t.trend }}</div>
                            </template>
                            <template v-else>
                                <div class="text-body-1 text-medium-emphasis mt-2">Sin registro</div>
                                <div class="text-caption text-medium-emphasis mt-1">
                                    {{ t.hint || 'Se registra en la consulta o en la antropometría.' }}
                                </div>
                            </template>
                        </v-card-text>
                    </v-card>
                </v-col>
            </v-row>

            <!-- Peso e IMC -->
            <v-row dense class="mb-2">
                <v-col cols="12" md="6">
                    <v-card class="h-100" rounded="lg" variant="flat" border>
                        <v-card-item>
                            <v-card-title class="text-subtitle-1 font-weight-medium">Evolución del peso</v-card-title>
                            <v-card-subtitle class="text-wrap">kg · consultas y antropometría</v-card-subtitle>
                        </v-card-item>
                        <v-card-text>
                            <TrendChart v-if="weightSeries.length" :series="weightSeries" unit="kg" aria-label="Evolución del peso en kilogramos" />
                            <div v-else class="panel-empty">
                                <v-icon icon="mdi-scale-bathroom" size="36" class="text-medium-emphasis" />
                                <div class="text-body-2 text-medium-emphasis">Sin pesos registrados en consultas ni en antropometría.</div>
                            </div>
                        </v-card-text>
                    </v-card>
                </v-col>
                <v-col cols="12" md="6">
                    <v-card class="h-100" rounded="lg" variant="flat" border>
                        <v-card-item>
                            <v-card-title class="text-subtitle-1 font-weight-medium">Índice de masa corporal</v-card-title>
                            <v-card-subtitle class="text-wrap">kg/m² · banda gris = rango normal (OMS)</v-card-subtitle>
                        </v-card-item>
                        <v-card-text>
                            <TrendChart
                                v-if="bmiSeries.length"
                                :series="bmiSeries"
                                unit="kg/m²"
                                :band="{ from: 18.5, to: 24.9, label: tr('Normal 18.5–24.9') }"
                                aria-label="Evolución del índice de masa corporal"
                            />
                            <div v-else class="panel-empty">
                                <v-icon icon="mdi-human" size="36" class="text-medium-emphasis" />
                                <div class="text-body-2 text-medium-emphasis">Sin IMC: hace falta peso y talla registrados.</div>
                            </div>
                            <div v-if="bmiHasDerived" class="text-caption text-medium-emphasis mt-2">
                                Algunos puntos se calcularon con la talla registrada (peso / talla²) porque no se capturó el IMC.
                            </div>
                        </v-card-text>
                    </v-card>
                </v-col>
            </v-row>

            <!-- Signos vitales -->
            <v-row dense class="mb-2">
                <v-col cols="12" md="6">
                    <v-card class="h-100" rounded="lg" variant="flat" border>
                        <v-card-item>
                            <v-card-title class="text-subtitle-1 font-weight-medium">Tensión arterial</v-card-title>
                            <v-card-subtitle class="text-wrap">mmHg · línea punteada = reportada por el paciente</v-card-subtitle>
                        </v-card-item>
                        <v-card-text>
                            <TrendChart v-if="bpSeries.length" :series="bpSeries" unit="mmHg" :decimals="0" aria-label="Evolución de la tensión arterial" />
                            <div v-else class="panel-empty">
                                <v-icon icon="mdi-heart-pulse" size="36" class="text-medium-emphasis" />
                                <div class="text-body-2 text-medium-emphasis">Ninguna consulta registra tensión arterial todavía.</div>
                            </div>
                            <div v-if="bpOnlyReported" class="text-caption text-medium-emphasis mt-2">
                                Solo hay tomas reportadas por el paciente desde su app; no son registro clínico.
                            </div>
                        </v-card-text>
                    </v-card>
                </v-col>
                <v-col cols="12" md="6">
                    <v-card class="h-100" rounded="lg" variant="flat" border>
                        <v-card-item>
                            <v-card-title class="text-subtitle-1 font-weight-medium">Signos por fecha</v-card-title>
                            <v-card-subtitle class="text-wrap">Últimos 12 registros clínicos</v-card-subtitle>
                        </v-card-item>
                        <v-card-text>
                            <v-table v-if="vitalsTable.length" density="compact" class="panel-table">
                                <thead>
                                    <tr>
                                        <th>Fecha</th>
                                        <th class="text-end">T/A</th>
                                        <th class="text-end">FC</th>
                                        <th class="text-end">FR</th>
                                        <th class="text-end">Temp</th>
                                        <th class="text-end">SatO₂</th>
                                        <th class="text-end">Glu</th>
                                        <th class="text-end">Peso</th>
                                        <th class="text-end">IMC</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="r in vitalsTable" :key="r.date">
                                        <td>{{ fmtDate(r.date) }}</td>
                                        <td class="text-end">{{ r.bp ?? '—' }}</td>
                                        <td class="text-end">{{ r.pulse ?? '—' }}</td>
                                        <td class="text-end">{{ r.resp ?? '—' }}</td>
                                        <td class="text-end">{{ r.temp ?? '—' }}</td>
                                        <td class="text-end">{{ r.sat ?? '—' }}</td>
                                        <td class="text-end">{{ r.glucose ?? '—' }}</td>
                                        <td class="text-end">{{ r.weight ?? '—' }}</td>
                                        <td class="text-end">{{ r.bmi ?? '—' }}</td>
                                    </tr>
                                </tbody>
                            </v-table>
                            <div v-else class="panel-empty">
                                <v-icon icon="mdi-table" size="36" class="text-medium-emphasis" />
                                <div class="text-body-2 text-medium-emphasis">Sin signos registrados.</div>
                            </div>
                            <div v-if="vitalsTable.length && !tableHasVitals" class="text-caption text-medium-emphasis mt-2">
                                Las consultas no registran T/A, FC, FR, temperatura ni saturación: solo hay somatometría.
                            </div>
                        </v-card-text>
                    </v-card>
                </v-col>
            </v-row>

            <!-- Laboratorios -->
            <v-card class="mb-4" rounded="lg" variant="flat" border>
                <v-card-item>
                    <v-card-title class="text-subtitle-1 font-weight-medium">Laboratorios clave</v-card-title>
                    <v-card-subtitle class="text-wrap">Último valor, cambio contra el anterior y evolución</v-card-subtitle>
                    <template #append>
                        <v-btn variant="text" size="small" append-icon="mdi-arrow-right" @click="goToRecord('resultados')">
                            Ver resultados
                        </v-btn>
                    </template>
                </v-card-item>
                <v-card-text>
                    <v-row v-if="labs.trends.length" dense>
                        <v-col v-for="t in labs.trends" :key="t.key" cols="12" sm="6" lg="4">
                            <div class="lab-tile pa-3 rounded-lg h-100">
                                <div class="d-flex align-center justify-space-between ga-2">
                                    <span class="text-body-2 font-weight-medium text-truncate" :title="t.title">{{ t.title }}</span>
                                    <v-chip v-if="t.flag" size="x-small" :color="FLAG[t.flag].color" variant="tonal" :prepend-icon="FLAG[t.flag].icon">
                                        {{ FLAG[t.flag].label }}
                                    </v-chip>
                                </div>
                                <div class="d-flex align-end justify-space-between ga-2 mt-1">
                                    <div class="min-w-0">
                                        <span class="text-h5 font-weight-medium">{{ fmtNum(t.last.value, 2) }}</span>
                                        <span class="text-body-2 text-medium-emphasis ms-1">{{ t.unit }}</span>
                                        <div class="text-caption text-medium-emphasis">
                                            {{ fmtDate(t.last.date) }}<template v-if="t.reference_range"> · ref. {{ t.reference_range }}</template>
                                        </div>
                                    </div>
                                    <svg
                                        v-if="t.points.length > 1"
                                        class="text-primary flex-shrink-0"
                                        :width="SPARK.W"
                                        :height="SPARK.H"
                                        :viewBox="`0 0 ${SPARK.W} ${SPARK.H}`"
                                        role="img"
                                        :aria-label="`Evolución de ${t.title}`"
                                    >
                                        <path :d="sparkPath(t.points)" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                        <circle :cx="sparkEnd(t.points).x" :cy="sparkEnd(t.points).y" r="3.5" fill="currentColor" />
                                    </svg>
                                </div>
                                <div class="text-caption text-medium-emphasis mt-1">{{ deltaText(t) }}</div>
                            </div>
                        </v-col>
                    </v-row>
                    <div v-else-if="!labs.recent.length" class="panel-empty">
                        <v-icon icon="mdi-flask-outline" size="36" class="text-medium-emphasis" />
                        <div class="text-body-2 text-medium-emphasis">
                            Sin resultados de laboratorio en el expediente.
                        </div>
                    </div>

                    <template v-if="labs.recent.length">
                        <v-divider v-if="labs.trends.length" class="my-3" />
                        <div v-else class="text-caption text-medium-emphasis mb-2">
                            Ningún resultado trae valor numérico capturado, así que no hay tendencia que graficar.
                        </div>
                        <div class="text-body-2 font-weight-medium mb-1">Otros resultados (texto o archivo)</div>
                        <v-list density="compact" class="bg-transparent pa-0">
                            <v-list-item v-for="r in labs.recent" :key="r.id" class="px-0">
                                <template #prepend>
                                    <v-icon :icon="r.has_attachment ? 'mdi-paperclip' : 'mdi-flask-outline'" size="18" class="text-medium-emphasis" />
                                </template>
                                <v-list-item-title class="text-body-2">
                                    {{ r.title }}
                                    <template v-if="r.value !== null"> · <strong>{{ fmtNum(r.value, 2) }}</strong> {{ r.unit }}</template>
                                </v-list-item-title>
                                <v-list-item-subtitle class="text-caption">
                                    {{ fmtDate(r.date) }}<template v-if="r.excerpt"> · {{ r.excerpt }}</template>
                                </v-list-item-subtitle>
                            </v-list-item>
                        </v-list>
                    </template>
                </v-card-text>
            </v-card>

            <!-- Estudios y tratamiento -->
            <v-row dense class="mb-2">
                <v-col cols="12" md="6">
                    <v-card class="h-100" rounded="lg" variant="flat" border>
                        <v-card-item>
                            <v-card-title class="text-subtitle-1 font-weight-medium">Estudios recientes</v-card-title>
                            <v-card-subtitle class="text-wrap">Imagen y bioseñales</v-card-subtitle>
                        </v-card-item>
                        <v-card-text>
                            <v-list v-if="studies.length" density="compact" class="bg-transparent pa-0">
                                <v-list-item
                                    v-for="s in studies"
                                    :key="s.id"
                                    class="px-0"
                                    rounded="lg"
                                    @click="goToRecord(s.tab)"
                                >
                                    <template #prepend>
                                        <v-avatar size="36" color="secondary" variant="tonal" class="me-3">
                                            <v-icon :icon="STUDY_ICON[s.kind] || 'mdi-file-chart-outline'" size="20" />
                                        </v-avatar>
                                    </template>
                                    <v-list-item-title class="text-body-2 font-weight-medium">{{ s.title }}</v-list-item-title>
                                    <v-list-item-subtitle class="text-caption">
                                        {{ fmtDate(s.date) }}<template v-if="s.detail"> · {{ s.detail }}</template>
                                    </v-list-item-subtitle>
                                    <template #append>
                                        <v-chip size="x-small" variant="outlined">{{ s.kind_label }}</v-chip>
                                    </template>
                                </v-list-item>
                            </v-list>
                            <div v-else class="panel-empty">
                                <v-icon icon="mdi-radiology-box-outline" size="36" class="text-medium-emphasis" />
                                <div class="text-body-2 text-medium-emphasis">Sin estudios de imagen ni bioseñales.</div>
                            </div>
                        </v-card-text>
                    </v-card>
                </v-col>
                <v-col cols="12" md="6">
                    <v-card class="h-100" rounded="lg" variant="flat" border>
                        <v-card-item>
                            <v-card-title class="text-subtitle-1 font-weight-medium">Tratamiento</v-card-title>
                            <v-card-subtitle class="text-wrap">
                                Receta más reciente<template v-if="treatment.current"> · {{ fmtDate(treatment.current.date) }}</template>
                            </v-card-subtitle>
                            <template #append>
                                <v-btn variant="text" size="small" append-icon="mdi-arrow-right" @click="goToRecord('recetas')">
                                    Ver recetas
                                </v-btn>
                            </template>
                        </v-card-item>
                        <v-card-text>
                            <v-list v-if="treatment.current" density="compact" class="bg-transparent pa-0">
                                <v-list-item v-for="(rx, i) in treatment.current.items" :key="i" class="px-0">
                                    <template #prepend>
                                        <v-icon icon="mdi-pill" size="18" class="text-medium-emphasis" />
                                    </template>
                                    <v-list-item-title class="text-body-2 font-weight-medium text-wrap">{{ rx.medication }}</v-list-item-title>
                                    <v-list-item-subtitle class="text-caption text-wrap">
                                        {{ [rx.dosage, rx.frequency, rx.duration, rx.route].filter(Boolean).join(' · ') }}
                                    </v-list-item-subtitle>
                                </v-list-item>
                            </v-list>
                            <div v-else class="panel-empty">
                                <v-icon icon="mdi-prescription" size="36" class="text-medium-emphasis" />
                                <div class="text-body-2 text-medium-emphasis">Ninguna consulta tiene receta.</div>
                            </div>

                            <template v-if="treatment.reported_by_patient?.length">
                                <v-divider class="my-3" />
                                <div class="text-caption text-medium-emphasis mb-2">Medicamentos que el paciente reporta tomar (no verificados)</div>
                                <div class="d-flex flex-wrap ga-2">
                                    <v-chip v-for="m in treatment.reported_by_patient" :key="m" size="small" variant="tonal" prepend-icon="mdi-account-outline">
                                        {{ m }}
                                    </v-chip>
                                </div>
                            </template>
                        </v-card-text>
                    </v-card>
                </v-col>
            </v-row>

            <!-- Rangos de referencia (consulta rápida) -->
            <v-expansion-panels v-if="Object.keys(referenceRanges || {}).length" variant="accordion" class="mb-4">
                <v-expansion-panel elevation="0" rounded="lg" class="border">
                    <v-expansion-panel-title>
                        <v-icon icon="mdi-information-outline" class="me-2" size="20" />
                        Rangos de referencia para su edad y sexo
                    </v-expansion-panel-title>
                    <v-expansion-panel-text>
                        <v-row dense>
                            <v-col v-for="r in Object.values(referenceRanges)" :key="r.vital" cols="12" sm="6" lg="4">
                                <div class="text-body-2 font-weight-medium">
                                    {{ RANGE_LABEL[r.vital] || r.vital }}
                                    <span class="text-caption text-medium-emphasis">({{ r.unit }})</span>
                                </div>
                                <div class="text-caption text-medium-emphasis">
                                    Normal {{ r.normal[0] }}–{{ r.normal[1] }} · Vigilar {{ r.warn[0] }}–{{ r.warn[1] }}<template v-if="r.notes"> · {{ r.notes }}</template>
                                </div>
                            </v-col>
                        </v-row>
                    </v-expansion-panel-text>
                </v-expansion-panel>
            </v-expansion-panels>
        </div>
    </LayoutV2>
</template>

<style scoped>
.panel-page {
    max-width: 1400px;
}
.panel-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 160px;
    text-align: center;
    padding: 16px;
}
.lab-tile {
    border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    background: rgb(var(--v-theme-surface));
}
.min-w-0 {
    min-width: 0;
}
.panel-table th,
.panel-table td {
    white-space: nowrap;
}
:deep(.panel-skeleton) {
    height: 240px;
    background: rgba(var(--v-theme-on-surface), 0.06);
    animation: panel-pulse 1.2s ease-in-out infinite;
}
@keyframes panel-pulse {
    50% { opacity: 0.5; }
}
</style>

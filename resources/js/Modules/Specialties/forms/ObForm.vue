<script setup>
import DateTextField from '@/Components/V2/DateTextField.vue';
import { computed, onMounted, ref, watch } from 'vue';
import { datingByLmp, datingByUltrasound, daysBetween } from '@/Utils/pregnancyDating';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

/**
 * Consulta Obstétrica.
 *
 * Forma de specialty_data (backward-compatible, solo se agregan claves):
 *   embarazo:    fum, alto_riesgo, notas, sdg, fpp, trimestre (originales)
 *                + sdg_dias, sdg_texto, gestas, partos, cesareas, abortos,
 *                  usg_fecha, usg_semanas, usg_dias, fpp_usg, sdg_usg_texto, fpp_metodo
 *   evolucion:   afu, fcf, presentacion, mov_fetales, edema, sonografia, notas (originales)
 *                + peso_fetal_gr, placenta, liquido_amniotico
 *   seguimiento: proxima_cita
 *
 * Lee además la forma plana de las consultas migradas de FileMaker (OBSTET_IMPORTADA):
 * fum, peso_fetal_gr, placenta, liquido_amniotico, sonografia_obstetrica, f_prox_cita.
 */
const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    patient: { type: Object, default: null },
    lastObstetricFum: { type: String, default: null },
    consultedAt: { type: String, default: null },
    // Antecedente gineco-obstétrico de la paciente (texto), solo como referencia.
    historySummary: { type: String, default: null },
});
const emit = defineEmits(['update:modelValue']);

const data = computed({
    get: () => props.modelValue ?? {},
    set: (v) => emit('update:modelValue', v),
});

// Claves planas de las consultas migradas de FileMaker → sección/clave actual.
const LEGACY_FLAT = {
    'embarazo.fum': 'fum',
    'evolucion.peso_fetal_gr': 'peso_fetal_gr',
    'evolucion.placenta': 'placenta',
    'evolucion.liquido_amniotico': 'liquido_amniotico',
    'evolucion.sonografia': 'sonografia_obstetrica',
    'seguimiento.proxima_cita': 'f_prox_cita',
};

function get(section, key, fallback = null) {
    const v = data.value?.[section]?.[key];
    if (v !== undefined && v !== null && v !== '') return v;
    const legacy = LEGACY_FLAT[`${section}.${key}`];
    if (legacy) {
        const lv = data.value?.[legacy];
        if (lv !== undefined && lv !== null && lv !== '') return lv;
    }
    return fallback;
}

// Última versión emitida: varias escrituras en el mismo tick (p. ej. el cálculo de FPP justo
// después de capturar la FUM) parten de ella y no del modelValue aún sin refrescar, para no pisarse.
let latest = null;
watch(() => props.modelValue, (v) => { latest = v ?? {}; });

function patch(section, values) {
    const base = latest ?? data.value;
    const current = { ...base };
    current[section] = { ...(base?.[section] ?? {}), ...values };
    latest = current;
    data.value = current;
}

function update(section, key, value) {
    patch(section, { [key]: value });
}

const num = (v) => (v === '' || v === null || v === undefined || Number.isNaN(Number(v)) ? null : Number(v));

const consultDate = computed(() => (props.consultedAt ? String(props.consultedAt).slice(0, 10) : null));

// ── Fechado ─────────────────────────────────────────────────────────────
const byLmp = computed(() => datingByLmp(get('embarazo', 'fum'), consultDate.value));
const byUsg = computed(() => datingByUltrasound(
    get('embarazo', 'usg_fecha'),
    get('embarazo', 'usg_semanas'),
    get('embarazo', 'usg_dias'),
    consultDate.value,
));

// Diferencia FUM vs USG y umbral de re-fechado (ACOG Committee Opinion 700) según la edad
// gestacional al momento del ultrasonido.
const usgGaDays = computed(() => {
    const w = num(get('embarazo', 'usg_semanas'));
    return w === null ? null : w * 7 + (num(get('embarazo', 'usg_dias')) ?? 0);
});
const redateThreshold = computed(() => {
    const ga = usgGaDays.value;
    if (ga === null) return null;
    if (ga < 63) return 5;
    if (ga < 112) return 7;
    if (ga < 154) return 10;
    if (ga < 196) return 14;
    return 21;
});
const lmpUsgDiff = computed(() => {
    if (!byLmp.value || !byUsg.value) return null;
    return byLmp.value.totalDays - byUsg.value.totalDays;
});
const suggestUsgDating = computed(() =>
    lmpUsgDiff.value !== null && redateThreshold.value !== null && Math.abs(lmpUsgDiff.value) > redateThreshold.value,
);

const fppMethod = computed(() => get('embarazo', 'fpp_metodo') || (byUsg.value && !byLmp.value ? 'usg' : 'fum'));
const definitive = computed(() => (fppMethod.value === 'usg' ? byUsg.value : byLmp.value) ?? byUsg.value ?? byLmp.value);

// Guarda los cálculos en specialty_data para que queden en el expediente, la impresión y el Residente.
// Solo escribe si algún valor cambió: los cálculos son objetos nuevos en cada render y escribir
// siempre provocaba un ciclo (escribir → nuevo modelValue → nuevo cálculo → escribir...).
function patchIfChanged(section, values) {
    const current = (latest ?? data.value)?.[section] ?? {};
    if (Object.entries(values).some(([k, v]) => (current[k] ?? null) !== v)) {
        patch(section, values);
    }
}
watch(() => {
    const r = byLmp.value;
    return {
        sdg: r?.weeks ?? null,
        sdg_dias: r?.days ?? null,
        sdg_texto: r ? (r.outOfRange ? 'Fuera de rango' : r.text) : null,
        fpp: r?.fpp ?? null,
        trimestre: r?.trimester ?? null,
    };
}, (values) => patchIfChanged('embarazo', values), { deep: true });
watch(() => {
    const r = byUsg.value;
    return {
        fpp_usg: r?.fpp ?? null,
        sdg_usg_texto: r ? (r.outOfRange ? 'Fuera de rango' : r.text) : null,
    };
}, (values) => patchIfChanged('embarazo', values), { deep: true });

// FUM de la consulta obstétrica anterior: se propone si corresponde a un embarazo en curso.
const fumFromPrevious = ref(false);
onMounted(() => {
    if (get('embarazo', 'fum') || !props.lastObstetricFum) return;
    const days = daysBetween(props.lastObstetricFum, consultDate.value ?? new Date().toISOString().slice(0, 10));
    if (days !== null && days >= 0 && days <= 300) {
        update('embarazo', 'fum', props.lastObstetricFum);
        fumFromPrevious.value = true;
    }
});

function formatDate(iso) {
    if (!iso) return '—';
    const [y, m, d] = String(iso).slice(0, 10).split('-');
    return `${d}/${m}/${y}`;
}

const presentacionOptions = ['Cefálica', 'Pélvica', 'Transversa', 'Oblicua', 'No valorable'];
const movFetalesOptions = ['Presentes', 'Disminuidos', 'Ausentes', 'No valorable'];
const edemaOptions = ['Ausente', '+', '++', '+++'];
const placentaOptions = ['Anterior', 'Posterior', 'Fúndica', 'Lateral derecha', 'Lateral izquierda', 'Previa', 'Inserción baja'];
const liquidoOptions = ['Normal', 'Oligohidramnios', 'Polihidramnios'];
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <v-alert v-if="historySummary" type="info" variant="tonal" density="compact" icon="mdi-history" class="text-body-2" style="white-space: pre-wrap;">
            <strong>Antecedentes gineco-obstétricos:</strong> {{ historySummary }}
        </v-alert>
        <!-- Sección 1: Embarazo actual y fechado -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="pink">mdi-baby-face-outline</v-icon>
                Embarazo actual
            </div>
            <v-row dense>
                <v-col cols="12" sm="4">
                    <DateTextField
                        :model-value="get('embarazo', 'fum') || null"
                        @update:model-value="update('embarazo', 'fum', $event || null); fumFromPrevious = false"
                        label="FUM (fecha de última menstruación)"
                        :hint="fumFromPrevious ? 'Tomada de la consulta obstétrica anterior' : ''"
                    />
                </v-col>
                <v-col cols="12" sm="8" class="d-flex align-center">
                    <v-checkbox
                        :model-value="get('embarazo', 'alto_riesgo', false)"
                        @update:model-value="update('embarazo', 'alto_riesgo', $event)"
                        label="Embarazo de alto riesgo"
                        density="compact"
                        hide-details
                        color="error"
                    />
                </v-col>
            </v-row>

            <!-- Fechado por ultrasonido (opcional) -->
            <v-row dense class="mt-1">
                <v-col cols="12" sm="4">
                    <DateTextField
                        :model-value="get('embarazo', 'usg_fecha') || null"
                        @update:model-value="update('embarazo', 'usg_fecha', $event || null)"
                        label="Fecha del USG para fechar"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <v-text-field
                        :model-value="get('embarazo', 'usg_semanas', '')"
                        @update:model-value="update('embarazo', 'usg_semanas', num($event))"
                        label="Semanas por USG"
                        type="number"
                        min="0"
                        max="44"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <v-text-field
                        :model-value="get('embarazo', 'usg_dias', '')"
                        @update:model-value="update('embarazo', 'usg_dias', num($event))"
                        label="Días por USG"
                        type="number"
                        min="0"
                        max="6"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>

            <!-- Cálculo -->
            <v-sheet v-if="byLmp || byUsg" rounded="lg" color="primary-container" class="pa-4 mt-3">
                <div class="d-flex align-center justify-space-between flex-wrap ga-2 mb-3">
                    <div class="text-subtitle-2 font-weight-medium">C&aacute;lculo de edad gestacional y FPP</div>
                    <v-btn-toggle
                        v-if="byLmp && byUsg"
                        :model-value="fppMethod"
                        @update:model-value="update('embarazo', 'fpp_metodo', $event)"
                        density="compact"
                        variant="outlined"
                        divided
                        mandatory
                    >
                        <v-btn value="fum" size="small">Usar FUM</v-btn>
                        <v-btn value="usg" size="small">Usar USG</v-btn>
                    </v-btn-toggle>
                </div>
                <v-row dense>
                    <v-col v-if="byLmp" cols="12" :sm="byUsg ? 6 : 12">
                        <div class="text-caption text-medium-emphasis">Por FUM (regla de Naegele: FUM + 280 d&iacute;as)</div>
                        <div class="text-h6 font-weight-bold">{{ byLmp.outOfRange ? 'Fuera de rango' : byLmp.text }}</div>
                        <div class="text-body-2">FPP <strong>{{ formatDate(byLmp.fpp) }}</strong><span v-if="byLmp.trimester"> &middot; {{ byLmp.trimester }}&deg; trimestre</span></div>
                    </v-col>
                    <v-col v-if="byUsg" cols="12" :sm="byLmp ? 6 : 12">
                        <div class="text-caption text-medium-emphasis">Por ultrasonido del {{ formatDate(get('embarazo', 'usg_fecha')) }}</div>
                        <div class="text-h6 font-weight-bold">{{ byUsg.outOfRange ? 'Fuera de rango' : byUsg.text }}</div>
                        <div class="text-body-2">FPP <strong>{{ formatDate(byUsg.fpp) }}</strong><span v-if="byUsg.trimester"> &middot; {{ byUsg.trimester }}&deg; trimestre</span></div>
                    </v-col>
                </v-row>
                <div v-if="byLmp && byUsg && definitive" class="text-body-2 mt-2">
                    FPP definitiva: <strong>{{ formatDate(definitive.fpp) }}</strong> ({{ fppMethod === 'usg' ? 'por ultrasonido' : 'por FUM' }})
                </div>
                <v-alert
                    v-if="suggestUsgDating"
                    type="warning"
                    variant="tonal"
                    density="compact"
                    class="mt-3"
                >
                    FUM y ultrasonido difieren {{ Math.abs(lmpUsgDiff) }} d&iacute;as (umbral {{ redateThreshold }} d&iacute;as para esa edad gestacional, ACOG).
                    Se recomienda fechar por ultrasonido.
                </v-alert>
            </v-sheet>

            <!-- G P C A -->
            <v-row dense class="mt-3">
                <v-col v-for="f in [['gestas', tr('Gestas (G)')], ['partos', tr('Partos (P)')], ['cesareas', tr('Cesáreas (C)')], ['abortos', tr('Abortos (A)')]]" :key="f[0]" cols="6" sm="3">
                    <v-text-field
                        :model-value="get('embarazo', f[0], '')"
                        @update:model-value="update('embarazo', f[0], num($event))"
                        :label="f[1]"
                        type="number"
                        min="0"
                        max="20"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>

            <v-textarea
                :model-value="get('embarazo', 'notas', '')"
                @update:model-value="update('embarazo', 'notas', $event)"
                label="Notas del embarazo"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="2"
                auto-grow
                class="mt-3"
                placeholder="Antecedentes relevantes del embarazo actual..."
            />
        </div>

        <v-divider />

        <!-- Sección 2: Evolución y sonografía obstétrica -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="purple">mdi-chart-line</v-icon>
                Evoluci&oacute;n y sonograf&iacute;a obst&eacute;trica
            </div>
            <v-row dense>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('evolucion', 'afu', '')"
                        @update:model-value="update('evolucion', 'afu', num($event))"
                        label="AFU (cm)"
                        type="number"
                        min="0"
                        max="45"
                        step="0.5"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('evolucion', 'fcf', '')"
                        @update:model-value="update('evolucion', 'fcf', num($event))"
                        label="FCF (lpm)"
                        type="number"
                        min="60"
                        max="220"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('evolucion', 'peso_fetal_gr', '')"
                        @update:model-value="update('evolucion', 'peso_fetal_gr', num($event))"
                        label="Peso fetal (g)"
                        type="number"
                        min="0"
                        max="7000"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-select
                        :model-value="get('evolucion', 'presentacion', null)"
                        @update:model-value="update('evolucion', 'presentacion', $event)"
                        :items="presentacionOptions"
                        label="Presentación"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
            </v-row>

            <v-row dense class="mt-1">
                <v-col cols="6" sm="3">
                    <v-combobox
                        :model-value="get('evolucion', 'placenta', null)"
                        @update:model-value="update('evolucion', 'placenta', $event)"
                        :items="placentaOptions"
                        label="Placenta"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-combobox
                        :model-value="get('evolucion', 'liquido_amniotico', null)"
                        @update:model-value="update('evolucion', 'liquido_amniotico', $event)"
                        :items="liquidoOptions"
                        label="Líquido amniótico"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-select
                        :model-value="get('evolucion', 'mov_fetales', null)"
                        @update:model-value="update('evolucion', 'mov_fetales', $event)"
                        :items="movFetalesOptions"
                        label="Mov. fetales"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-select
                        :model-value="get('evolucion', 'edema', null)"
                        @update:model-value="update('evolucion', 'edema', $event)"
                        :items="edemaOptions"
                        label="Edema"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
            </v-row>

            <v-textarea
                :model-value="get('evolucion', 'sonografia', '')"
                @update:model-value="update('evolucion', 'sonografia', $event)"
                label="Sonografía obstétrica"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="3"
                auto-grow
                class="mt-3"
                placeholder="Hallazgos del ultrasonido obstétrico..."
            />

            <v-textarea
                :model-value="get('evolucion', 'notas', '')"
                @update:model-value="update('evolucion', 'notas', $event)"
                label="Evolución del embarazo"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="2"
                auto-grow
                class="mt-3"
                placeholder="Evolución clínica, complicaciones, indicaciones..."
            />
        </div>

        <v-divider />

        <!-- Sección 3: Seguimiento -->
        <v-row dense>
            <v-col cols="12" sm="4">
                <DateTextField
                        :model-value="get('seguimiento', 'proxima_cita') || null"
                        @update:model-value="update('seguimiento', 'proxima_cita', $event || null)"
                        label="Fecha próxima cita"
                    />
            </v-col>
        </v-row>
    </div>
</template>

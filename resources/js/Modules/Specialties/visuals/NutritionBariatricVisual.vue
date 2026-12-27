<script setup>
import { computed, watchEffect } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    patient: { type: Object, default: null },
    specialtyData: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);

const vdata = computed({
    get: () => props.modelValue ?? {},
    set: (v) => emit('update:modelValue', v),
});

watchEffect(() => {
    if ((vdata.value?.version ?? null) === null) {
        vdata.value = { ...(vdata.value ?? {}), version: 1 };
    }
});

// Fuente de datos: si specialtyData viene poblado úsalo, si no, usa modelValue (auto-contained)
const sd = computed(() => {
    const a = props.specialtyData ?? {};
    if (Object.keys(a).length > 0) return a;
    return props.modelValue ?? {};
});

// ====== Tiles existentes ======
const antrop = computed(() => sd.value?.antropometria ?? {});
const labs = computed(() => sd.value?.laboratorios ?? {});
const bari = computed(() => sd.value?.bariatria ?? {});

const bmi = computed(() => antrop.value?.imc ?? null);
const bmiInfo = computed(() => {
    const v = Number(bmi.value);
    if (!Number.isFinite(v)) return { label: '\u2014', color: 'grey' };
    if (v < 18.5) return { label: tr('Bajo peso'), color: 'info' };
    if (v < 25) return { label: tr('Normal'), color: 'success' };
    if (v < 30) return { label: tr('Sobrepeso'), color: 'warning' };
    if (v < 35) return { label: tr('Obesidad I'), color: 'orange' };
    if (v < 40) return { label: tr('Obesidad II'), color: 'error' };
    return { label: tr('Obesidad III'), color: 'error' };
});

// ====== 1. Fenotipo dominante ======
const fenotipoColorMap = {
    adiposidad_central: 'red',
    disglucemia_ir: 'orange',
    dislipidemia: 'amber',
    htn: 'pink',
    higado_graso: 'brown',
    inflamacion_cronica: 'deep-orange',
    sarcopenico: 'purple',
    hormonal: 'teal',
    conductual: 'indigo',
};
const fenotipoData = computed(() => sd.value?.fenotipo_obesidad ?? {});
const fenotipoDominante = computed(() => fenotipoData.value?.fenotipo_dominante ?? null);
const fenotipoColor = computed(() => {
    const fo = fenotipoData.value;
    if (!fo) return 'grey';
    const firstKey = Object.keys(fo).find((k) => k !== 'fenotipo_dominante' && fo[k] === true);
    return fenotipoColorMap[firstKey] ?? 'primary';
});

// ====== 4. Consentimientos ======
const consentimientosData = computed(() => sd.value?.consentimientos ?? {});
const consentCount = computed(() => {
    const c = consentimientosData.value;
    return Object.values(c).filter((v) => v && typeof v === 'object' && v.accepted === true).length;
});
const consentPct = computed(() => Math.min(100, (consentCount.value / 5) * 100));

// ====== 5. Elegibilidad bariátrica ======
const elegibilidadInfo = computed(() => {
    const v = Number(bmi.value);
    if (!Number.isFinite(v)) return { color: 'grey', label: '\u2014' };
    if (v >= 40) return { color: 'success', label: tr('Elegible') };
    if (v >= 35) return { color: 'info', label: tr('Comorbilidad requerida') };
    if (v >= 30) return { color: 'warning', label: tr('Selectivo') };
    return { color: 'grey', label: tr('No elegible') };
});

// ====== 6. Contraindicaciones farmacológicas ======
const farmacoData = computed(() => sd.value?.tamiz_farmacologico ?? {});
function countContraindicaciones(claseObj) {
    if (!claseObj || typeof claseObj !== 'object') return 0;
    return Object.entries(claseObj).filter(([k, v]) => {
        if (k.startsWith('notas_') || k === '_ui') return false;
        return v === true;
    }).length;
}
const contraindicacionesRows = computed(() => [
    { clase: 'GLP-1', count: countContraindicaciones(farmacoData.value?.glp1) },
    { clase: tr('Naltrexona/Bupropión'), count: countContraindicaciones(farmacoData.value?.naltrexona_bupropion) },
    { clase: tr('Orlistat'), count: countContraindicaciones(farmacoData.value?.orlistat) },
    { clase: tr('Simpaticomiméticos'), count: countContraindicaciones(farmacoData.value?.simpaticomimeticos) },
]);

// ====== 7. Checklist prequirúrgico ======
const checklistData = computed(() => sd.value?.tamiz_bariatrico?.checklist ?? {});
const checklistCount = computed(() => Object.values(checklistData.value).filter((v) => v === true).length);
const checklistPct = computed(() => Math.min(100, (checklistCount.value / 6) * 100));
const showChecklist = computed(() => {
    const v = Number(bmi.value);
    return checklistCount.value > 0 || (Number.isFinite(v) && v >= 30);
});
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <div class="text-body-2 text-medium-emphasis">
            Resumen visual (solo lectura) del expediente metabólico-bariátrico.
        </div>

        <v-row dense>
            <!-- IMC -->
            <v-col cols="12" sm="6" md="4">
                <v-card variant="outlined" class="pa-4 text-center h-100">
                    <div class="text-caption text-medium-emphasis">IMC</div>
                    <div class="text-h4 font-weight-bold mt-1">{{ bmi ?? '\u2014' }}</div>
                    <v-chip :color="bmiInfo.color" variant="tonal" size="small" class="mt-2">
                        {{ bmiInfo.label }}
                    </v-chip>
                </v-card>
            </v-col>

            <!-- Relación cintura/cadera -->
            <v-col cols="12" sm="6" md="4">
                <v-card variant="outlined" class="pa-4 text-center h-100">
                    <div class="text-caption text-medium-emphasis">Relación cintura/cadera</div>
                    <div class="text-h4 font-weight-bold mt-1">{{ antrop?.relacion_cintura_cadera ?? '\u2014' }}</div>
                    <div class="text-caption text-medium-emphasis mt-2">
                        Cintura: {{ antrop?.cintura_cm ?? '\u2014' }} cm | Cadera: {{ antrop?.cadera_cm ?? '\u2014' }} cm
                    </div>
                </v-card>
            </v-col>

            <!-- HOMA-IR -->
            <v-col cols="12" sm="6" md="4">
                <v-card variant="outlined" class="pa-4 text-center h-100">
                    <div class="text-caption text-medium-emphasis">HOMA-IR</div>
                    <div class="text-h4 font-weight-bold mt-1">{{ labs?.homa_ir ?? '\u2014' }}</div>
                    <div class="text-caption text-medium-emphasis mt-2">
                        Glucosa: {{ labs?.glucosa_mg_dl ?? '\u2014' }} | Insulina: {{ labs?.insulina_uui_ml ?? '\u2014' }}
                    </div>
                </v-card>
            </v-col>

            <!-- 1. Fenotipo dominante -->
            <v-col cols="12" sm="6" md="4">
                <v-card variant="outlined" class="pa-4 text-center h-100">
                    <div class="text-caption text-medium-emphasis">Fenotipo dominante</div>
                    <div class="mt-3">
                        <v-chip
                            v-if="fenotipoDominante"
                            :color="fenotipoColor"
                            variant="tonal"
                            size="default"
                        >
                            {{ fenotipoDominante }}
                        </v-chip>
                        <span v-else class="text-h6 text-medium-emphasis">\u2014</span>
                    </div>
                </v-card>
            </v-col>

            <!-- 4. Consentimientos -->
            <v-col cols="12" sm="6" md="4">
                <v-card variant="outlined" class="pa-4 h-100">
                    <div class="text-caption text-medium-emphasis text-center">Consentimientos</div>
                    <div class="text-h6 font-weight-bold text-center mt-1">
                        {{ consentCount }} de 5 firmados
                    </div>
                    <v-progress-linear
                        :model-value="consentPct"
                        :color="consentCount === 5 ? 'success' : 'primary'"
                        height="8"
                        rounded
                        class="mt-3"
                    />
                </v-card>
            </v-col>

            <!-- 5. Elegibilidad bariátrica -->
            <v-col cols="12" sm="6" md="4">
                <v-card variant="outlined" class="pa-4 text-center h-100">
                    <div class="text-caption text-medium-emphasis">Elegibilidad bariátrica</div>
                    <v-chip :color="elegibilidadInfo.color" variant="tonal" size="default" class="mt-3">
                        {{ elegibilidadInfo.label }}
                    </v-chip>
                    <div class="text-caption text-medium-emphasis mt-2">IMC base: {{ bmi ?? '\u2014' }}</div>
                </v-card>
            </v-col>

            <!-- 7. Checklist prequirúrgico -->
            <v-col v-if="showChecklist" cols="12" sm="6" md="4">
                <v-card variant="outlined" class="pa-4 h-100">
                    <div class="text-caption text-medium-emphasis text-center">Checklist prequirúrgico</div>
                    <div class="text-h6 font-weight-bold text-center mt-1">
                        {{ checklistCount }} de 6
                    </div>
                    <v-progress-linear
                        :model-value="checklistPct"
                        :color="checklistCount === 6 ? 'success' : 'primary'"
                        height="8"
                        rounded
                        class="mt-3"
                    />
                </v-card>
            </v-col>
        </v-row>

        <!-- 6. Contraindicaciones farmacológicas -->
        <v-card variant="outlined" class="pa-4">
            <div class="text-caption text-medium-emphasis mb-2">Contraindicaciones farmacológicas</div>
            <v-table density="compact">
                <thead>
                    <tr>
                        <th class="text-left">Clase</th>
                        <th class="text-center">Conteo</th>
                        <th class="text-center" v-contexto:estatus>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in contraindicacionesRows" :key="row.clase">
                        <td>{{ row.clase }}</td>
                        <td class="text-center">{{ row.count }}</td>
                        <td class="text-center">
                            <v-chip
                                v-if="row.count > 0"
                                color="warning"
                                variant="tonal"
                                size="x-small"
                            >
                                {{ row.count }} contraindicación{{ row.count !== 1 ? 'es' : '' }}
                            </v-chip>
                            <span v-else class="text-caption text-medium-emphasis">\u2014</span>
                        </td>
                    </tr>
                </tbody>
            </v-table>
        </v-card>

        <!-- Bariatría existente -->
        <v-card v-if="bari?.has_surgery" variant="outlined" class="pa-4">
            <div class="text-caption text-medium-emphasis mb-2">Bariatría</div>
            <v-row dense>
                <v-col cols="6" sm="3">
                    <div class="text-caption text-medium-emphasis">Tipo</div>
                    <div class="text-body-2 font-weight-medium">{{ bari?.tipo_cirugia ?? '\u2014' }}</div>
                </v-col>
                <v-col cols="6" sm="3">
                    <div class="text-caption text-medium-emphasis">Fecha</div>
                    <div class="text-body-2 font-weight-medium">{{ bari?.fecha_cirugia ?? '\u2014' }}</div>
                </v-col>
                <v-col cols="6" sm="3">
                    <div class="text-caption text-medium-emphasis">Peso preop</div>
                    <div class="text-body-2 font-weight-medium">{{ bari?.peso_preop_kg ?? '\u2014' }}</div>
                </v-col>
                <v-col cols="6" sm="3">
                    <div class="text-caption text-medium-emphasis">%EWL</div>
                    <div class="text-body-2 font-weight-medium">{{ bari?.exceso_peso_perdido_pct ?? '\u2014' }}</div>
                </v-col>
            </v-row>
        </v-card>
    </div>
</template>

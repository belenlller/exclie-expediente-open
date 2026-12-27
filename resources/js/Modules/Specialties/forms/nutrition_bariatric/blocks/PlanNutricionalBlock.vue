<script setup>
import { ref, computed } from 'vue';
import { useBlockModel } from './useBlockModel.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    // Solo lectura: peso/talla/cintura/cadera capturados en A2) Antropometría.
    antropometria: { type: Object, default: () => ({}) },
    // Paciente de la consulta (trae age + sex desde el backend).
    patient: { type: Object, default: null },
});
const emit = defineEmits(['update:modelValue']);
const { get, set, setMany, toNumber } = useBlockModel(props, emit);

const estrategiaOptions = [
    { title: tr('Mediterránea'), value: 'mediterranea' },
    { title: tr('Hipocalórica'), value: 'hipocalorica' },
    { title: tr('Alta proteína'), value: 'alta_proteina' },
    { title: tr('Baja en carbohidratos'), value: 'baja_carb' },
    { title: tr('Ayuno intermitente'), value: 'ayuno_intermitente' },
    { title: tr('Otra'), value: 'otra' },
];

// Catálogos espejo del backend (CalorieCalculatorService).
const actividadOptions = [
    { title: tr('Sedentario'), value: 'sedentary' },
    { title: tr('Ligera (1-3 d/sem)'), value: 'light' },
    { title: tr('Moderada (3-5 d/sem)'), value: 'moderate' },
    { title: tr('Muy activo (6-7 d/sem)'), value: 'very_active' },
    { title: tr('Atleta / físico pesado'), value: 'extra_active' },
];
const objetivoOptions = [
    { title: tr('Mantener'), value: 'maintain' },
    { title: tr('Bajar suave (-0.25 kg/sem)'), value: 'mild_loss' },
    { title: tr('Bajar (-0.5 kg/sem)'), value: 'loss' },
    { title: tr('Bajar rápido (-0.75 kg/sem)'), value: 'aggressive_loss' },
    { title: tr('Subir suave (+0.25 kg/sem)'), value: 'mild_gain' },
    { title: tr('Subir (+0.5 kg/sem)'), value: 'gain' },
];

// Parámetros del cálculo (defaults bariátricos: actividad moderada, bajar peso,
// proteína 1.2 g/kg de PESO corporal).
const actividad = ref('moderate');
const objetivo = ref('loss');
const proteinaGkg = ref(1.2);

const loading = ref(false);
const error = ref('');
const calc = ref(null); // último resultado para el desglose

const peso = computed(() => toNumber(props.antropometria?.peso_kg));
const tallaM = computed(() => toNumber(props.antropometria?.talla_m));
const edad = computed(() => props.patient?.age ?? null);
const sexo = computed(() => props.patient?.sex ?? null);

const puedeCalcular = computed(
    () => !!peso.value && !!tallaM.value && !!edad.value && !!sexo.value && !loading.value,
);

const faltantes = computed(() => {
    const f = [];
    if (!peso.value || !tallaM.value) f.push(tr('peso y talla en A2) Antropometría'));
    if (!edad.value) f.push(tr('fecha de nacimiento del paciente'));
    if (!sexo.value) f.push(tr('sexo del paciente'));
    return f;
});

async function calcular() {
    error.value = '';
    if (!puedeCalcular.value) {
        error.value = tr('Falta capturar: ') + faltantes.value.join(', ') + '.';
        return;
    }
    loading.value = true;
    try {
        const { data } = await window.axios.post('/nutrition/calculator', {
            weight_kg: peso.value,
            height_cm: Number((tallaM.value * 100).toFixed(1)), // talla_m → cm
            age: edad.value,
            sex: sexo.value,
            activity: actividad.value,
            goal: objetivo.value,
            method: 'mifflin',
            protein_g_per_kg: proteinaGkg.value || null,
            waist_cm: toNumber(props.antropometria?.cintura_cm) || null,
            hip_cm: toNumber(props.antropometria?.cadera_cm) || null,
        });
        calc.value = data;
        const m = data.macros ?? {};
        // Un solo update: set() en serie pisaría los campos previos (cada uno
        // lee el modelValue viejo en el mismo tick).
        setMany({
            kcal_objetivo: data.target_kcal ?? null,
            proteina_objetivo_g_dia: m.protein?.grams ?? null,
            macros_objetivo: `P${m.protein?.grams ?? '–'} / C${m.cho?.grams ?? '–'} / G${m.fat?.grams ?? '–'} g`,
        });
    } catch (e) {
        error.value =
            e?.response?.data?.message
            || tr('No se pudo calcular. Revisa los datos de antropometría y del paciente.');
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div v-contexto:nutricion>
        <!-- Calculadora dietosintética (fórmulas de una nutrióloga usuaria): VCT + reparto de macros -->
        <v-card variant="tonal" color="primary" class="mb-3">
            <v-card-text class="pb-2">
                <div class="d-flex align-center mb-2">
                    <v-icon size="18" class="me-2">mdi-calculator-variant</v-icon>
                    <span class="text-subtitle-2 font-weight-medium">Calcular plan (VCT + macros)</span>
                </div>
                <v-row dense align="center">
                    <v-col cols="12" sm="3">
                        <v-select
                            v-model="actividad"
                            :items="actividadOptions"
                            label="Actividad"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                        />
                    </v-col>
                    <v-col cols="12" sm="3">
                        <v-select
                            v-model="objetivo"
                            :items="objetivoOptions"
                            label="Objetivo"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                        />
                    </v-col>
                    <v-col cols="6" sm="3">
                        <v-text-field
                            v-model.number="proteinaGkg"
                            label="Proteína (g/kg)"
                            type="number"
                            step="0.1"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            hint="Por peso corporal"
                            persistent-hint
                        />
                    </v-col>
                    <v-col cols="6" sm="3">
                        <v-btn
                            color="primary"
                            block
                            :loading="loading"
                            :disabled="!puedeCalcular"
                            prepend-icon="mdi-calculator"
                            @click="calcular"
                        >
                            Calcular
                        </v-btn>
                    </v-col>
                </v-row>

                <v-alert
                    v-if="error"
                    type="warning"
                    variant="tonal"
                    density="compact"
                    class="mt-2 text-caption"
                >
                    {{ error }}
                </v-alert>

                <div v-if="calc" class="mt-2 text-caption">
                    <strong>VCT: {{ calc.target_kcal }} kcal</strong>
                    <span v-if="calc.gasto || calc.tdee"> · TMB/GET vía Mifflin</span>
                    <div class="mt-1">
                        Proteína <strong>{{ calc.macros?.protein?.grams }} g</strong>
                        ({{ calc.macros?.protein?.pct }}%) ·
                        Grasa <strong>{{ calc.macros?.fat?.grams }} g</strong>
                        ({{ calc.macros?.fat?.pct }}%) ·
                        CHO <strong>{{ calc.macros?.cho?.grams }} g</strong>
                        ({{ calc.macros?.cho?.pct }}%)
                    </div>
                    <div>
                        Fibra <strong>{{ calc.macros?.fiber_g }} g</strong> ·
                        Agua <strong>{{ calc.macros?.water_ml?.min }}–{{ calc.macros?.water_ml?.max }} ml/día</strong>
                    </div>
                    <div
                        v-for="(w, i) in (calc.macros?.warnings ?? [])"
                        :key="i"
                        class="text-warning"
                    >
                        ⚠ {{ w }}
                    </div>
                </div>
            </v-card-text>
        </v-card>

        <v-row dense>
            <v-col cols="12" sm="3">
                <v-select
                    :model-value="get('estrategia', '')"
                    @update:model-value="set('estrategia', $event)"
                    :items="estrategiaOptions"
                    label="Estrategia"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    clearable
                />
            </v-col>
            <v-col cols="12" sm="3">
                <v-text-field
                    :model-value="get('kcal_objetivo', '')"
                    @update:model-value="set('kcal_objetivo', toNumber($event))"
                    label="Kcal objetivo"
                    type="number"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="12" sm="3">
                <v-text-field
                    :model-value="get('proteina_objetivo_g_dia', '')"
                    @update:model-value="set('proteina_objetivo_g_dia', toNumber($event))"
                    label="Proteína objetivo (g/día)"
                    type="number"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="12" sm="3">
                <v-text-field
                    :model-value="get('macros_objetivo', '')"
                    @update:model-value="set('macros_objetivo', $event)"
                    label="Macros"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    placeholder="Ej: P120/C150/G50 o %"
                />
            </v-col>
        </v-row>
        <v-textarea
            :model-value="get('notas_plan', '')"
            @update:model-value="set('notas_plan', $event)"
            label="Notas del plan"
            variant="outlined"
            density="compact"
            hide-details="auto"
            rows="3"
            auto-grow
            class="mt-2"
        />
        <v-alert type="info" variant="tonal" density="compact" class="mt-3">
            <div class="text-caption">
                <strong>CTA (integración Dietas):</strong> Botón pendiente: "Crear/Asignar Plan de Dieta (PDF)".
            </div>
        </v-alert>
    </div>
</template>

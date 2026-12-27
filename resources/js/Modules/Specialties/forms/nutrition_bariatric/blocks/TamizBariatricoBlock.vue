<script setup>
import { computed } from 'vue';
import { useBlockModel } from './useBlockModel.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    antropometria: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { getDeep, setDeep } = useBlockModel(props, emit);

const elegibilidadItems = [
    { key: 'imc_40_mas', label: tr('IMC ≥ 40') },
    { key: 'imc_35_comorbilidad', label: tr('IMC ≥ 35 con comorbilidad') },
    { key: 'imc_30_34_refractaria', label: tr('IMC 30-34.9 con enfermedad metabólica refractaria (seleccionados)') },
];

const contraindicacionesItems = [
    { key: 'psiquiatria_no_controlada', label: tr('Psiquiatría no controlada') },
    { key: 'consumo_sustancias_activo', label: tr('Consumo activo de sustancias') },
    { key: 'trastorno_alimentario_no_tratado', label: tr('Trastorno alimentario no tratado') },
    { key: 'incapacidad_seguimiento', label: tr('Incapacidad de seguimiento') },
    { key: 'riesgo_quirurgico_elevado', label: tr('Riesgo quirúrgico elevado') },
    { key: 'embarazo_planeado_12_18m', label: tr('Embarazo planeado en 12-18 meses') },
];

const checklistItems = [
    { key: 'eval_nutricional_fases', label: tr('Evaluación nutricional por fases') },
    { key: 'eval_psicologica', label: tr('Evaluación psicológica') },
    { key: 'tamiz_aos_sueno', label: tr('Tamiz AOS / estudio de sueño') },
    { key: 'micronutrientes_base', label: tr('Micronutrientes base') },
    { key: 'plan_anticoncepcion', label: tr('Plan de anticoncepción') },
    { key: 'consentimiento_especifico', label: tr('Consentimiento específico') },
];

const imc = computed(() => {
    const v = Number(props.antropometria?.imc);
    return Number.isFinite(v) && v > 0 ? v : null;
});

const imcChip = computed(() => {
    const v = imc.value;
    if (v === null) return null;
    if (v >= 40) return { color: 'success', text: tr('Elegible por IMC') };
    if (v >= 35) return { color: 'info', text: tr('Requiere comorbilidad documentada') };
    if (v >= 30) return { color: 'warning', text: tr('Criterio selectivo') };
    return { color: 'grey', text: tr('No elegible por IMC') };
});

const checklistChecked = computed(() => {
    return checklistItems.reduce((acc, it) => acc + (getDeep('checklist', it.key, false) ? 1 : 0), 0);
});

const checklistPct = computed(() => Math.round((checklistChecked.value / checklistItems.length) * 100));
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <v-card variant="outlined" class="pa-3">
            <div class="d-flex align-center justify-space-between mb-2">
                <div class="text-caption font-weight-bold">Elegibilidad (ASMBS/IFSO)</div>
                <div class="d-flex align-center ga-2">
                    <span v-if="imc" class="text-caption">IMC: {{ imc }}</span>
                    <v-chip v-if="imcChip" :color="imcChip.color" size="small" variant="tonal">
                        {{ imcChip.text }}
                    </v-chip>
                </div>
            </div>
            <v-row dense>
                <v-col v-for="it in elegibilidadItems" :key="it.key" cols="12">
                    <v-checkbox
                        :model-value="!!getDeep('elegibilidad', it.key, false)"
                        @update:model-value="setDeep('elegibilidad', it.key, $event)"
                        :label="it.label"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
            </v-row>
        </v-card>

        <v-card variant="outlined" class="pa-3">
            <div class="text-caption font-weight-bold mb-2">Contraindicaciones relativas</div>
            <v-row dense>
                <v-col v-for="it in contraindicacionesItems" :key="it.key" cols="12" sm="6">
                    <v-checkbox
                        :model-value="!!getDeep('contraindicaciones', it.key, false)"
                        @update:model-value="setDeep('contraindicaciones', it.key, $event)"
                        :label="it.label"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
            </v-row>
        </v-card>

        <v-card variant="outlined" class="pa-3">
            <div class="d-flex align-center justify-space-between mb-2">
                <div class="text-caption font-weight-bold">Checklist prequirúrgico</div>
                <span class="text-caption">{{ checklistChecked }} de {{ checklistItems.length }} completados</span>
            </div>
            <v-progress-linear
                :model-value="checklistPct"
                color="primary"
                height="6"
                rounded
                class="mb-3"
            />
            <v-row dense>
                <v-col v-for="it in checklistItems" :key="it.key" cols="12" sm="6">
                    <v-checkbox
                        :model-value="!!getDeep('checklist', it.key, false)"
                        @update:model-value="setDeep('checklist', it.key, $event)"
                        :label="it.label"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
            </v-row>
        </v-card>
    </div>
</template>

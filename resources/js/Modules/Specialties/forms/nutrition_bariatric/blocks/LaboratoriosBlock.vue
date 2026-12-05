<script setup>
import { useBlockModel } from './useBlockModel.js';

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { get, set, toNumber } = useBlockModel(props, emit);

const fields = [
    ['glucosa_mg_dl', 'Glucosa (mg/dL)', 1],
    ['hba1c_pct', 'HbA1c (%)', 0.1],
    ['insulina_uui_ml', 'Insulina (uUI/mL)', 0.1],
    ['colesterol_total', 'Colesterol total', 1],
    ['hdl', 'HDL', 1],
    ['ldl', 'LDL', 1],
    ['trigliceridos', 'Triglicéridos', 1],
    ['ast', 'AST', 0.1],
    ['alt', 'ALT', 0.1],
    ['tsh', 'TSH', 0.01],
    ['acido_urico', 'Ácido úrico', 0.1],
    ['vitd', 'Vit D', 0.1],
    ['b12', 'B12', 0.1],
    ['ferritina', 'Ferritina', 0.1],
    ['albumina', 'Albúmina', 0.1],
];
</script>

<template>
    <div>
        <v-text-field
            :model-value="get('fecha', '')"
            @update:model-value="set('fecha', $event)"
            label="Fecha"
            type="date"
            variant="outlined"
            density="compact"
            hide-details="auto"
            style="max-width: 250px;"
            class="mb-3"
        />
        <v-row dense>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('glucosa_mg_dl', '')"
                    @update:model-value="set('glucosa_mg_dl', toNumber($event))"
                    label="Glucosa (mg/dL)"
                    type="number"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('hba1c_pct', '')"
                    @update:model-value="set('hba1c_pct', toNumber($event))"
                    label="HbA1c (%)"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('insulina_uui_ml', '')"
                    @update:model-value="set('insulina_uui_ml', toNumber($event))"
                    label="Insulina (uUI/mL)"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('homa_ir', '')"
                    label="HOMA-IR (auto)"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    readonly
                />
            </v-col>
        </v-row>
        <v-row dense class="mt-1">
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('colesterol_total', '')"
                    @update:model-value="set('colesterol_total', toNumber($event))"
                    label="Colesterol total"
                    type="number"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('hdl', '')"
                    @update:model-value="set('hdl', toNumber($event))"
                    label="HDL"
                    type="number"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('ldl', '')"
                    @update:model-value="set('ldl', toNumber($event))"
                    label="LDL"
                    type="number"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('trigliceridos', '')"
                    @update:model-value="set('trigliceridos', toNumber($event))"
                    label="Triglicéridos"
                    type="number"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
        </v-row>
        <v-row dense class="mt-1">
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('ast', '')"
                    @update:model-value="set('ast', toNumber($event))"
                    label="AST"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('alt', '')"
                    @update:model-value="set('alt', toNumber($event))"
                    label="ALT"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('tsh', '')"
                    @update:model-value="set('tsh', toNumber($event))"
                    label="TSH"
                    type="number"
                    step="0.01"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('acido_urico', '')"
                    @update:model-value="set('acido_urico', toNumber($event))"
                    label="Ácido úrico"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
        </v-row>
        <v-row dense class="mt-1">
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('vitd', '')"
                    @update:model-value="set('vitd', toNumber($event))"
                    label="Vit D"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('b12', '')"
                    @update:model-value="set('b12', toNumber($event))"
                    label="B12"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('ferritina', '')"
                    @update:model-value="set('ferritina', toNumber($event))"
                    label="Ferritina"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('albumina', '')"
                    @update:model-value="set('albumina', toNumber($event))"
                    label="Albúmina"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
        </v-row>
    </div>
</template>

<script setup>
import { useBlockModel } from './useBlockModel.js';

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { get, set, toNumber } = useBlockModel(props, emit);
</script>

<template>
    <div>
        <v-row dense>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('peso_kg', '')"
                    @update:model-value="set('peso_kg', toNumber($event))"
                    label="Peso (kg)"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('talla_m', '')"
                    @update:model-value="set('talla_m', toNumber($event))"
                    label="Talla (m)"
                    type="number"
                    step="0.01"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('imc', '')"
                    label="IMC (auto)"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    readonly
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('peso_objetivo_kg', '')"
                    @update:model-value="set('peso_objetivo_kg', toNumber($event))"
                    label="Peso objetivo (kg)"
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
                    :model-value="get('cintura_cm', '')"
                    @update:model-value="set('cintura_cm', toNumber($event))"
                    label="Cintura (cm)"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('cadera_cm', '')"
                    @update:model-value="set('cadera_cm', toNumber($event))"
                    label="Cadera (cm)"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('relacion_cintura_cadera', '')"
                    label="Relación C/C (auto)"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    readonly
                />
            </v-col>
            <v-col cols="6" sm="3">
                <v-text-field
                    :model-value="get('cuello_cm', '')"
                    @update:model-value="set('cuello_cm', toNumber($event))"
                    label="Cuello (cm)"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
        </v-row>
        <v-row dense class="mt-1">
            <v-col cols="6" sm="4">
                <v-text-field
                    :model-value="get('grasa_pct', '')"
                    @update:model-value="set('grasa_pct', toNumber($event))"
                    label="Grasa (%)"
                    type="number"
                    step="0.1"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="6" sm="4">
                <v-text-field
                    :model-value="get('cambio_peso_pct_desde_ultima', '')"
                    label="Cambio peso % desde última"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    readonly
                    hint="Se calcula cuando exista peso previo disponible."
                    persistent-hint
                />
            </v-col>
        </v-row>
    </div>
</template>

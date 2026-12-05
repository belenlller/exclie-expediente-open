<script setup>
import { useBlockModel } from './useBlockModel.js';

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { get, set, getDeep, setDeep, toNumber } = useBlockModel(props, emit);
</script>

<template>
    <div>
        <v-row dense>
            <v-col cols="12" sm="6">
                <v-card variant="outlined" class="pa-3">
                    <div class="text-caption font-weight-bold mb-2">Peso máximo adulto</div>
                    <v-row dense>
                        <v-col cols="6">
                            <v-text-field
                                :model-value="getDeep('max', 'kg', '')"
                                @update:model-value="setDeep('max', 'kg', toNumber($event))"
                                label="Kg"
                                type="number"
                                step="0.1"
                                variant="outlined"
                                density="compact"
                                hide-details
                            />
                        </v-col>
                        <v-col cols="6">
                            <v-text-field
                                :model-value="getDeep('max', 'fecha_aprox', '')"
                                @update:model-value="setDeep('max', 'fecha_aprox', $event)"
                                label="Fecha aprox"
                                type="month"
                                variant="outlined"
                                density="compact"
                                hide-details
                            />
                        </v-col>
                    </v-row>
                </v-card>
            </v-col>
            <v-col cols="12" sm="6">
                <v-card variant="outlined" class="pa-3">
                    <div class="text-caption font-weight-bold mb-2">Peso mínimo adulto</div>
                    <v-row dense>
                        <v-col cols="6">
                            <v-text-field
                                :model-value="getDeep('min', 'kg', '')"
                                @update:model-value="setDeep('min', 'kg', toNumber($event))"
                                label="Kg"
                                type="number"
                                step="0.1"
                                variant="outlined"
                                density="compact"
                                hide-details
                            />
                        </v-col>
                        <v-col cols="6">
                            <v-text-field
                                :model-value="getDeep('min', 'fecha_aprox', '')"
                                @update:model-value="setDeep('min', 'fecha_aprox', $event)"
                                label="Fecha aprox"
                                type="month"
                                variant="outlined"
                                density="compact"
                                hide-details
                            />
                        </v-col>
                    </v-row>
                </v-card>
            </v-col>
        </v-row>

        <v-card variant="outlined" class="pa-3 mt-3">
            <div class="text-caption font-weight-bold mb-2">Intentos previos</div>
            <v-row dense>
                <v-col cols="6" sm="3">
                    <v-checkbox
                        :model-value="!!getDeep('intentos_previos', 'dieta', false)"
                        @update:model-value="setDeep('intentos_previos', 'dieta', $event)"
                        label="Dieta"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-checkbox
                        :model-value="!!getDeep('intentos_previos', 'ejercicio', false)"
                        @update:model-value="setDeep('intentos_previos', 'ejercicio', $event)"
                        label="Ejercicio"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-checkbox
                        :model-value="!!getDeep('intentos_previos', 'farmaco', false)"
                        @update:model-value="setDeep('intentos_previos', 'farmaco', $event)"
                        label="Fármaco"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-checkbox
                        :model-value="!!getDeep('intentos_previos', 'bariatria', false)"
                        @update:model-value="setDeep('intentos_previos', 'bariatria', $event)"
                        label="Bariatría"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
            </v-row>
            <v-textarea
                :model-value="get('notas', '')"
                @update:model-value="set('notas', $event)"
                label="Notas"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="2"
                auto-grow
                placeholder="Detalles, duración, resultados, adherencia..."
                class="mt-2"
            />
        </v-card>
    </div>
</template>

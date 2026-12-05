<script setup>
import { useBlockModel } from './useBlockModel.js';

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { getDeep, setDeep } = useBlockModel(props, emit);

const sintomas = [
    { key: 'ronquido_habitual', label: 'Ronquido habitual' },
    { key: 'pausas_respiratorias', label: 'Pausas respiratorias observadas' },
    { key: 'somnolencia_diurna', label: 'Somnolencia diurna' },
    { key: 'cefalea_matutina', label: 'Cefalea matutina' },
    { key: 'disnea_esfuerzo', label: 'Disnea de esfuerzo' },
    { key: 'dolor_toracico', label: 'Dolor torácico' },
    { key: 'reflujo_agruras', label: 'Reflujo/Agruras frecuentes' },
    { key: 'dolor_hipocondrio_derecho', label: 'Dolor hipocondrio derecho' },
    { key: 'edema_piernas', label: 'Edema en piernas' },
    { key: 'nicturia', label: 'Nicturia' },
];

// Las escalas de somnolencia y de apnea con derechos de terceros no vienen en el repositorio: cada instalación
// puede agregar las que tenga licencia de usar.
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <v-card variant="outlined" class="pa-3">
            <div class="text-caption font-weight-bold mb-2">Síntomas dirigidos</div>
            <v-row dense>
                <v-col v-for="s in sintomas" :key="s.key" cols="12" sm="6" md="4">
                    <v-checkbox
                        :model-value="!!getDeep('sintomas_dirigidos', s.key, false)"
                        @update:model-value="setDeep('sintomas_dirigidos', s.key, $event)"
                        :label="s.label"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
            </v-row>
        </v-card>

    </div>
</template>

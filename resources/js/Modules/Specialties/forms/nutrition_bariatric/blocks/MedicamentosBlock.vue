<script setup>
import { ref } from 'vue';
import { useBlockModel } from './useBlockModel.js';

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { get, set } = useBlockModel(props, emit);

const tagInput = ref('');

function addTag(raw) {
    const v = String(raw ?? '').trim();
    if (!v) return;
    const existing = Array.isArray(get('alergias_intolerancias', [])) ? get('alergias_intolerancias', []) : [];
    if (existing.includes(v)) return;
    set('alergias_intolerancias', [...existing, v]);
}

function removeTag(tag) {
    const existing = Array.isArray(get('alergias_intolerancias', [])) ? get('alergias_intolerancias', []) : [];
    set('alergias_intolerancias', existing.filter(t => t !== tag));
}
</script>

<template>
    <v-row dense>
        <v-col cols="12" sm="6">
            <v-textarea
                :model-value="get('meds_actuales', '')"
                @update:model-value="set('meds_actuales', $event)"
                label="Medicamentos actuales"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="3"
                auto-grow
                placeholder="Nombre, dosis, frecuencia..."
            />
        </v-col>
        <v-col cols="12" sm="6">
            <v-textarea
                :model-value="get('suplementos_actuales', '')"
                @update:model-value="set('suplementos_actuales', $event)"
                label="Suplementos actuales"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="3"
                auto-grow
                placeholder="Ej: Multivitamínico, proteína, etc."
            />
        </v-col>
        <v-col cols="12">
            <div class="text-caption font-weight-medium mb-1">Alergias / intolerancias</div>
            <div class="d-flex flex-wrap ga-1 mb-2">
                <v-chip
                    v-for="t in (Array.isArray(get('alergias_intolerancias', [])) ? get('alergias_intolerancias', []) : [])"
                    :key="t"
                    closable
                    size="small"
                    variant="outlined"
                    @click:close="removeTag(t)"
                >
                    {{ t }}
                </v-chip>
            </div>
            <v-text-field
                v-model="tagInput"
                label="Agregar alergia/intolerancia"
                variant="outlined"
                density="compact"
                hide-details="auto"
                placeholder="Escribe y presiona Enter..."
                @keydown.enter.prevent="addTag(tagInput); tagInput = '';"
            />
        </v-col>
    </v-row>
</template>

<script setup>
import { computed, ref } from 'vue';
import ClinicalBackground from '@/Components/V2/ClinicalBackground.vue';
import AntecedentsManager from '@/Components/V2/AntecedentsManager.vue';

// Antecedentes de la paciente (incluye los gineco-obstétricos) a la vista en la consulta, con
// "Gestionar" para editarlos sin salir de ella (comentario de una médica usuaria, 2026-10-20: "estando en
// esta página, ¿cómo veo los antecedentes ginecoobstétricos?").
const props = defineProps({
    patient: { type: Object, required: true },
    editable: { type: Boolean, default: true },
});
const emit = defineEmits(['updated']);

const dialogOpen = ref(false);
const antecedents = computed(() => props.patient.antecedents || []);

const grouped = computed(() => {
    const groups = {};
    antecedents.value.forEach((a) => {
        const type = a.antecedent_type || a.type || 'OTROS';
        if (!groups[type]) groups[type] = { type, items: [] };
        const text = [a.description, type === 'GINECOLOGICO' ? a.notas_ginecologicas : null].filter(Boolean).join(' — ');
        groups[type].items.push({ description: text });
    });
    return Object.values(groups);
});
</script>

<template>
    <v-card variant="outlined" rounded="xl" class="pa-3" data-test="patient-antecedents-card">
        <ClinicalBackground :antecedents="grouped" :editable="editable" @manage="dialogOpen = true" />
    </v-card>

    <v-dialog v-if="editable" v-model="dialogOpen" max-width="1200" scrollable :fullscreen="$vuetify.display.smAndDown">
        <v-card rounded="xl">
            <v-card-title class="d-flex align-center justify-space-between pa-4">
                <div>
                    <p class="text-h6 mb-0">Antecedentes Clínicos</p>
                    <p class="text-caption text-medium-emphasis mb-0">
                        {{ patient.first_name }} {{ patient.paternal_last_name }} {{ patient.maternal_last_name || '' }}
                    </p>
                </div>
                <v-btn icon="mdi-close" variant="text" aria-label="Cerrar" @click="dialogOpen = false" />
            </v-card-title>
            <v-divider />
            <v-card-text class="pa-4">
                <AntecedentsManager :patient="patient" :antecedents="antecedents" :show-summary="false" @updated="emit('updated')" />
            </v-card-text>
        </v-card>
    </v-dialog>
</template>

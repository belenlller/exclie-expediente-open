<script setup>
import { computed } from 'vue';

const props = defineProps({
    modelValue: { type: Object, default: () => null },
});

const emit = defineEmits(['update:modelValue']);

// Computed surgical note
const surgicalNote = computed({
    get: () => props.modelValue || {
        surgeon: '',
        anesthesiologist: '',
        assistants: '',
        diagnosis_pre_op: '',
        diagnosis_post_op: '',
        surgery_time: null,
        findings: '',
        procedure_description: '',
    },
    set: (value) => emit('update:modelValue', value),
});

// Update field
function updateField(field, value) {
    surgicalNote.value = {
        ...surgicalNote.value,
        [field]: value,
    };
}
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Medical Team -->
        <v-card variant="outlined" rounded="xl" class="bg-indigo-lighten-5 border-indigo-lighten-3 border">
            <v-card-title class="text-subtitle-1 font-weight-bold text-indigo-darken-4 pt-4 pb-2">
                <v-icon start color="indigo">mdi-account-group</v-icon>
                Equipo Quirúrgico
            </v-card-title>
            <v-card-text>
                <v-row dense>
                    <v-col cols="12" sm="4">
                        <v-text-field
                            :model-value="surgicalNote.surgeon"
                            @update:model-value="updateField('surgeon', $event)"
                            label="Cirujano *"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            prepend-inner-icon="mdi-doctor"
                            bg-color="white"
                        />
                    </v-col>
                    <v-col cols="12" sm="4">
                        <v-text-field
                            :model-value="surgicalNote.anesthesiologist"
                            @update:model-value="updateField('anesthesiologist', $event)"
                            label="Anestesiólogo"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            prepend-inner-icon="mdi-gas-cylinder"
                            bg-color="white"
                        />
                    </v-col>
                    <v-col cols="12" sm="4">
                        <v-text-field
                            :model-value="surgicalNote.assistants"
                            @update:model-value="updateField('assistants', $event)"
                            label="Ayudantes"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            prepend-inner-icon="mdi-account-multiple"
                            bg-color="white"
                        />
                    </v-col>
                </v-row>
            </v-card-text>
        </v-card>

        <v-row dense>
            <v-col cols="12" sm="6">
                <v-text-field
                    :model-value="surgicalNote.diagnosis_pre_op"
                    @update:model-value="updateField('diagnosis_pre_op', $event)"
                    label="Diagnóstico Preoperatorio"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>
            <v-col cols="12" sm="6">
                <v-text-field
                    :model-value="surgicalNote.diagnosis_post_op"
                    @update:model-value="updateField('diagnosis_post_op', $event)"
                    label="Diagnóstico Postoperatorio"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                />
            </v-col>

            <v-col cols="12" sm="4">
                <v-text-field
                    :model-value="surgicalNote.surgery_time"
                    @update:model-value="updateField('surgery_time', $event)"
                    type="number"
                    label="Tiempo Quirúrgico (minutos)"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    min="0"
                />
            </v-col>
        </v-row>

        <v-textarea
            :model-value="surgicalNote.findings"
            @update:model-value="updateField('findings', $event)"
            label="Hallazgos Quirúrgicos"
            variant="outlined"
            density="compact"
            hide-details="auto"
            rows="3"
            auto-grow
        />

        <v-textarea
            :model-value="surgicalNote.procedure_description"
            @update:model-value="updateField('procedure_description', $event)"
            label="Descripción del Procedimiento"
            variant="outlined"
            density="compact"
            hide-details="auto"
            rows="4"
            auto-grow
        />

        <v-alert type="info" variant="tonal" density="compact" text="Esta nota quirúrgica se guardará junto con la consulta. Asegúrate de completar todos los campos relevantes antes de finalizar." />
    </div>
</template>

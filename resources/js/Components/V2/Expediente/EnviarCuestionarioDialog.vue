<script setup>
/**
 * Generar un enlace de cuestionario (magic link con caducidad) para el paciente. Es el diálogo que
 * vivía dentro de QuestionnairesTab, movido aquí sin cambios de ruta para abrirlo también desde
 * «Agregar al expediente».
 */
import { ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    patientId: { type: [Number, String], required: true },
    instruments: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:modelValue', 'enviado'])

const generating = ref(false)
const form = ref({ instrument_code: null, days: 5 })

watch(() => props.modelValue, (abierto) => {
    if (abierto) form.value = { instrument_code: props.instruments[0]?.code ?? null, days: 5 }
})

function send() {
    if (!form.value.instrument_code) return
    generating.value = true
    router.post(route('clinical.patients.questionnaire-invitations.store', props.patientId), form.value, {
        preserveScroll: true,
        onSuccess: () => {
            emit('update:modelValue', false)
            emit('enviado')
        },
        onFinish: () => { generating.value = false },
    })
}
</script>

<template>
    <v-dialog :model-value="modelValue" max-width="480" @update:model-value="emit('update:modelValue', $event)">
        <v-card>
            <v-card-title>Enviar cuestionario</v-card-title>
            <v-card-text>
                <v-select
                    v-model="form.instrument_code"
                    :items="instruments"
                    item-title="name"
                    item-value="code"
                    label="Instrumento"
                    variant="outlined"
                    density="comfortable"
                    :no-data-text="'No hay instrumentos activos'"
                />
                <div class="text-body-2 mt-2 mb-1">Caduca en <strong>{{ form.days }}</strong> día(s)</div>
                <v-slider v-model="form.days" :min="1" :max="5" :step="1" thumb-label color="primary" />
                <div class="text-caption text-medium-emphasis">
                    El paciente podrá entrar hasta 3 veces y guardar su avance entre sesiones.
                </div>
            </v-card-text>
            <v-card-actions>
                <v-spacer />
                <v-btn variant="text" @click="emit('update:modelValue', false)">Cancelar</v-btn>
                <v-btn color="primary" :loading="generating" :disabled="!form.instrument_code" @click="send">Generar enlace</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

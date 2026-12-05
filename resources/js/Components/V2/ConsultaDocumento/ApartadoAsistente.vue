<script setup>
import { useMedicoVirtual } from './useMedicoVirtual.js';
import { markdownSeguro } from '@/Utils/htmlSeguro';

// Asistente IA (Médico Virtual), con las mismas advertencias y el mismo guardado que la pestaña de hoy. La
// respuesta pasa por el saneador común (@/Utils/htmlSeguro): el texto de la IA no puede inyectar HTML.
const props = defineProps({
    form: { type: Object, required: true },
    patientId: { type: [Number, String], default: null },
});

const mv = useMedicoVirtual(props.form, () => props.patientId);
</script>

<template>
    <div class="d-flex flex-column ga-3 pt-2">
        <p class="cd-ia__nota">
            Es un apoyo: no da diagnósticos automáticos ni sustituye el juicio clínico. Usa como contexto las consultas y
            laboratorios previos, antecedentes, edad y sexo del paciente. Cada respuesta se guarda con la consulta.
        </p>
        <v-textarea
            v-model="mv.pregunta.value"
            label="Pregunta"
            variant="outlined"
            density="compact"
            hide-details="auto"
            rows="2"
            auto-grow
            placeholder="Ej.: con estos antecedentes, ¿qué diagnósticos diferenciales consideras y qué falta preguntar?"
        />
        <div class="d-flex ga-2">
            <v-btn color="primary" variant="tonal" prepend-icon="mdi-creation" :loading="mv.cargando.value" :disabled="!patientId" @click="mv.consultar()">
                Consultar
            </v-btn>
            <v-btn variant="text" @click="mv.limpiar()">Limpiar</v-btn>
        </div>
        <p v-if="mv.error.value" class="cd-ia__error" role="alert">{{ mv.error.value }}</p>
        <!-- eslint-disable-next-line vue/no-v-html -- markdownSeguro (htmlSeguro) escapa antes de dar formato -->
        <div v-if="mv.respuesta.value" class="cd-ia__resp" v-html="markdownSeguro(mv.respuesta.value)" />
    </div>
</template>

<style scoped>
.cd-ia__nota { margin: 0; font-size: 13px; color: var(--cd-suave); }
.cd-ia__error { margin: 0; font-size: 13px; color: var(--cd-alerta); }
.cd-ia__resp { padding: 12px 14px; border-radius: 14px; background: var(--cd-acento-suave); font-size: 14.5px; line-height: 1.55; }
.cd-ia__resp :deep(ul) { padding-left: 20px; margin: 4px 0; }
.cd-ia__resp :deep(h3), .cd-ia__resp :deep(h4) { font-size: 14.5px; margin: 10px 0 4px; }
</style>

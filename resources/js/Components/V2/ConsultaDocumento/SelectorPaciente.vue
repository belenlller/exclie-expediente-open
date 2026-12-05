<script setup>
import { ref } from 'vue';
import axios from 'axios';

// Selector de paciente cuando la consulta se abre sin uno (lista general de consultas). Misma búsqueda que
// ConsultationFormV2: /api/patients/search?light=1, que ya aplica la visibilidad del médico.
const props = defineProps({
    form: { type: Object, required: true },
    paciente: { type: Object, default: null },
});
const emit = defineEmits(['elegido']);

const nombre = (p) => [p?.first_name, p?.paternal_last_name, p?.maternal_last_name].filter(Boolean).join(' ');
const opciones = ref(props.paciente ? [{ title: nombre(props.paciente), value: props.paciente.id, _patient: props.paciente }] : []);
const cargando = ref(false);
let timer = null;

function buscar(q) {
    if (timer) clearTimeout(timer);
    if (!q || q.length < 2) return;
    timer = setTimeout(async () => {
        cargando.value = true;
        try {
            const res = await axios.get('/api/patients/search', { params: { q, light: 1, limit: 20 } });
            opciones.value = (res.data || []).map((p) => ({ title: nombre(p), value: p.id, _patient: p }));
        } catch {
            // la búsqueda es una ayuda: si falla, el médico puede volver a escribir
        } finally {
            cargando.value = false;
        }
    }, 300);
}

function elegir(id) {
    const op = opciones.value.find((o) => o.value === id);
    emit('elegido', op?._patient ?? null);
}
</script>

<template>
    <div class="cd-selector">
        <v-autocomplete
            v-model="form.patient_id"
            :items="opciones"
            :loading="cargando"
            :no-filter="true"
            no-data-text="Escribe al menos 2 letras para buscar"
            label="¿De quién es la consulta?"
            placeholder="Nombre, teléfono o fecha de nacimiento"
            variant="outlined"
            density="comfortable"
            hide-details="auto"
            prepend-inner-icon="mdi-account-search-outline"
            :error-messages="form.errors?.patient_id"
            autofocus
            @update:search="buscar"
            @update:model-value="elegir"
        />
        <p class="cd-selector__nota">Elige al paciente para ver su información y poder guardar.</p>
    </div>
</template>

<style scoped>
.cd-selector { margin: 6px 0 20px; }
.cd-selector__nota { margin: 6px 0 0; font-size: 13px; color: var(--cd-suave); }
</style>

<script setup>
import { computed, ref } from 'vue';
import axios from 'axios';
import DiagnosisManager from '@/Components/Clinical/DiagnosisManager.vue';
import CieSuggestionChips from '@/Components/Clinical/CieSuggestionChips.vue';
import TextoNota from './TextoNota.vue';
import { sugerenciasDiagnostico, elegirDelCatalogo, diagnosticoParaFormulario, fechaCorta } from './consultaDocumento.js';

// Diagnóstico: el análisis escrito (assessment, con las sugerencias CIE de hoy al salir del campo), los
// diagnósticos que el paciente ya tiene como sugerencias de un toque, y el DiagnosisManager de siempre.
const props = defineProps({
    form: { type: Object, required: true },
    historicos: { type: Array, default: () => [] },
});
const emit = defineEmits(['cambio']);

const cieChips = ref(null);
const aceptando = ref(null);
const sugerencias = computed(() => sugerenciasDiagnostico(props.historicos, props.form.diagnoses));

async function aceptar(s) {
    if (aceptando.value) return;
    aceptando.value = s.clave;
    let catalogo = null;
    try {
        // Se busca la entrada del catálogo para guardar igual que si se eligiera en el buscador (con su id).
        const q = s.tipo === 'PERSONAL' ? s.descripcion : (s.codigo || s.descripcion);
        if (q.length >= 2) {
            const { data } = await axios.get(route('clinical.medical-catalogs.search'), { params: { q, type: s.tipo, limit: 10 } });
            catalogo = elegirDelCatalogo(data?.results, s);
        }
    } catch {
        catalogo = null; // sin catálogo se guarda con código y descripción (rama del servidor ya existente)
    }
    const dx = diagnosticoParaFormulario(s, catalogo);
    const lista = Array.isArray(props.form.diagnoses) ? props.form.diagnoses : [];
    const repetido = lista.some((d) => (dx.id && d.id === dx.id)
        || String(d.description || '').trim().toLowerCase() === String(dx.description || '').trim().toLowerCase());
    if (!repetido) {
        props.form.diagnoses = [...lista, dx];
        emit('cambio');
    }
    aceptando.value = null;
}

function onManager(v) {
    props.form.diagnoses = v;
    emit('cambio');
}
</script>

<template>
    <TextoNota
        v-model="form.assessment"
        placeholder="Impresión diagnóstica y análisis"
        etiquetado-por="cd-diagnostico-t"
        :invalido="!!form.errors?.assessment"
        @blur="cieChips?.request()"
    />
    <CieSuggestionChips
        v-if="form.diagnoses !== undefined"
        ref="cieChips"
        class="mb-2"
        :form="form"
        :text="form.assessment || ''"
    />

    <div v-if="sugerencias.length" class="cd-sugs" aria-label="Diagnósticos que el paciente ya tiene">
        <span>De este paciente:</span>
        <button
            v-for="s in sugerencias"
            :key="s.clave"
            type="button"
            :disabled="!!aceptando"
            :title="s.fecha ? `Registrado el ${fechaCorta(s.fecha)}` : undefined"
            @click="aceptar(s)"
        >
            <v-progress-circular v-if="aceptando === s.clave" indeterminate size="12" width="2" class="mr-1" />
            {{ s.descripcion }}<span v-if="s.codigo && s.tipo !== 'PERSONAL'" class="cd-sugs__cod">{{ s.codigo }}</span>
        </button>
    </div>

    <div class="cd-dx">
        <DiagnosisManager
            v-if="form.diagnoses !== undefined"
            :model-value="form.diagnoses"
            @update:model-value="onManager"
        />
    </div>
</template>

<style scoped>
.cd-sugs { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin: 6px 0 12px; font-size: 13px; color: var(--cd-tenue); }
.cd-sugs button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 11px;
    border-radius: 999px;
    border: 1px dashed var(--cd-punto);
    color: var(--cd-suave);
    font-size: 13px;
    transition: border-color var(--cd-mov), color var(--cd-mov), background var(--cd-mov);
}
.cd-sugs button:hover:not(:disabled) { border-style: solid; border-color: var(--cd-acento); color: var(--cd-acento-fuerte); background: var(--cd-acento-suave); }
.cd-sugs button:focus-visible { outline: 2px solid var(--cd-acento); outline-offset: 2px; }
.cd-sugs button:disabled { opacity: .6; }
.cd-sugs__cod { font-size: 11.5px; color: var(--cd-tenue); font-variant-numeric: tabular-nums; }
.cd-dx { margin-top: 4px; }
</style>

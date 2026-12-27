<script setup>
import { computed, ref } from 'vue';
import PrescriptionManager from '@/Components/Clinical/PrescriptionManager.vue';
import { repetirReceta, fechaCorta } from './consultaDocumento.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

// Receta: el PrescriptionManager de siempre (con su aviso de alergias) y «Repetir la última receta», que copia
// los renglones de la última consulta con receta a esta captura. No crea otra consulta: se guarda con esta.
const props = defineProps({
    form: { type: Object, required: true },
    ultima: { type: Object, default: null }, // ultimaReceta()
    allergyState: { type: Object, default: null },
});

const aviso = ref('');

const nombres = computed(() => {
    const r = props.ultima?.renglones ?? [];
    const n = r.slice(0, 3).map((p) => String(p.medication || '').trim()).filter(Boolean);
    return n.join(', ') + (r.length > 3 ? tr` y ${r.length - 3} más` : '');
});

function repetir() {
    const { lista, agregados, repetidos } = repetirReceta(props.form.prescriptions, props.ultima?.renglones);
    props.form.prescriptions = lista;
    const fecha = fechaCorta(props.ultima?.fecha, { conAnio: false });
    if (agregados === 0) aviso.value = tr`Los medicamentos de la receta del ${fecha} ya están en esta receta.`;
    else aviso.value = tr`Se agregaron ${agregados} ${agregados === 1 ? tr('medicamento') : tr('medicamentos')} de la receta del ${fecha}${repetidos ? tr` (${repetidos} ya estaban)` : ''}. Revisa dosis y duración antes de guardar.`;
}
</script>

<template>
    <div v-if="ultima" class="cd-sugs">
        <button type="button" @click="repetir">
            <v-icon icon="mdi-repeat" size="15" />
            Repetir la receta del {{ fechaCorta(ultima.fecha, { conAnio: false }) }}: {{ nombres }}
        </button>
    </div>
    <p v-if="aviso" class="cd-receta__aviso" role="status">{{ aviso }}</p>
    <PrescriptionManager
        v-if="form.prescriptions !== undefined"
        v-model="form.prescriptions"
        :allergy-state="allergyState"
        :typed-allergies="form.allergies || []"
    />
</template>

<style scoped>
.cd-sugs { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin: 6px 0 10px; font-size: 13px; }
.cd-sugs button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 12px;
    border-radius: 999px;
    border: 1px dashed var(--cd-punto);
    color: var(--cd-suave);
    font-size: 13px;
    text-align: left;
    transition: border-color var(--cd-mov), color var(--cd-mov), background var(--cd-mov);
}
.cd-sugs button:hover { border-style: solid; border-color: var(--cd-acento); color: var(--cd-acento-fuerte); background: var(--cd-acento-suave); }
.cd-sugs button:focus-visible { outline: 2px solid var(--cd-acento); outline-offset: 2px; }
.cd-receta__aviso { margin: 0 0 10px; font-size: 13px; color: var(--cd-acento-fuerte); }
</style>

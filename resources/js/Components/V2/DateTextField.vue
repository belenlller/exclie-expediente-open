<script setup>
import { ref, watch } from 'vue';

/**
 * Campo de fecha como texto dd/mm/aaaa (guarda ISO YYYY-MM-DD).
 *
 * Reemplaza a <v-text-field type="date"> en campos opcionales: Safari pinta la fecha de HOY dentro
 * de un input de fecha vacío y el médico cree que ya viene capturada (comentario de una médica usuaria
 * 2026-10-14). Vacío se ve vacío. Acepta valores viejos que no son ISO (se muestran tal cual).
 */
const props = defineProps({
    modelValue: { type: String, default: null },
    label: { type: String, default: '' },
    hint: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue']);

const text = ref('');
const error = ref('');

function isoToText(v) {
    if (!v) return '';
    const m = String(v).match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? `${m[3]}/${m[2]}/${m[1]}` : String(v);
}

function textToIso(t) {
    const m = String(t).match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
    if (!m) return null;
    const d = +m[1], mo = +m[2], y = +m[3];
    const date = new Date(Date.UTC(y, mo - 1, d));
    if (date.getUTCFullYear() !== y || date.getUTCMonth() !== mo - 1 || date.getUTCDate() !== d) return null;
    return `${y}-${String(mo).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

watch(() => props.modelValue, (v) => {
    if (textToIso(text.value) !== v) text.value = isoToText(v);
}, { immediate: true });

// Máscara: solo dígitos, con diagonales automáticas (dd/mm/aaaa).
function onInput(raw) {
    const digits = String(raw ?? '').replace(/\D/g, '').slice(0, 8);
    let t = digits;
    if (digits.length > 4) t = `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
    else if (digits.length > 2) t = `${digits.slice(0, 2)}/${digits.slice(2)}`;
    text.value = t;
    error.value = '';
    if (!t) {
        emit('update:modelValue', null);
        return;
    }
    const iso = textToIso(t);
    if (iso) emit('update:modelValue', iso);
}

function onBlur() {
    if (text.value && !textToIso(text.value) && text.value !== isoToText(props.modelValue)) {
        error.value = 'Fecha incompleta o inválida (dd/mm/aaaa)';
    }
}
</script>

<template>
    <v-text-field
        :model-value="text"
        :label="label"
        placeholder="dd/mm/aaaa"
        inputmode="numeric"
        maxlength="10"
        variant="outlined"
        density="compact"
        :hint="hint"
        :persistent-hint="!!hint"
        :error-messages="error"
        hide-details="auto"
        prepend-inner-icon="mdi-calendar-blank-outline"
        clearable
        @update:model-value="onInput"
        @blur="onBlur"
        @click:clear="onInput('')"
    />
</template>

<script setup>
import { ref, computed } from 'vue';
import axios from 'axios';

// Sugerencias CIE para el texto de "Análisis" (auditoría calidad 2026-10-02: muchas consultas tenían
// el diagnóstico solo escrito). La IA (Claude vía Vertex) propone y el backend devuelve SOLO códigos
// que existen en el catálogo. Un clic agrega el Dx a la consulta. Si la IA no está disponible, no
// aparece nada (sin errores).
const props = defineProps({
    form: { type: Object, required: true },
    text: { type: String, default: '' },
});

const suggestions = ref([]);
const loading = ref(false);
let lastText = '';
let timer = null;

const visible = computed(() => {
    const taken = new Set((props.form.diagnoses || []).map((d) => d.id).filter(Boolean));
    return suggestions.value.filter((s) => !taken.has(s.id));
});

// Llamar al salir del campo (con debounce, y solo si el texto cambió)
function request() {
    if (timer) clearTimeout(timer);
    timer = setTimeout(fetchSuggestions, 400);
}

async function fetchSuggestions() {
    const text = String(props.text || '').trim();
    if (text.length < 4 || text === lastText) return;
    lastText = text;
    loading.value = true;
    try {
        const { data } = await axios.post(route('clinical.medical-catalogs.suggest-codes'), { text });
        suggestions.value = Array.isArray(data?.suggestions) ? data.suggestions : [];
    } catch (e) {
        suggestions.value = []; // silencioso: es una ayuda, no un requisito
    } finally {
        loading.value = false;
    }
}

function add(s) {
    if (!Array.isArray(props.form.diagnoses)) props.form.diagnoses = [];
    if (props.form.diagnoses.some((d) => d.id === s.id)) return;
    props.form.diagnoses = [...props.form.diagnoses, { id: s.id, code: s.code, description: s.description, type: s.type }];
}

defineExpose({ request });
</script>

<template>
    <div v-if="loading || visible.length" class="d-flex flex-wrap align-center ga-2">
        <v-progress-circular v-if="loading" indeterminate size="16" width="2" color="primary" />
        <span v-if="visible.length" class="text-caption text-medium-emphasis">
            <v-icon size="x-small" class="mr-1">mdi-auto-fix</v-icon>¿Codificar como…?
        </span>
        <v-chip
            v-for="s in visible"
            :key="s.id"
            size="small"
            color="primary"
            variant="tonal"
            prepend-icon="mdi-plus"
            @click="add(s)"
        >
            <strong class="mr-1">{{ s.display_code }}</strong> · {{ s.description }}
            <span class="ml-1 text-caption">({{ s.type === 'CIE10' ? 'CIE-10' : 'CIE-11' }})</span>
        </v-chip>
    </div>
</template>

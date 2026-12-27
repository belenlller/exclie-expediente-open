<script setup>
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { useSnackbar } from '@/composables/useSnackbar';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

// Fusionar un expediente duplicado (una médica usuaria, 2026-10-28: "hay pacientes que dicen que son de
// primera vez y ya habían acudido… se duplican con diferentes consultas, ¿cómo los juntamos?").
// La vista previa corre el mismo comando que usa soporte, en ensayo; nada se borra.
const props = defineProps({
    modelValue: { type: Boolean, default: false },
    patient: { type: Object, required: true },
});
const emit = defineEmits(['update:modelValue']);
const snackbar = useSnackbar();

const query = ref('');
const results = ref([]);
const searching = ref(false);
const other = ref(null);
const keep = ref(null);
const preview = ref(null);
const loadingPreview = ref(false);
const error = ref('');
const confirm = ref(false);
const merging = ref(false);

const FIELD_LABELS = {
    mobile_phone: tr('celular'), home_phone: tr('teléfono de casa'), email: tr('correo'), curp: 'CURP', occupation: tr('ocupación'),
    referred_by: tr('quién la recomendó'), birth_date: tr('fecha de nacimiento'), blood_type: tr('tipo de sangre'),
    maternal_last_name: tr('apellido materno'), marital_status: tr('estado civil'), address_street: tr('domicilio'), profile_photo_path: tr('foto'),
};

function reset() {
    query.value = '';
    results.value = [];
    other.value = null;
    keep.value = null;
    preview.value = null;
    error.value = '';
    confirm.value = false;
}
watch(() => props.modelValue, (open) => { if (open) reset(); });

let timer = null;
watch(query, (q) => {
    clearTimeout(timer);
    if (!q || q.trim().length < 2) {
        results.value = [];
        return;
    }
    searching.value = true;
    timer = setTimeout(async () => {
        try {
            const { data } = await axios.get('/api/patients/search', { params: { query: q } });
            results.value = (data || []).filter((p) => p.id !== props.patient.id);
        } catch {
            results.value = [];
        } finally {
            searching.value = false;
        }
    }, 300);
});

async function loadPreview() {
    loadingPreview.value = true;
    error.value = '';
    confirm.value = false;
    try {
        const { data } = await axios.get(route('v2.patients.merge.preview', props.patient.id), {
            params: { other: other.value.id, ...(keep.value ? { keep: keep.value } : {}) },
        });
        preview.value = data;
        keep.value = data.keep;
    } catch (e) {
        preview.value = null;
        error.value = e.response?.data?.errors?.other?.[0] || e.response?.data?.message || tr('No se pudo preparar la fusión.');
    } finally {
        loadingPreview.value = false;
    }
}

function choose(p) {
    other.value = p;
    keep.value = null;
    loadPreview();
}

function setKeep(id) {
    if (id === keep.value || loadingPreview.value) return;
    keep.value = id;
    loadPreview();
}

function back() {
    other.value = null;
    preview.value = null;
    error.value = '';
}

const fillsText = computed(() => {
    const fills = preview.value?.fills || [];
    const named = fills.map((f) => FIELD_LABELS[f]).filter(Boolean);
    const rest = fills.length - named.length;
    return [...named, ...(rest ? [tr`${rest} dato(s) más`] : [])].join(', ');
});

function merge() {
    merging.value = true;
    error.value = '';
    router.post(route('v2.patients.merge', props.patient.id), { other: other.value.id, keep: keep.value, confirm: confirm.value }, {
        onSuccess: (page) => {
            emit('update:modelValue', false);
            snackbar.show(page.props?.flash?.success || tr('Expedientes fusionados'), 'success');
        },
        onError: (errors) => { error.value = Object.values(errors)[0] || tr('No se pudo fusionar.'); },
        onFinish: () => { merging.value = false; },
    });
}
</script>

<template>
    <v-dialog :model-value="modelValue" max-width="860" scrollable @update:model-value="emit('update:modelValue', $event)">
        <v-card rounded="xl" data-test="patient-merge-dialog">
            <v-card-title class="d-flex align-center pa-4">
                <span class="text-h6">Fusionar expediente duplicado</span>
                <v-spacer />
                <v-btn icon="mdi-close" variant="text" aria-label="Cerrar" @click="emit('update:modelValue', false)" />
            </v-card-title>
            <v-divider />
            <v-card-text class="pa-4">
                <p class="text-body-2 text-medium-emphasis mb-4">
                    Si la paciente quedó registrada dos veces, junta los dos expedientes en uno. Consultas, antecedentes, citas,
                    archivos y todo lo demás pasa al expediente que se conserva; el otro se da de baja (no se borra).
                </p>

                <template v-if="!other">
                    <v-text-field
                        v-model="query"
                        label="Buscar el otro expediente (nombre)"
                        variant="outlined"
                        density="compact"
                        prepend-inner-icon="mdi-magnify"
                        autofocus
                        :loading="searching"
                        hide-details
                    />
                    <v-list v-if="results.length" density="compact" class="mt-2 pa-0">
                        <v-list-item v-for="p in results" :key="p.id" rounded="lg" @click="choose(p)">
                            <v-list-item-title class="font-weight-medium">{{ p.name }}</v-list-item-title>
                            <v-list-item-subtitle>
                                ID {{ p.id }}<span v-if="p.age !== null && p.age !== undefined"> · {{ p.age }} años</span>
                                <span v-if="p.first_consultation_date"> · Primera consulta: {{ p.first_consultation_date }}</span>
                            </v-list-item-subtitle>
                            <template #append><v-icon icon="mdi-chevron-right" /></template>
                        </v-list-item>
                    </v-list>
                    <p v-else-if="query.trim().length >= 2 && !searching" class="text-body-2 text-medium-emphasis mt-3 mb-0">Sin resultados.</p>
                </template>

                <template v-else>
                    <v-skeleton-loader v-if="loadingPreview && !preview" type="card, card" />
                    <div v-if="preview" class="d-flex flex-column ga-4" :style="{ opacity: loadingPreview ? 0.6 : 1 }">
                        <p class="text-caption text-medium-emphasis mb-0">Toca el expediente que se conserva. Se sugiere el de la consulta más antigua.</p>
                        <v-row dense>
                            <v-col v-for="p in preview.patients" :key="p.id" cols="12" sm="6">
                                <v-card
                                    variant="outlined"
                                    rounded="lg"
                                    class="pa-3 h-100"
                                    :color="p.id === keep ? 'primary' : undefined"
                                    :data-test="`merge-card-${p.id}`"
                                    @click="setKeep(p.id)"
                                >
                                    <div class="d-flex align-center ga-2 mb-2">
                                        <v-icon :icon="p.id === keep ? 'mdi-radiobox-marked' : 'mdi-radiobox-blank'" />
                                        <v-chip size="small" :color="p.id === keep ? 'primary' : 'error'" variant="tonal">
                                            {{ p.id === keep ? 'Se conserva' : 'Se da de baja' }}
                                        </v-chip>
                                        <v-chip v-if="p.id === preview.suggested_keep" size="x-small" variant="text">sugerido</v-chip>
                                    </div>
                                    <div class="text-subtitle-1 font-weight-medium text-high-emphasis">{{ p.name }}</div>
                                    <div class="text-caption text-medium-emphasis">ID {{ p.id }}</div>
                                    <div class="text-body-2 mt-2 text-high-emphasis">
                                        <div>Nacimiento: {{ p.birth_date || '—' }}</div>
                                        <div>Celular: {{ p.mobile_phone || '—' }}</div>
                                        <div>
                                            {{ p.consultations }} consulta(s)<span v-if="p.first_consultation"> · {{ p.first_consultation }}<span v-if="p.last_consultation !== p.first_consultation"> a {{ p.last_consultation }}</span></span>
                                        </div>
                                        <div class="text-caption text-medium-emphasis">Registrado: {{ p.registered || '—' }}</div>
                                    </div>
                                </v-card>
                            </v-col>
                        </v-row>

                        <v-alert v-if="!preview.same_name_and_birth_date" type="warning" variant="tonal" density="compact">
                            El nombre o la fecha de nacimiento no coinciden. Revisa que de verdad sea la misma persona.
                        </v-alert>

                        <div>
                            <div class="text-subtitle-2 mb-2">Pasan al expediente que se conserva:</div>
                            <div v-if="preview.moves.length" class="d-flex flex-wrap ga-2">
                                <v-chip v-for="m in preview.moves" :key="m.label" size="small" variant="tonal">{{ m.label }}: {{ m.count }}</v-chip>
                            </div>
                            <p v-else class="text-body-2 text-medium-emphasis mb-0">El otro expediente no tiene registros que mover.</p>
                            <p v-if="fillsText" class="text-body-2 text-medium-emphasis mt-2 mb-0">
                                Datos vacíos que se completan con el otro expediente: {{ fillsText }}.
                            </p>
                        </div>

                        <v-checkbox v-model="confirm" density="compact" hide-details color="primary" data-test="merge-confirm"
                            label="Confirmo que los dos expedientes son de la misma persona." />
                    </div>
                    <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mt-3">{{ error }}</v-alert>
                </template>
            </v-card-text>
            <v-card-actions class="pa-4 pt-0">
                <v-btn v-if="other" variant="text" prepend-icon="mdi-arrow-left" @click="back">Elegir otro</v-btn>
                <v-spacer />
                <v-btn variant="text" @click="emit('update:modelValue', false)">Cancelar</v-btn>
                <v-btn
                    v-if="other"
                    color="primary"
                    variant="flat"
                    prepend-icon="mdi-call-merge"
                    :disabled="!preview || !confirm || loadingPreview"
                    :loading="merging"
                    @click="merge"
                >Fusionar expedientes</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

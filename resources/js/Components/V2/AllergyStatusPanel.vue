<script setup>
import { computed, watch } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

// Alergias en la consulta (auditoría calidad 2026-10-02: 0.6 % de pacientes con alergias registradas).
// - Sin alergias registradas: propone "Niega alergias" ya seleccionado; el médico lo cambia a
//   "Tiene alergias" y las escribe. Al guardar se registra en el expediente con procedencia.
// - Con alergias registradas: se muestran (no se sobrescriben) y se pueden agregar más.
const props = defineProps({
    form: { type: Object, required: true },
    allergyState: { type: Object, default: null },
});

const hasRegistered = computed(() => props.allergyState?.status === 'present');

const SEVERITY_COLOR = { LEVE: 'warning', MODERADA: 'orange', GRAVE: 'error', ANAFILAXIA: 'purple' };
const typeOptions = [
    { title: tr('Medicamento'), value: 'MEDICAMENTO' },
    { title: tr('Alimento'), value: 'ALIMENTO' },
    { title: tr('Ambiental'), value: 'AMBIENTAL' },
    { title: tr('Látex'), value: 'LATEX' },
    { title: tr('Otro'), value: 'OTRO' },
];
const severityOptions = [
    { title: tr('Leve'), value: 'LEVE' },
    { title: tr('Moderada'), value: 'MODERADA' },
    { title: tr('Grave'), value: 'GRAVE' },
    { title: tr('Anafilaxia'), value: 'ANAFILAXIA' },
];

function emptyRow() {
    return { allergen: '', allergy_type: 'MEDICAMENTO', severity: 'LEVE', reaction_description: '' };
}

// Default: "Niega alergias" solo si el paciente no tiene alergias registradas.
watch(() => props.allergyState, (state) => {
    if (!state) return;
    if (!Array.isArray(props.form.allergies)) props.form.allergies = [];
    if (state.status === 'present') {
        if (props.form.allergy_status === 'denied') props.form.allergy_status = null;
    } else if (!props.form.allergy_status) {
        props.form.allergy_status = 'denied';
    }
}, { immediate: true });

watch(() => props.form.allergy_status, (val) => {
    if (val === 'present' && !hasRegistered.value && (props.form.allergies || []).length === 0) {
        props.form.allergies = [emptyRow()];
    }
    if (val === 'denied') {
        props.form.allergies = [];
    }
});

function addRow() {
    props.form.allergy_status = 'present';
    props.form.allergies = [...(props.form.allergies || []), emptyRow()];
}

function removeRow(index) {
    props.form.allergies = props.form.allergies.filter((_, i) => i !== index);
    if (hasRegistered.value && props.form.allergies.length === 0) {
        props.form.allergy_status = null;
    }
}

const provenanceText = computed(() => {
    const p = props.allergyState?.provenance;
    if (!p) return '';
    if (p.source === 'antecedente') return tr('Según antecedentes del expediente');
    if (p.source === 'paciente') {
        const when = p.recorded_at
            ? ` el ${new Date(p.recorded_at).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' })}`
            : '';
        return tr`Declarado por el paciente en su historia clínica${when}: confírmalo`;
    }
    const parts = [];
    if (p.recorded_by) parts.push(p.recorded_by);
    if (p.consultation_id) parts.push(tr`consulta #${p.consultation_id}`);
    if (p.recorded_at) {
        parts.push(new Date(p.recorded_at).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' }));
    }
    return parts.length ? tr`Registrado por ${parts.join(' · ')}` : '';
});

const missingAllergen = computed(() =>
    props.form.allergy_status === 'present' && !hasRegistered.value
    && !(props.form.allergies || []).some((a) => String(a.allergen || '').trim() !== '')
);
</script>

<template>
    <v-card variant="outlined" rounded="xl">
        <v-card-title class="text-subtitle-1 font-weight-bold d-flex align-center">
            <v-icon class="mr-2" size="small" :color="hasRegistered ? 'error' : undefined">mdi-alert-octagon-outline</v-icon>
            Alergias
        </v-card-title>
        <v-card-text class="d-flex flex-column ga-3">
            <!-- Alergias ya registradas: se muestran, nunca se sobrescriben -->
            <template v-if="hasRegistered">
                <div class="d-flex flex-wrap ga-2">
                    <v-chip
                        v-for="(a, i) in allergyState.allergies"
                        :key="i"
                        :color="SEVERITY_COLOR[a.severity] || 'error'"
                        variant="tonal"
                        prepend-icon="mdi-alert"
                    >
                        {{ a.allergen }}<span v-if="a.severity" class="ml-1 text-caption">({{ a.severity.toLowerCase() }})</span>
                    </v-chip>
                </div>
                <p v-if="provenanceText" class="text-caption text-medium-emphasis mb-0">{{ provenanceText }}</p>
            </template>

            <!-- Sin alergias registradas: "Niega alergias" por defecto -->
            <template v-else>
                <v-radio-group v-model="form.allergy_status" inline hide-details density="compact">
                    <v-radio label="Niega alergias" value="denied" />
                    <v-radio label="Tiene alergias" value="present" color="error" />
                </v-radio-group>
                <p v-if="allergyState?.status === 'denied' && provenanceText" class="text-caption text-medium-emphasis mb-0">
                    Antes: niega alergias. {{ provenanceText }}
                </p>
                <p v-else-if="form.allergy_status === 'denied'" class="text-caption text-medium-emphasis mb-0">
                    Al guardar quedará en el expediente que el paciente niega alergias, con tu nombre y la fecha.
                </p>
            </template>

            <!-- Captura de alergias nuevas -->
            <template v-if="form.allergy_status === 'present'">
                <v-row v-for="(row, i) in form.allergies" :key="i" dense align="center">
                    <v-col cols="12" sm="4">
                        <v-text-field
                            v-model="row.allergen"
                            label="Alérgeno *"
                            placeholder="Ej: Penicilina"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            :error-messages="form.errors?.[`allergies.${i}.allergen`]"
                        />
                    </v-col>
                    <v-col cols="6" sm="3">
                        <v-select v-model="row.allergy_type" :items="typeOptions" label="Tipo" variant="outlined" density="compact" hide-details />
                    </v-col>
                    <v-col cols="6" sm="3">
                        <v-select v-model="row.severity" :items="severityOptions" label="Severidad" variant="outlined" density="compact" hide-details />
                    </v-col>
                    <v-col cols="12" sm="2" class="d-flex justify-end">
                        <v-btn icon="mdi-close" variant="text" size="small" color="error" @click="removeRow(i)" />
                    </v-col>
                    <v-col cols="12">
                        <v-text-field
                            v-model="row.reaction_description"
                            label="Reacción (opcional)"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                </v-row>
                <v-alert v-if="missingAllergen" type="warning" variant="tonal" density="compact">
                    Escribe al menos un alérgeno; si lo dejas vacío no se registrará nada.
                </v-alert>
            </template>

            <div>
                <v-btn variant="text" size="small" prepend-icon="mdi-plus" @click="addRow">
                    {{ hasRegistered ? 'Agregar otra alergia' : 'Agregar alergia' }}
                </v-btn>
            </div>
        </v-card-text>
    </v-card>
</template>

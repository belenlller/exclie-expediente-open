<script setup>
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import { debounce } from 'lodash';
import { buildAllergyEntries, medicationAllergyConflicts } from '@/Utils/allergyMatch';
import { detectarSustancias, grupoPropuesto } from '@/Utils/sustanciasControladas';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Array, default: () => [] },
    // Alergias del paciente (PatientAllergyStatusService) + las escritas en esta consulta:
    // si el medicamento coincide, aviso visible NO bloqueante.
    allergyState: { type: Object, default: null },
    typedAllergies: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:modelValue']);

// Route and presentation options
// Las más usadas primero, a un clic (comentario de una médica usuaria, 2026-10-14); luego el resto.
const routeOptions = [
    'Oral',
    'Vaginal',
    'Transdérmica',
    'Tópica',
    'Intramuscular',
    'Sublingual',
    'Intravenosa',
    'Subcutánea',
    'Intradérmica',
    'Oftálmica',
    'Ótica',
    'Nasal',
    'Inhalatoria',
    'Rectal',
];

// Receta estructurada (auditoría calidad 2026-10-02: solo 4.2 % de las recetas tenía
// dosis + frecuencia + duración). Se guardan como texto en las mismas columnas de siempre,
// así la impresión y las recetas existentes no cambian.
const frequencyOptions = [
    'Cada 4 horas',
    'Cada 6 horas',
    'Cada 8 horas',
    'Cada 12 horas',
    'Cada 24 horas',
    'Una vez al día',
    'Dos veces al día',
    'Tres veces al día',
    'Antes de cada comida',
    'En ayunas',
    'Por la noche',
    'Cada semana',
    'Dosis única',
    'En caso de dolor o fiebre',
];

const durationUnits = ['días', 'semanas', 'meses', 'Dosis única', 'Uso continuo', 'Según indicación'];
const COUNTABLE_UNITS = { 'días': ['día', 'días'], semanas: ['semana', 'semanas'], meses: ['mes', 'meses'] };

// Vía sugerida a partir de la presentación del catálogo (el médico puede cambiarla).
const ROUTE_BY_PRESENTATION = [
    [/tableta|capsula|cápsula|jarabe|suspensi|gragea|sobre|polvo/i, 'Oral'],
    [/oft[aá]lmic/i, 'Oftálmica'],
    [/[oó]tic/i, 'Ótica'],
    [/crema|ung[uü]ento|gel|loci[oó]n|pomada/i, 'Tópica'],
    [/inhal|aerosol/i, 'Inhalatoria'],
    [/supositorio/i, 'Rectal'],
    [/[oó]vulo/i, 'Vaginal'],
    [/parche/i, 'Transdérmica'],
    [/nasal/i, 'Nasal'],
];

function routeFromPresentation(presentation) {
    if (!presentation) return null;
    const hit = ROUTE_BY_PRESENTATION.find(([re]) => re.test(presentation));
    return hit ? hit[1] : null;
}

function composeDuration(amount, unit) {
    if (!unit) return '';
    if (COUNTABLE_UNITS[unit]) {
        const n = Number(amount);
        if (!n || n <= 0) return '';
        return `${n} ${n === 1 ? COUNTABLE_UNITS[unit][0] : COUNTABLE_UNITS[unit][1]}`;
    }
    return unit;
}

// "7 días" → { amount: 7, unit: 'días' }; texto libre no reconocido → null
function parseDuration(text) {
    const t = String(text || '').trim();
    if (!t) return null;
    const m = t.match(/^(\d+)\s*(d[ií]as?|semanas?|mes(?:es)?)\b/i);
    if (m) {
        const u = m[2].toLowerCase();
        const unit = u.startsWith('d') ? 'días' : (u.startsWith('s') ? 'semanas' : 'meses');
        return { amount: Number(m[1]), unit };
    }
    const special = durationUnits.find((u) => u.toLowerCase() === t.toLowerCase());
    return special ? { amount: null, unit: special } : null;
}

const presentationOptions = [
    'Tabletas',
    'Cápsulas',
    'Jarabe',
    'Solución inyectable',
    'Crema',
    'Ungüento',
    'Gotas',
    'Supositorio',
    'Parche',
    'Aerosol',
];

// COFEPRIS controlled medication groups (Mexico)
// I-III: pharmacy retains the prescription, must be printed on a separate sheet
// IV-V: regular prescription but with stamp/folio, separation optional but recommended
// 'NONE' is a sentinel for "no controlado" — backend normalizes to null on save
// (Vuetify v-select renders nullish values as placeholder text, not as selected.)
const controlledGroupOptions = [
    { value: 'NONE', title: tr('No controlado') },
    { value: 'I', title: tr('Grupo I — Estupefacientes (receta especial COFEPRIS)') },
    { value: 'II', title: tr('Grupo II — Psicotrópicos fuertes (receta separada, retiene farmacia)') },
    { value: 'III', title: tr('Grupo III — Benzodiacepinas / opioides menores (receta separada)') },
    { value: 'IV', title: tr('Grupo IV — Antibióticos / hormonales') },
    { value: 'V', title: tr('Grupo V — Venta libre con prescripción') },
];

const groupChipColor = {
    I: 'red-darken-2',
    II: 'deep-orange-darken-1',
    III: 'amber-darken-3',
    IV: 'blue-darken-1',
    V: 'grey-darken-1',
};

// Form for new prescription
const newPrescription = ref({
    medication: null, // used for autocomplete selection or typed name
    medication_id: null,
    dosage: '',
    frequency: '',
    duration: '',
    notes: '',
    route: null,
    presentation: null,
    controlled_group: 'NONE',
    generic_name: null,
});

// Duración estructurada: número + unidad → texto ("7 días") al agregar
const durationAmount = ref(null);
const durationUnit = ref('días');

// Separate search text to preserve user input
const medicationSearchText = ref('');

// Autocomplete suggestions
const medicationSuggestions = ref([]);

// Computed prescriptions list
const prescriptions = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

// Search medications from history
const searchMedications = debounce(async (query) => {
    if (!query || query.length < 2) {
        medicationSuggestions.value = [];
        return;
    }

    try {
        const response = await axios.get(route('clinical.medications.search'), {
            params: { q: query },
        });

        medicationSuggestions.value = response.data.medications || [];
    } catch (error) {
        console.error('Error searching medications:', error);
        medicationSuggestions.value = [];
    }
}, 300);

// History suggestions state
const historySuggestions = ref({
    dosage: [],
    frequency: [],
    duration: [],
    notes: [],
});

// Search history for autocomplete fields
const searchHistory = debounce(async (field, query) => {
    try {
        const response = await axios.get(route('clinical.field-history.suggestions'), {
            params: {
                field_name: field,
                limit: 10
            },
        });

        const mapKey = field.replace('prescription_', '');
        historySuggestions.value[mapKey] = response.data.suggestions || [];
    } catch (error) {
        console.error('Error fetching history:', error);
    }
}, 300);

// Add prescription to list
function addPrescription() {
    let medicationName = '';
    if (typeof newPrescription.value.medication === 'string') {
        medicationName = newPrescription.value.medication.trim();
    } else if (typeof newPrescription.value.medication === 'object' && newPrescription.value.medication !== null) {
        medicationName = newPrescription.value.medication.commercial_name || newPrescription.value.medication.name || newPrescription.value.medication.label || '';
    }

    // Fallback: if the medication field is empty but the user typed something, use the search text
    if (!medicationName && medicationSearchText.value) {
        medicationName = medicationSearchText.value.trim();
    }

    if (!medicationName) {
        alert(tr('El medicamento es requerido'));
        return;
    }

    const duration = composeDuration(durationAmount.value, durationUnit.value) || (newPrescription.value.duration || '');

    prescriptions.value = [
        ...prescriptions.value,
        {
            medication: medicationName,
            medication_id: newPrescription.value.medication_id,
            dosage: newPrescription.value.dosage || '',
            frequency: newPrescription.value.frequency || '',
            duration,
            notes: newPrescription.value.notes || '',
            route: newPrescription.value.route || '',
            generic_name: newPrescription.value.generic_name || null,
            presentation: newPrescription.value.presentation || '',
            controlled_group: (newPrescription.value.controlled_group && newPrescription.value.controlled_group !== 'NONE')
                ? newPrescription.value.controlled_group
                : null,
        },
    ];

    newPrescription.value = {
        medication: null,
        medication_id: null,
        dosage: '',
        frequency: '',
        duration: '',
        notes: '',
        route: null,
        presentation: null,
        controlled_group: 'NONE',
        generic_name: null,
    };
    durationAmount.value = null;
    durationUnit.value = 'días';
    medicationSearchText.value = '';
    grupoElegidoPorMedico.value = false;
}

// Remove prescription from list
function removePrescription(index) {
    prescriptions.value = prescriptions.value.filter((_, i) => i !== index);
}

// Handle autocomplete selection
function onMedicationSelect(med) {
    if (med && typeof med === 'object') {
        // Prellenado: catálogo (concentración, presentación → vía) y, si existe, la última
        // indicación de este médico para el mismo medicamento. Todo editable.
        const last = med.last_used || {};
        newPrescription.value.medication_id = med.id || null;
        newPrescription.value.generic_name = med.generic_name || null;
        newPrescription.value.dosage = last.dosage || med.concentration || '';
        newPrescription.value.frequency = last.frequency || med.frequency || '';
        newPrescription.value.duration = last.duration || med.duration || '';
        const parsed = parseDuration(newPrescription.value.duration);
        if (parsed) {
            durationAmount.value = parsed.amount;
            durationUnit.value = parsed.unit;
        }
        if (!newPrescription.value.route) {
            newPrescription.value.route = last.route || routeFromPresentation(med.presentation) || null;
        }

        if (med.presentation && !newPrescription.value.presentation) {
            const match = presentationOptions.find(
                opt => opt.toLowerCase() === med.presentation.toLowerCase()
            );
            newPrescription.value.presentation = match || med.presentation;
        }

        // Autocomplete COFEPRIS group from catalog (doctor can override)
        if (med.controlled_group && (!newPrescription.value.controlled_group || newPrescription.value.controlled_group === 'NONE')) {
            newPrescription.value.controlled_group = med.controlled_group;
        }
    }
}

// Clear medication_id when user types freely
function onMedicationClear() {
    newPrescription.value.medication_id = null;
    newPrescription.value.generic_name = null;
    newPrescription.value.controlled_group = 'NONE';
}

// How many separate sheets will be generated when printing
// Rule: any prescription with controlled_group != null prints on its own sheet,
// grouped by group (I, II, III, IV, V). All non-controlled go on one shared sheet.
const printSheetsBreakdown = computed(() => {
    const groups = new Set();
    let hasNonControlled = false;

    for (const p of prescriptions.value) {
        if (p.controlled_group) {
            groups.add(p.controlled_group);
        } else {
            hasNonControlled = true;
        }
    }

    const groupSheets = Array.from(groups).sort();
    return {
        total: groupSheets.length + (hasNonControlled ? 1 : 0),
        groups: groupSheets,
        hasNonControlled,
    };
});

// ── Aviso de alergias (no bloqueante) ──
const allergyEntries = computed(() => buildAllergyEntries(props.allergyState, props.typedAllergies));

const currentMedicationText = computed(() => {
    const m = newPrescription.value.medication;
    const name = typeof m === 'string' ? m : (m?.commercial_name || m?.name || '');
    return [name || medicationSearchText.value, newPrescription.value.generic_name].filter(Boolean).join(' ');
});

const currentConflicts = computed(() => medicationAllergyConflicts(currentMedicationText.value, allergyEntries.value));

// ── Sustancias del DOF 15-ene-2026 (tramadol y demás del transitorio segundo, vigentes desde el 14-jul-2026) ──
// Se propone su grupo y se avisa; si el médico elige otro grupo en el selector, se respeta y ya no se cambia solo.
const grupoElegidoPorMedico = ref(false);
const sustanciasDetectadas = computed(() => detectarSustancias(currentMedicationText.value));
const grupoSugerido = computed(() => grupoPropuesto(sustanciasDetectadas.value));
const grupoDistintoAlSugerido = computed(() =>
    Boolean(grupoSugerido.value) && newPrescription.value.controlled_group !== grupoSugerido.value);
const etiquetaGrupo = (value) => controlledGroupOptions.find((o) => o.value === value)?.title || value;

// Otra sustancia (o ninguna): la elección anterior del médico ya no aplica.
watch(() => sustanciasDetectadas.value.map((s) => s.clave).join('|'), () => {
    grupoElegidoPorMedico.value = false;
});

// Aplica la propuesta (también si el catálogo trae el grupo anterior a la reforma), salvo que el médico ya eligió.
watch([grupoSugerido, () => newPrescription.value.controlled_group], ([sugerido, actual]) => {
    if (sugerido && !grupoElegidoPorMedico.value && actual !== sugerido) {
        newPrescription.value.controlled_group = sugerido;
    }
});

function rowSustancias(item) {
    return detectarSustancias([item.medication, item.generic_name].filter(Boolean).join(' '));
}

function rowGrupoDistinto(item) {
    const sugerido = grupoPropuesto(rowSustancias(item));
    return sugerido && (item.controlled_group || null) !== sugerido ? sugerido : null;
}

function rowConflicts(item) {
    return medicationAllergyConflicts([item.medication, item.generic_name].filter(Boolean).join(' '), allergyEntries.value);
}

// Campos que faltan para una receta completa (aviso, no bloquea)
const missingFields = computed(() => {
    const missing = [];
    if (!String(newPrescription.value.dosage || '').trim()) missing.push(tr('dosis'));
    if (!String(newPrescription.value.frequency || '').trim()) missing.push(tr('frecuencia'));
    if (!composeDuration(durationAmount.value, durationUnit.value)) missing.push(tr('duración'));
    if (!newPrescription.value.route) missing.push(tr('vía'));
    return missing;
});

function rowMissing(item) {
    return ['dosage', 'frequency', 'duration', 'route'].filter((k) => !String(item[k] || '').trim());
}

const MISSING_LABEL = { dosage: tr('dosis'), frequency: tr('frecuencia'), duration: tr('duración'), route: tr('vía') };

const frequencyItems = computed(() => [...new Set([...frequencyOptions, ...(historySuggestions.value.frequency || [])])]);

const tableHeaders = [
    { title: tr('Medicamento'), key: 'medication', sortable: false },
    { title: 'COFEPRIS', key: 'controlled_group', sortable: false, width: 110 },
    { title: tr('Vía'), key: 'route', sortable: false },
    { title: tr('Presentación'), key: 'presentation', sortable: false },
    { title: tr('Dosis'), key: 'dosage', sortable: false },
    { title: tr('Frecuencia'), key: 'frequency', sortable: false },
    { title: tr('Duración'), key: 'duration', sortable: false },
    { title: tr('Notas'), key: 'notes', sortable: false },
    { title: tr('Acciones'), key: 'actions', sortable: false, align: 'center' },
];
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Add Prescription Form -->
        <v-card variant="outlined" rounded="xl" class="bg-grey-lighten-4">
            <v-card-text>
                <v-row dense>
                    <!-- Medication -->
                    <v-col cols="12">
                        <v-combobox
                            v-model="newPrescription.medication"
                            :items="medicationSuggestions"
                            item-title="commercial_name"
                            return-object
                            label="Medicamento *"
                            placeholder="Buscar o escribir nombre..."
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            clearable
                            bg-color="white"
                            @update:search="(q) => { medicationSearchText = q; searchMedications(q); }"
                            @update:model-value="onMedicationSelect"
                            @click:clear="onMedicationClear"
                        >
                            <template v-slot:item="{ props, item }">
                                <v-list-item v-bind="props" :title="item.raw.commercial_name">
                                    <template v-slot:subtitle>
                                        <div class="text-caption text-medium-emphasis">
                                            {{ item.raw.generic_name || '' }}
                                            <span v-if="item.raw.presentation"> &middot; {{ item.raw.presentation }}</span>
                                            <span v-if="item.raw.concentration"> &middot; {{ item.raw.concentration }}</span>
                                        </div>
                                    </template>
                                </v-list-item>
                            </template>
                        </v-combobox>

                        <div v-if="newPrescription.medication_id" class="text-caption text-success mt-1 d-flex align-center">
                            <v-icon size="small" class="mr-1">mdi-check-circle</v-icon>
                            Vinculado al cat&aacute;logo (ID: {{ newPrescription.medication_id }})
                        </div>

                        <!-- Aviso de alergia: visible, NO bloquea -->
                        <v-alert
                            v-if="currentConflicts.length"
                            type="error"
                            variant="tonal"
                            density="compact"
                            icon="mdi-alert-octagon"
                            class="mt-2"
                        >
                            <strong>Alergia registrada: {{ currentConflicts.join(', ') }}.</strong>
                            Este medicamento podr&iacute;a estar relacionado. Verifica antes de recetar.
                        </v-alert>
                    </v-col>

                    <!-- Route -->
                    <v-col cols="12" sm="6">
                        <v-select
                            v-model="newPrescription.route"
                            :items="routeOptions"
                            label="Vía de Administración"
                            placeholder="Selecciona..."
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            clearable
                            bg-color="white"
                        />
                    </v-col>

                    <!-- Presentation -->
                    <v-col cols="12" sm="6">
                        <v-combobox
                            v-model="newPrescription.presentation"
                            :items="presentationOptions"
                            label="Presentación"
                            placeholder="Selecciona o escribe..."
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            clearable
                            bg-color="white"
                        />
                    </v-col>

                    <!-- Dosage -->
                    <v-col cols="12" sm="6" md="3">
                        <v-combobox
                            v-model="newPrescription.dosage"
                            :items="historySuggestions.dosage"
                            label="Dosis / Prescripción"
                            placeholder="Ej: 1 tableta de 500 mg"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                            @update:search="(q) => searchHistory('prescription_dosage', q)"
                        />
                    </v-col>

                    <!-- Frequency -->
                    <v-col cols="12" sm="6" md="3">
                        <v-combobox
                            v-model="newPrescription.frequency"
                            :items="frequencyItems"
                            label="Frecuencia"
                            placeholder="Ej: Cada 8 horas"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                            @update:search="(q) => searchHistory('prescription_frequency', q)"
                        />
                    </v-col>

                    <!-- Duration: número + unidad (se guarda como texto, p. ej. "7 días") -->
                    <v-col cols="12" sm="6" md="3">
                        <div class="d-flex ga-1">
                            <v-text-field
                                v-if="['días', 'semanas', 'meses'].includes(durationUnit)"
                                v-model.number="durationAmount"
                                label="Duración"
                                type="number"
                                min="1"
                                placeholder="7"
                                variant="outlined"
                                density="compact"
                                hide-details="auto"
                                bg-color="white"
                                style="max-width: 96px;"
                            />
                            <v-select
                                v-model="durationUnit"
                                :items="durationUnits"
                                :label="['días', 'semanas', 'meses'].includes(durationUnit) ? 'Unidad' : 'Duración'"
                                variant="outlined"
                                density="compact"
                                hide-details="auto"
                                bg-color="white"
                            />
                        </div>
                    </v-col>

                    <!-- Notes -->
                    <v-col cols="12" sm="6" md="3">
                        <v-combobox
                            v-model="newPrescription.notes"
                            :items="historySuggestions.notes"
                            label="Notas"
                            placeholder="Indicaciones adicionales..."
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                            @update:search="(q) => searchHistory('prescription_notes', q)"
                        />
                    </v-col>

                    <!-- COFEPRIS Controlled Group -->
                    <v-col cols="12">
                        <v-select
                            v-model="newPrescription.controlled_group"
                            :items="controlledGroupOptions"
                            item-title="title"
                            item-value="value"
                            label="Grupo COFEPRIS (controlados)"
                            placeholder="No controlado"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                            prepend-inner-icon="mdi-shield-alert-outline"
                            persistent-hint
                            hint="Marca el grupo si es un medicamento controlado. Los grupos I-III se imprimen en hoja separada (la farmacia retiene la receta)."
                            @update:model-value="grupoElegidoPorMedico = true"
                        />
                        <v-alert
                            v-if="sustanciasDetectadas.length"
                            type="warning"
                            variant="tonal"
                            density="compact"
                            icon="mdi-shield-alert-outline"
                            class="mt-3"
                            data-testid="aviso-controlado"
                        >
                            <div v-for="s in sustanciasDetectadas" :key="s.clave" class="text-body-2 mb-1">
                                <template v-if="s.grupo">
                                    <strong>{{ s.nombre }}</strong>: medicamento controlado desde el 14 de julio de 2026
                                    (artículo 245, fracción {{ s.fraccion_245 }}, de la Ley General de Salud).
                                    Grupo de receta {{ s.grupo }}: {{ s.regla_corta }}
                                </template>
                                <template v-else>
                                    <strong>{{ s.nombre }}</strong>: sustancia incluida en el artículo 245 (fracción
                                    {{ s.fraccion_245 }}) de la Ley General de Salud desde el 14 de julio de 2026. Revisa el
                                    grupo de la receta.
                                </template>
                            </div>
                            <div v-if="grupoSugerido" class="text-caption">
                                <template v-if="grupoDistintoAlSugerido">
                                    Elegiste «{{ etiquetaGrupo(newPrescription.controlled_group) }}»; se propone el grupo {{ grupoSugerido }}. Se guarda tu elección.
                                </template>
                                <template v-else>
                                    Se propuso el grupo {{ grupoSugerido }}. Puedes cambiarlo si no aplica.
                                </template>
                            </div>
                        </v-alert>
                    </v-col>

                    <!-- Add Button -->
                    <v-col cols="12" class="d-flex justify-end align-center ga-3 mt-2">
                        <span v-if="missingFields.length && (newPrescription.medication || medicationSearchText)" class="text-caption text-warning">
                            <v-icon size="x-small" class="mr-1">mdi-alert-outline</v-icon>Falta: {{ missingFields.join(', ') }}
                        </span>
                        <v-btn
                            color="primary"
                            variant="tonal"
                            prepend-icon="mdi-plus"
                            @click="addPrescription"
                        >
                            Agregar Medicamento
                        </v-btn>
                    </v-col>
                </v-row>
            </v-card-text>
        </v-card>

        <!-- Prescriptions Table -->
        <v-card v-if="prescriptions.length > 0" variant="outlined" rounded="xl">
            <v-card-title class="text-subtitle-2 font-weight-bold">
                Medicamentos Agregados ({{ prescriptions.length }})
            </v-card-title>
            
            <v-data-table
                :headers="tableHeaders"
                :items="prescriptions"
                density="compact"
                hide-default-footer
                class="bg-transparent"
                disable-sort
            >
                <template v-slot:item.medication="{ item }">
                    <div class="font-weight-medium">{{ item.medication }}</div>
                    <div v-if="item.medication_id" class="text-caption text-success d-flex align-center">
                        <v-icon size="x-small" class="mr-1">mdi-link</v-icon>Catálogo
                    </div>
                    <div v-if="rowConflicts(item).length" class="text-caption text-error d-flex align-center">
                        <v-icon size="x-small" class="mr-1">mdi-alert-octagon</v-icon>Alergia: {{ rowConflicts(item).join(', ') }}
                    </div>
                    <div v-if="rowMissing(item).length" class="text-caption text-warning">
                        Falta: {{ rowMissing(item).map((k) => MISSING_LABEL[k]).join(', ') }}
                    </div>
                </template>
                <template v-slot:item.controlled_group="{ item }">
                    <v-chip
                        v-if="item.controlled_group"
                        :color="groupChipColor[item.controlled_group] || 'grey'"
                        size="x-small"
                        variant="flat"
                        density="compact"
                        class="font-weight-bold"
                    >
                        {{ item.controlled_group }}
                    </v-chip>
                    <span v-else class="text-caption text-medium-emphasis">—</span>
                    <div v-if="rowGrupoDistinto(item)" class="text-caption text-warning">
                        Propuesto: {{ rowGrupoDistinto(item) }}
                    </div>
                </template>
                <template v-slot:item.route="{ item }">
                    <span class="text-caption">{{ item.route || '-' }}</span>
                </template>
                <template v-slot:item.presentation="{ item }">
                    <span class="text-caption">{{ item.presentation || '-' }}</span>
                </template>
                <template v-slot:item.dosage="{ item }">
                    <span class="text-caption">{{ item.dosage || '-' }}</span>
                </template>
                <template v-slot:item.frequency="{ item }">
                    <span class="text-caption">{{ item.frequency || '-' }}</span>
                </template>
                <template v-slot:item.duration="{ item }">
                    <span class="text-caption">{{ item.duration || '-' }}</span>
                </template>
                <template v-slot:item.notes="{ item }">
                    <span class="text-caption text-medium-emphasis">{{ item.notes || '-' }}</span>
                </template>
                <template v-slot:item.actions="{ index }">
                    <v-btn
                        icon="mdi-delete"
                        variant="text"
                        color="error"
                        density="comfortable"
                        @click="removePrescription(index)"
                    />
                </template>
            </v-data-table>
        </v-card>

        <!-- Empty State -->
        <v-card v-else variant="outlined" rounded="xl" class="bg-grey-lighten-4 pa-6 text-center">
            <v-icon size="large" color="grey-lighten-1" class="mb-2">mdi-pill</v-icon>
            <div class="text-body-2 text-medium-emphasis">
                No hay medicamentos agregados. Completa el formulario de arriba y haz clic en "Agregar Medicamento".
            </div>
        </v-card>

        <!-- Print Sheets Breakdown — visible only when there are multiple sheets -->
        <v-alert
            v-if="prescriptions.length > 0 && printSheetsBreakdown.total > 1"
            type="info"
            variant="tonal"
            density="compact"
            icon="mdi-printer-outline"
            class="mt-1"
        >
            <div class="text-body-2 font-weight-medium mb-1">
                Al imprimir se generarán {{ printSheetsBreakdown.total }} hojas separadas:
            </div>
            <ul class="ml-4" style="list-style: disc;">
                <li v-for="g in printSheetsBreakdown.groups" :key="g" class="text-caption">
                    Grupo {{ g }} — receta independiente (la farmacia retiene)
                </li>
                <li v-if="printSheetsBreakdown.hasNonControlled" class="text-caption">
                    No controlados — receta normal (paciente conserva)
                </li>
            </ul>
        </v-alert>
    </div>
</template>

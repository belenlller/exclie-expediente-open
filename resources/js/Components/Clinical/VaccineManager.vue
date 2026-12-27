<script setup>
import { ref, computed, onMounted } from 'vue';
import axios from 'axios';
import { useDate } from 'vuetify';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:modelValue']);
const dateUtils = useDate();

// Vaccine catalog items (loaded from backend)
const catalogVaccines = ref([]);
const filteredVaccines = ref([]);
const isLoadingCatalog = ref(false);
const showAddCustomDialog = ref(false);
const customVaccineForm = ref({ name: '', code: '', manufacturer: '', description: '' });
const savingCustom = ref(false);

// Load initial catalog on mount
onMounted(async () => {
    await loadCatalog();
});

async function loadCatalog(query = '') {
    isLoadingCatalog.value = true;
    try {
        const response = await axios.get(route('clinical.vaccine-catalogs.search'), {
            params: { q: query, limit: 30 },
        });
        catalogVaccines.value = response.data.vaccines || [];
        filteredVaccines.value = catalogVaccines.value.map(v => v.name);
    } catch (e) {
        // Fallback to hardcoded list if endpoint fails
        console.error('Error loading vaccine catalog:', e);
        filteredVaccines.value = [
            'BCG', 'Hepatitis B', 'Pentavalente (DPT+HB+Hib)',
            'DPT (Difteria, Tos ferina, Tétanos)', 'Polio (Sabin/Salk)',
            'Rotavirus', 'Influenza', 'COVID-19',
        ];
    } finally {
        isLoadingCatalog.value = false;
    }
}

const searchVaccines = async (val) => {
    if (typeof val !== 'string') return;
    const query = val.trim();

    if (query.length >= 1) {
        await loadCatalog(query);
    } else {
        await loadCatalog();
    }
};

// Save a custom vaccine to the catalog
async function saveCustomVaccine() {
    if (!customVaccineForm.value.name.trim()) return;

    savingCustom.value = true;
    try {
        const response = await axios.post(route('clinical.vaccine-catalogs.store'), customVaccineForm.value);
        const savedVaccine = response.data.vaccine;

        // Refresh catalog and auto-fill the vaccine name in the form
        await loadCatalog();
        newVaccine.value.vaccine_name = savedVaccine.name;

        // Close dialog and reset
        showAddCustomDialog.value = false;
        customVaccineForm.value = { name: '', code: '', manufacturer: '', description: '' };
    } catch (e) {
        console.error('Error saving custom vaccine:', e);
        alert(tr('Error al guardar la vacuna personalizada.'));
    } finally {
        savingCustom.value = false;
    }
}

const doseTypes = [
    '1ra Dosis',
    '2da Dosis',
    '3ra Dosis',
    '4ta Dosis',
    '5ta Dosis',
    'Refuerzo',
    'Dosis Única',
];

// Form for new vaccine
const newVaccine = ref({
    vaccine_name: '',
    dose_type: '1ra Dosis',
    application_date: new Date(),
    notes: '',
    lot_number: '',
    expiry_date: null,
    manufacturer: '',
    vaccine_code: '',
});

// Computed vaccines list
const vaccines = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

// Add vaccine to list
function addVaccine() {
    if (!newVaccine.value.vaccine_name.trim()) {
        alert(tr('El nombre de la vacuna es requerido'));
        return;
    }

    // Auto-fill manufacturer from catalog if available
    const catalogMatch = catalogVaccines.value.find(v => v.name === newVaccine.value.vaccine_name);
    const manufacturer = newVaccine.value.manufacturer || catalogMatch?.manufacturer || null;
    const vaccineCode = newVaccine.value.vaccine_code || catalogMatch?.code || null;

    vaccines.value = [
        ...vaccines.value,
        {
            vaccine_name: newVaccine.value.vaccine_name,
            dose_type: newVaccine.value.dose_type,
            application_date: newVaccine.value.application_date,
            notes: newVaccine.value.notes,
            lot_number: newVaccine.value.lot_number || null,
            expiry_date: newVaccine.value.expiry_date || null,
            manufacturer: manufacturer,
            vaccine_code: vaccineCode,
        },
    ];

    // Reset form
    newVaccine.value = {
        vaccine_name: '',
        dose_type: '1ra Dosis',
        application_date: new Date(),
        notes: '',
        lot_number: '',
        expiry_date: null,
        manufacturer: '',
        vaccine_code: '',
    };
}

// Remove vaccine from list
function removeVaccine(index) {
    vaccines.value = vaccines.value.filter((_, i) => i !== index);
}

// Format date for display
function formatDate(date) {
    if (!date) return '';
    const d = new Date(date);
    return dateUtils.format(d, 'keyboardDate');
}
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Add Vaccine Form -->
        <v-card variant="outlined" rounded="xl" class="bg-grey-lighten-4">
            <v-card-text>
                <v-row dense>
                    <!-- Vaccine Name -->
                    <v-col cols="12" sm="5">
                        <v-combobox
                            v-model="newVaccine.vaccine_name"
                            :items="filteredVaccines"
                            :loading="isLoadingCatalog"
                            label="Vacuna *"
                            placeholder="Nombre de la vacuna..."
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                            @update:search="searchVaccines"
                        />
                    </v-col>

                    <!-- Add Custom Vaccine Button -->
                    <v-col cols="12" sm="1" class="d-flex align-center">
                        <v-tooltip text="Agregar vacuna personalizada al catálogo" location="top">
                            <template #activator="{ props: tooltipProps }">
                                <v-btn
                                    v-bind="tooltipProps"
                                    icon="mdi-plus-circle-outline"
                                    size="small"
                                    variant="text"
                                    color="secondary"
                                    @click="showAddCustomDialog = true"
                                />
                            </template>
                        </v-tooltip>
                    </v-col>

                    <!-- Dose Type -->
                    <v-col cols="12" sm="6">
                        <v-select
                            v-model="newVaccine.dose_type"
                            :items="doseTypes"
                            label="Tipo de Dosis *"
                            placeholder="Selecciona el tipo"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                        />
                    </v-col>

                    <!-- Application Date -->
                    <v-col cols="12" sm="6">
                        <v-text-field
                            v-model="newVaccine.application_date"
                            type="date"
                            label="Fecha de Aplicación *"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                        />
                    </v-col>

                    <!-- Notes -->
                    <v-col cols="12" sm="6">
                        <v-text-field
                            v-model="newVaccine.notes"
                            label="Notas"
                            placeholder="Reacciones, observaciones..."
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                        />
                    </v-col>
                </v-row>

                <!-- COFEPRIS Traceability Fields -->
                <v-row dense class="mt-2">
                    <v-col cols="12" sm="6" md="3">
                        <v-text-field
                            v-model="newVaccine.lot_number"
                            label="No. de Lote"
                            placeholder="Ej: AB1234"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                        />
                    </v-col>
                    <v-col cols="12" sm="6" md="3">
                        <v-text-field
                            v-model="newVaccine.expiry_date"
                            type="date"
                            label="Fecha de Caducidad"
                            placeholder="Caducidad"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                            clearable
                        />
                    </v-col>
                    <v-col cols="12" sm="6" md="3">
                        <v-text-field
                            v-model="newVaccine.manufacturer"
                            label="Fabricante"
                            placeholder="Ej: Pfizer, AstraZeneca"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                        />
                    </v-col>
                    <v-col cols="12" sm="6" md="3">
                        <v-text-field
                            v-model="newVaccine.vaccine_code"
                            label="Código Vacuna"
                            placeholder="NOM-036 (opcional)"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                        />
                    </v-col>
                </v-row>

                <!-- Add Button -->
                <div class="d-flex justify-end mt-4">
                    <v-btn
                        color="primary"
                        variant="tonal"
                        prepend-icon="mdi-plus"
                        @click="addVaccine"
                    >
                        Agregar Vacuna
                    </v-btn>
                </div>
            </v-card-text>
        </v-card>

        <!-- Vaccines Table -->
        <div v-if="vaccines.length > 0">
            <div class="text-caption font-weight-bold text-medium-emphasis mb-2">
                Vacunas Aplicadas ({{ vaccines.length }})
            </div>
            <v-table density="compact" class="border rounded-lg bg-white overflow-hidden">
                <thead class="bg-grey-lighten-4">
                    <tr>
                        <th class="font-weight-bold">Vacuna</th>
                        <th class="font-weight-bold" v-contexto:vacuna>Dosis</th>
                        <th class="font-weight-bold">Fecha</th>
                        <th class="font-weight-bold">Lote</th>
                        <th class="font-weight-bold">Fabricante</th>
                        <th class="font-weight-bold">Notas</th>
                        <th class="font-weight-bold text-center" style="width: 80px">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(data, index) in vaccines" :key="index">
                        <td class="font-weight-medium text-body-2">{{ data.vaccine_name }}</td>
                        <td class="text-body-2 text-medium-emphasis">{{ tr(data.dose_type) }}</td>
                        <td class="text-body-2 text-medium-emphasis">{{ formatDate(data.application_date) }}</td>
                        <td class="text-caption text-medium-emphasis">{{ data.lot_number || '-' }}</td>
                        <td class="text-caption text-medium-emphasis">{{ data.manufacturer || '-' }}</td>
                        <td class="text-caption text-medium-emphasis">{{ data.notes || '-' }}</td>
                        <td class="text-center">
                            <v-btn
                                icon="mdi-delete"
                                size="small"
                                variant="text"
                                color="error"
                                @click="removeVaccine(index)"
                            />
                        </td>
                    </tr>
                </tbody>
            </v-table>
        </div>

        <!-- Empty State -->
        <v-alert
            v-else
            type="info"
            variant="tonal"
            density="compact"
            class="mb-0 mt-0"
            icon="mdi-shield-outline"
        >
            No hay vacunas registradas en esta consulta. Completa el formulario arriba para agregar.
        </v-alert>

        <!-- Dialog: Add Custom Vaccine to Catalog -->
        <v-dialog v-model="showAddCustomDialog" max-width="500" persistent>
            <v-card>
                <v-card-title class="text-h6">
                    Agregar Vacuna al Catálogo
                </v-card-title>
                <v-card-subtitle class="pb-0">
                    Esta vacuna estará disponible para futuras consultas.
                </v-card-subtitle>
                <v-card-text>
                    <v-row dense>
                        <v-col cols="12">
                            <v-text-field
                                v-model="customVaccineForm.name"
                                label="Nombre de la Vacuna *"
                                placeholder="Ej: Vacuna Antirrábica Humana"
                                variant="outlined"
                                density="compact"
                                hide-details="auto"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="customVaccineForm.code"
                                label="Código"
                                placeholder="Ej: RAB-H"
                                variant="outlined"
                                density="compact"
                                hide-details="auto"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="customVaccineForm.manufacturer"
                                label="Fabricante"
                                placeholder="Ej: Sanofi Pasteur"
                                variant="outlined"
                                density="compact"
                                hide-details="auto"
                            />
                        </v-col>
                        <v-col cols="12">
                            <v-textarea
                                v-model="customVaccineForm.description"
                                label="Descripción (opcional)"
                                placeholder="Descripción breve de la vacuna..."
                                variant="outlined"
                                density="compact"
                                rows="2"
                                hide-details="auto"
                            />
                        </v-col>
                    </v-row>
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn
                        variant="text"
                        @click="showAddCustomDialog = false"
                    >
                        Cancelar
                    </v-btn>
                    <v-btn
                        color="primary"
                        variant="tonal"
                        :loading="savingCustom"
                        :disabled="!customVaccineForm.name.trim()"
                        @click="saveCustomVaccine"
                    >
                        Guardar en Catálogo
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

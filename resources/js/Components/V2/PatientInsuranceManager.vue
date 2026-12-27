<script setup>
import { ref } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    patientId: { type: Number, required: true },
    insurances: { type: Array, default: () => [] },
});

const showDialog = ref(false);
const editingInsurance = ref(null);

const insuranceCompanies = [
    { title: 'AXA Seguros', value: 'AXA' },
    { title: 'GNP Seguros', value: 'GNP' },
    { title: 'MetLife', value: 'METLIFE' },
    { title: 'Seguros Monterrey', value: 'MONTERREY' },
    { title: 'Qualitas', value: 'QUALITAS' },
    { title: 'Banorte Seguros', value: 'BANORTE' },
    { title: 'Seguros Inbursa', value: 'INBURSA' },
    { title: 'MAPFRE', value: 'MAPFRE' },
    { title: 'Zurich', value: 'ZURICH' },
    { title: 'Sura', value: 'SURA' },
    { title: 'Allianz', value: 'ALLIANZ' },
    { title: 'HDI Seguros', value: 'HDI' },
    { title: 'Chubb', value: 'CHUBB' },
    { title: 'AIG', value: 'AIG' },
    { title: tr('Otro'), value: 'OTRO' },
];

const headers = [
    { title: tr('Aseguradora'), key: 'insurance_company', sortable: true },
    { title: tr('P\u00f3liza'), key: 'policy_number' },
    { title: tr('Certificado'), key: 'certificate_number' },
    { title: tr('Plan'), key: 'plan_type' },
    { title: tr('Desde'), key: 'effective_date', sortable: true },
    { title: tr('Hasta'), key: 'expiration_date', sortable: true },
    { title: tr('Activo'), key: 'is_active', sortable: true, width: '80px' },
    { title: tr('Acciones'), key: 'actions', width: '120px', sortable: false },
];

const form = useForm({
    insurance_company: '',
    policy_number: '',
    certificate_number: '',
    plan_type: '',
    effective_date: null,
    expiration_date: null,
    is_active: true,
    notes: '',
});

function formatDateForInput(dateString) {
    if (!dateString) return '';
    const d = new Date(dateString);
    if (isNaN(d.getTime())) return '';
    return d.toISOString().slice(0, 10);
}

function openDialog(insurance = null) {
    if (insurance) {
        editingInsurance.value = insurance;
        form.insurance_company = insurance.insurance_company;
        form.policy_number = insurance.policy_number || '';
        form.certificate_number = insurance.certificate_number || '';
        form.plan_type = insurance.plan_type || '';
        form.effective_date = formatDateForInput(insurance.effective_date);
        form.expiration_date = formatDateForInput(insurance.expiration_date);
        form.is_active = insurance.is_active;
        form.notes = insurance.notes || '';
    } else {
        editingInsurance.value = null;
        form.reset();
        form.is_active = true;
    }
    showDialog.value = true;
}

function closeDialog() {
    showDialog.value = false;
    editingInsurance.value = null;
    form.reset();
}

function saveInsurance() {
    const url = editingInsurance.value
        ? route('clinical.patients.insurances.update', { patient: props.patientId, insurance: editingInsurance.value.id })
        : route('clinical.patients.insurances.store', props.patientId);

    const method = editingInsurance.value ? 'put' : 'post';

    form[method](url, {
        preserveScroll: true,
        onSuccess: () => closeDialog(),
    });
}

function deleteInsurance(insurance) {
    if (confirm(tr('\u00bfEst\u00e1 seguro de eliminar este seguro?'))) {
        router.delete(route('clinical.patients.insurances.destroy', {
            patient: props.patientId,
            insurance: insurance.id,
        }), { preserveScroll: true });
    }
}

function formatDate(dateString) {
    if (!dateString) return '-';
    return new Date(dateString).toLocaleDateString('es-MX');
}
</script>

<template>
    <div>
        <div class="d-flex justify-space-between align-center mb-4">
            <div>
                <div class="text-subtitle-1 font-weight-bold">Seguros M&eacute;dicos del Paciente</div>
                <div class="text-caption text-medium-emphasis">
                    Gestiona las p&oacute;lizas de seguro m&eacute;dico del paciente
                </div>
            </div>
            <v-btn color="success" variant="flat" prepend-icon="mdi-plus" @click="openDialog()">Agregar Seguro</v-btn>
        </div>

        <v-data-table
            :items="insurances"
            :headers="headers"
            :items-per-page="10"
            density="comfortable"
            hover
        >
            <template #item.insurance_company="{ item }">
                <span class="font-weight-bold">{{ item.insurance_company }}</span>
            </template>

            <template #item.effective_date="{ item }">
                {{ formatDate(item.effective_date) }}
            </template>

            <template #item.expiration_date="{ item }">
                {{ formatDate(item.expiration_date) }}
            </template>

            <template #item.is_active="{ item }">
                <v-icon :color="item.is_active ? 'success' : 'error'" size="small">
                    {{ item.is_active ? 'mdi-check-circle' : 'mdi-close-circle' }}
                </v-icon>
            </template>

            <template #item.actions="{ item }">
                <div class="d-flex ga-1">
                    <v-btn icon="mdi-pencil" variant="text" size="small" color="info" @click="openDialog(item)" />
                    <v-btn icon="mdi-delete" variant="text" size="small" color="error" @click="deleteInsurance(item)" />
                </div>
            </template>

            <template #no-data>
                <div class="text-center py-8">
                    <v-icon size="48" color="grey-lighten-1" class="mb-3">mdi-shield-outline</v-icon>
                    <p class="text-body-2 text-medium-emphasis">No hay seguros registrados.</p>
                    <p class="text-caption text-medium-emphasis mt-1">Haga clic en "Agregar Seguro" para comenzar.</p>
                </div>
            </template>
        </v-data-table>

        <!-- Dialog for Add/Edit -->
        <v-dialog v-model="showDialog" max-width="600" persistent>
            <v-card>
                <v-card-title>{{ editingInsurance ? 'Editar Seguro' : 'Agregar Seguro' }}</v-card-title>
                <v-card-text>
                    <div class="d-flex flex-column ga-4">
                        <v-autocomplete
                            v-model="form.insurance_company"
                            :items="insuranceCompanies"
                            label="Aseguradora *"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="Seleccione una aseguradora"
                            :error-messages="form.errors.insurance_company"
                        />

                        <v-row dense>
                            <v-col cols="6">
                                <v-text-field
                                    v-model="form.policy_number"
                                    label="N&uacute;mero de P&oacute;liza"
                                    variant="outlined"
                                    density="compact"
                                    hide-details="auto"
                                    placeholder="POL-123456"
                                    :error-messages="form.errors.policy_number"
                                />
                            </v-col>
                            <v-col cols="6">
                                <v-text-field
                                    v-model="form.certificate_number"
                                    label="N&uacute;mero de Certificado"
                                    variant="outlined"
                                    density="compact"
                                    hide-details="auto"
                                    placeholder="CERT-789012"
                                    :error-messages="form.errors.certificate_number"
                                />
                            </v-col>
                        </v-row>

                        <v-text-field
                            v-model="form.plan_type"
                            label="Tipo de Plan"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="B&aacute;sico, Plus, Premium, etc."
                        />

                        <v-row dense>
                            <v-col cols="6">
                                <v-text-field
                                    v-model="form.effective_date"
                                    label="Vigencia Desde"
                                    type="date"
                                    variant="outlined"
                                    density="compact"
                                    hide-details="auto"
                                />
                            </v-col>
                            <v-col cols="6">
                                <v-text-field
                                    v-model="form.expiration_date"
                                    label="Vigencia Hasta"
                                    type="date"
                                    variant="outlined"
                                    density="compact"
                                    hide-details="auto"
                                />
                            </v-col>
                        </v-row>

                        <v-checkbox
                            v-model="form.is_active"
                            label="Seguro Activo"
                            hide-details
                            density="compact"
                        />

                        <v-textarea
                            v-model="form.notes"
                            label="Notas"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            rows="3"
                            placeholder="Notas adicionales sobre la p&oacute;liza..."
                        />
                    </div>
                </v-card-text>
                <v-card-actions class="justify-end">
                    <v-btn variant="text" @click="closeDialog" :disabled="form.processing">Cancelar</v-btn>
                    <v-btn color="primary" variant="flat" prepend-icon="mdi-check" :loading="form.processing" @click="saveInsurance">Guardar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

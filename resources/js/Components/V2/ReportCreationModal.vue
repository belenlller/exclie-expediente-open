<script setup>
import { ref, computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    show: { type: Boolean, required: true },
    consultationId: { type: [Number, String], required: true },
    patientId: { type: [Number, String], required: true },
    consultation: { type: Object, default: () => ({}) },
    templates: { type: Array, default: () => [] },
});

const emit = defineEmits(['close']);

const selectedTemplate = ref(null);
const showForm = ref(false);

const form = useForm({
    template_id: null,
    policy_number: '',
    claim_id: '',
    accident_date: null,
    additional_observations: '',
});

function selectTemplate(template) {
    selectedTemplate.value = template;
    form.template_id = template.id;
    showForm.value = true;
}

function backToSelection() {
    showForm.value = false;
    selectedTemplate.value = null;
    form.reset();
}

function generateReport() {
    form.post(route('clinical.consultations.medical-reports.store', props.consultationId), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: (errors) => console.error('Error generating report:', errors),
    });
}

function closeModal() {
    showForm.value = false;
    selectedTemplate.value = null;
    form.reset();
    emit('close');
}

const patientName = computed(() => {
    const p = props.consultation?.patient;
    if (!p) return 'N/A';
    return `${p.first_name} ${p.paternal_last_name}${p.maternal_last_name ? ' ' + p.maternal_last_name : ''}`;
});

const patientAge = computed(() => {
    const p = props.consultation?.patient;
    if (!p || !p.birth_date) return 'N/A';
    const birthDate = new Date(p.birth_date);
    const today = new Date();
    return (today.getFullYear() - birthDate.getFullYear()) + tr(' a\u00f1os');
});

const diagnosisSummary = computed(() => {
    const diagnoses = props.consultation?.diagnoses || [];
    if (diagnoses.length === 0) return tr('Sin diagn\u00f3sticos');
    return diagnoses.map(d => d.code_system === 'custom' ? d.description : `${d.code} - ${d.description}`).join(', ');
});
</script>

<template>
    <v-dialog :model-value="show" max-width="700" persistent @update:model-value="(v) => { if (!v) closeModal(); }">
        <v-card>
            <v-card-title class="d-flex align-center ga-2">
                <v-icon color="purple">mdi-file-pdf-box</v-icon>
                {{ showForm ? 'Completar Datos del Informe' : 'Seleccionar Plantilla de Informe' }}
            </v-card-title>

            <v-card-text>
                <!-- Step 1: Template Selection -->
                <div v-if="!showForm">
                    <p class="text-body-2 text-medium-emphasis mb-4">
                        Selecciona una plantilla de informe para generar el documento para la aseguradora.
                    </p>

                    <div v-if="templates.length === 0" class="text-center py-8">
                        <v-icon size="48" color="amber" class="mb-3">mdi-alert-circle-outline</v-icon>
                        <p class="text-body-2 text-medium-emphasis">No hay plantillas de informe configuradas.</p>
                    </div>

                    <div v-else class="d-flex flex-column ga-3" style="max-height: 384px; overflow-y: auto;">
                        <v-card
                            v-for="template in templates"
                            :key="template.id"
                            :variant="selectedTemplate?.id === template.id ? 'tonal' : 'outlined'"
                            :color="selectedTemplate?.id === template.id ? 'purple' : undefined"
                            rounded="lg"
                            class="cursor-pointer"
                            @click="selectTemplate(template)"
                        >
                            <v-card-text>
                                <div class="d-flex align-start ga-4">
                                    <div style="width: 96px; height: 128px; flex-shrink: 0; border-radius: 8px; overflow: hidden; border: 1px solid rgba(0,0,0,.12);">
                                        <v-img
                                            v-if="template.background_image_path"
                                            :src="`/storage/${template.background_image_path}`"
                                            cover
                                            height="128"
                                        />
                                        <div v-else class="d-flex align-center justify-center h-100 text-caption text-medium-emphasis">
                                            Sin fondo
                                        </div>
                                    </div>

                                    <div class="flex-grow-1">
                                        <div class="d-flex align-center ga-2 mb-1">
                                            <span class="text-subtitle-2 font-weight-bold">{{ template.name }}</span>
                                            <v-chip v-if="template.is_active" color="success" size="x-small" variant="flat">Activa</v-chip>
                                        </div>
                                        <div class="text-caption text-medium-emphasis">
                                            {{ template.layout_data ? Object.keys(template.layout_data).length : 0 }} campos configurados
                                        </div>
                                        <div class="text-caption text-medium-emphasis">
                                            Creada: {{ new Date(template.created_at).toLocaleDateString('es-MX') }}
                                        </div>
                                    </div>

                                    <v-icon :color="selectedTemplate?.id === template.id ? 'purple' : 'grey-lighten-1'">
                                        {{ selectedTemplate?.id === template.id ? 'mdi-check-circle' : 'mdi-circle-outline' }}
                                    </v-icon>
                                </div>
                            </v-card-text>
                        </v-card>
                    </div>
                </div>

                <!-- Step 2: External Data Form -->
                <div v-else class="d-flex flex-column ga-4">
                    <v-btn variant="text" size="small" prepend-icon="mdi-arrow-left" class="align-self-start" @click="backToSelection">
                        Cambiar plantilla
                    </v-btn>

                    <v-alert color="purple" variant="tonal" density="compact">
                        <template #prepend><v-icon>mdi-file-pdf-box</v-icon></template>
                        Plantilla: {{ selectedTemplate.name }}
                    </v-alert>

                    <!-- Automatic Data Preview -->
                    <v-card variant="outlined" rounded="lg" class="pa-4">
                        <div class="text-subtitle-2 font-weight-bold mb-3 d-flex align-center ga-2">
                            <v-icon size="small" color="info">mdi-information</v-icon>
                            Datos Cl&iacute;nicos (Autom&aacute;ticos)
                        </div>
                        <div class="d-flex flex-column ga-2 text-body-2">
                            <div class="d-flex">
                                <span class="font-weight-medium text-medium-emphasis" style="width: 128px;">Paciente:</span>
                                <span>{{ patientName }}</span>
                            </div>
                            <div class="d-flex">
                                <span class="font-weight-medium text-medium-emphasis" style="width: 128px;">Edad:</span>
                                <span>{{ patientAge }}</span>
                            </div>
                            <div class="d-flex">
                                <span class="font-weight-medium text-medium-emphasis" style="width: 128px;">Diagn&oacute;stico:</span>
                                <span class="text-caption">{{ diagnosisSummary }}</span>
                            </div>
                        </div>
                    </v-card>

                    <!-- Manual Data -->
                    <div class="text-subtitle-2 font-weight-bold d-flex align-center ga-2">
                        <v-icon size="small" color="purple">mdi-pencil</v-icon>
                        Datos de la Aseguradora (Manuales)
                    </div>

                    <v-text-field
                        v-model="form.policy_number"
                        label="No. de P&oacute;liza / Siniestro"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        placeholder="Ej: POL-123456"
                        :error-messages="form.errors.policy_number"
                    />

                    <v-text-field
                        v-model="form.claim_id"
                        label="ID de Reclamaci&oacute;n"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        placeholder="Ej: CLAIM-789"
                        :error-messages="form.errors.claim_id"
                    />

                    <v-text-field
                        v-model="form.accident_date"
                        label="Fecha de Ocurrencia / Accidente"
                        type="date"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        :error-messages="form.errors.accident_date"
                    />

                    <v-textarea
                        v-model="form.additional_observations"
                        label="Observaciones Adicionales"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        rows="4"
                        placeholder="Informaci&oacute;n adicional para el informe..."
                        :error-messages="form.errors.additional_observations"
                    />
                </div>
            </v-card-text>

            <v-card-actions class="justify-end">
                <v-btn variant="text" :disabled="form.processing" @click="closeModal">Cancelar</v-btn>
                <v-btn
                    v-if="showForm"
                    color="success"
                    variant="flat"
                    prepend-icon="mdi-file-pdf-box"
                    :loading="form.processing"
                    @click="generateReport"
                >Generar e Imprimir</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

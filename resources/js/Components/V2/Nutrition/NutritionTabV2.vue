<script setup>
import { ref, onMounted } from 'vue';
import { useSnackbar } from '@/composables/useSnackbar';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import NutritionPlanCardV2 from './NutritionPlanCardV2.vue';
import TemplateSelectorV2 from './TemplateSelectorV2.vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    patientId: { type: Number, required: true },
    consultationId: { type: Number, default: null },
});

const snackbar = useSnackbar();
const confirmDialog = useConfirmDialog();

const loading = ref(false);
const plans = ref([]);
const showTemplateSelector = ref(false);
const creatingPlan = ref(false);
const generatingPdf = ref(null);

async function fetchPlans() {
    loading.value = true;
    try {
        const res = await window.axios.get('/nutrition/plans', {
            params: { patient_id: props.patientId },
        });
        plans.value = res.data.data || [];
    } catch (e) {
        console.error('Error loading nutrition plans:', e);
        snackbar.showError(tr('No se pudieron cargar los planes nutricionales.'));
    } finally {
        loading.value = false;
    }
}

async function handleTemplateSelected(template) {
    creatingPlan.value = true;
    try {
        const startDate = new Date();
        startDate.setHours(0, 0, 0, 0);

        await window.axios.post(`/nutrition/templates/${template.id}/instantiate`, {
            patient_id: props.patientId,
            start_date: startDate.toISOString().split('T')[0],
        });

        snackbar.showSuccess(tr`Plan "${template.name}" creado exitosamente`);
        showTemplateSelector.value = false;
        await fetchPlans();
    } catch (e) {
        console.error('Error instantiating template:', e);
        snackbar.showError(e.response?.data?.message || tr('No se pudo crear el plan'));
    } finally {
        creatingPlan.value = false;
    }
}

async function generatePlanPdf(planId) {
    generatingPdf.value = planId;
    try {
        const res = await window.axios.post(`/nutrition/plans/${planId}/generate-pdf`);
        snackbar.showSuccess(res.data.message || tr('PDF generado exitosamente con IA'));
        await fetchPlans();
    } catch (e) {
        console.error('Error generating PDF:', e);
        snackbar.showError(e.response?.data?.message || tr('No se pudo generar el PDF'));
    } finally {
        generatingPdf.value = null;
    }
}

function viewPlanPdf(planId) {
    window.open(`/nutrition/plans/${planId}/pdf`, '_blank');
}

async function deletePlan(planId) {
    const ok = await confirmDialog.confirmDelete(tr('este plan nutricional'));
    if (!ok) return;

    try {
        await window.axios.delete(`/nutrition/plans/${planId}`);
        snackbar.showSuccess(tr('Plan nutricional eliminado'));
        await fetchPlans();
    } catch (e) {
        snackbar.showError(tr('No se pudo eliminar el plan'));
    }
}

onMounted(() => {
    if (props.patientId) {
        fetchPlans();
    }
});
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Header -->
        <div class="d-flex align-center justify-space-between">
            <div>
                <p class="text-subtitle-1 font-weight-bold ma-0">Planes Nutricionales</p>
                <p class="text-caption text-medium-emphasis ma-0">
                    Crea planes instantaneos desde templates o revisa planes existentes
                </p>
            </div>
            <v-btn
                variant="flat"
                color="success"
                prepend-icon="mdi-lightning-bolt"
                size="small"
                @click="showTemplateSelector = true"
            >Crear desde Template</v-btn>
        </div>

        <!-- Loading State -->
        <div v-if="loading">
            <v-skeleton-loader type="card" class="mb-3" />
            <v-skeleton-loader type="card" />
        </div>

        <!-- Empty State -->
        <v-card v-else-if="plans.length === 0" variant="outlined" rounded="xl" class="text-center pa-8">
            <v-icon size="64" color="grey-lighten-1" class="mb-4">mdi-food-apple-outline</v-icon>
            <p class="text-subtitle-1 font-weight-medium mb-1">No hay planes nutricionales</p>
            <p class="text-body-2 text-medium-emphasis mb-4">
                Crea un plan instantaneo desde un template en 1 segundo
            </p>
            <v-btn
                variant="flat"
                color="primary"
                prepend-icon="mdi-plus"
                @click="showTemplateSelector = true"
            >Crear Primer Plan</v-btn>
        </v-card>

        <!-- Plans List -->
        <template v-else>
            <NutritionPlanCardV2
                v-for="plan in plans"
                :key="plan.id"
                :plan="plan"
                :generating="generatingPdf === plan.id"
                @generate-pdf="generatePlanPdf"
                @view-pdf="viewPlanPdf"
                @delete="deletePlan"
            />
        </template>

        <!-- Template Selector Modal -->
        <TemplateSelectorV2
            v-model:visible="showTemplateSelector"
            :loading="creatingPlan"
            @template-selected="handleTemplateSelected"
        />
    </div>
</template>

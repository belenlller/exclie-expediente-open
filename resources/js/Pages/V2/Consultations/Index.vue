<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DeleteConsultationDialog from '@/Components/V2/DeleteConsultationDialog.vue';
import { useServerSearch } from '@/composables/useServerSearch';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();


const props = defineProps({
    consultations: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
});

const page = usePage();
const isSuperAdmin = computed(() => {
    const roles = page.props?.auth?.user?.roles || [];
    return Array.isArray(roles) && roles.includes('Super Admin');
});

// Orden por columna en el servidor; se conserva al buscar y al cambiar de página.
const sortBy = ref(props.filters?.sort ? [{ key: props.filters.sort, order: props.filters.direction === 'asc' ? 'asc' : 'desc' }] : []);

// La búsqueda va al servidor (paciente, médico, diagnóstico o motivo), con la paginación.
const { search, loading: searching, goToPage } = useServerSearch({
    routeName: 'v2.consultations.index',
    initial: props.filters?.search || '',
    only: ['consultations', 'filters'],
    extra: () => (sortBy.value[0] ? { sort: sortBy.value[0].key, direction: sortBy.value[0].order } : {}),
});

function onSortChange(value) {
    sortBy.value = Array.isArray(value) ? value.slice(0, 1) : [];
    goToPage(1);
}
const hasSearch = computed(() => Boolean(props.filters?.search));
const form = useForm({});

const confirmDialogOpen = ref(false);
const confirmDialogMessage = ref('');
const confirmDialogAccept = ref(null);

function showConfirm({ message, accept }) {
    confirmDialogMessage.value = message;
    confirmDialogAccept.value = accept;
    confirmDialogOpen.value = true;
}

function acceptConfirm() {
    if (confirmDialogAccept.value) confirmDialogAccept.value();
    confirmDialogOpen.value = false;
}

// Format date helper
function formatDate(dateString) {
    if (!dateString) return 'N/A';
    const date = new Date(dateString);
    const months = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    const day = date.getDate();
    const month = months[date.getMonth()];
    const year = date.getFullYear();
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');
    return `${day} ${month} ${year}, ${hours}:${minutes}`;
}

// Get patient name with null safety
function getPatientName(consultation) {
    if (!consultation.patient) return tr('Paciente eliminado');
    const p = consultation.patient;
    return `${p.first_name} ${p.paternal_last_name} ${p.maternal_last_name || ''}`.trim();
}

// Get doctor name with null safety — fallback to createdByUser
function getDoctorName(consultation) {
    if (consultation.doctor) {
        const d = consultation.doctor;
        return `${d.first_name} ${d.paternal_last_name} ${d.maternal_last_name || ''}`.trim();
    }
    if (consultation.created_by_user) {
        return consultation.created_by_user.name;
    }
    return tr('Médico no asignado');
}

// Get primary diagnosis (unified Gen 3)
function getPrimaryDiagnosis(consultation) {
    if (!consultation.diagnoses?.length) return '—';

    const primary = consultation.diagnoses.find(d => d.is_primary);
    const diag = primary || consultation.diagnoses[0];

    return diag.code_system === 'custom'
        ? diag.description
        : `${diag.code} - ${diag.description}`;
}

// Get vital signs summary
function getVitalSigns(consultation) {
    const parts = [];

    if (consultation.bp_systolic && consultation.bp_diastolic) {
        parts.push(`${consultation.bp_systolic}/${consultation.bp_diastolic}`);
    }

    if (consultation.temperature_c) {
        parts.push(`${consultation.temperature_c}°C`);
    }

    return parts.length > 0 ? parts.join(' | ') : '—';
}

const rows = computed(() => props.consultations.data || []);

// Las mismas columnas que antes se podían ordenar; ahora el orden lo hace el servidor.
const headers = [
    { title: tr('Fecha'), key: 'consulted_at', width: '12rem' },
    { title: tr('Paciente'), key: 'patient', width: '15rem' },
    { title: tr('Médico'), key: 'doctor', width: '15rem' },
    { title: tr('Diagnóstico Principal'), key: 'diagnosis' },
    { title: tr('Signos'), key: 'vitals', width: '10rem' },
    { title: tr('Acciones'), key: 'actions', width: '12rem', sortable: false },
];

function goToCreate() {
    router.visit(route('v2.consultations.create'));
}

function goToEdit(consultation) {
    router.visit(route('v2.consultations.edit', consultation.id));
}

// Eliminar exige motivo (NOM-004)
const deleteTarget = ref(null);
const deleteDialogOpen = ref(false);
const deleteForm = useForm({ deleted_reason: '' });

function destroyRow(consultation) {
    if (!isSuperAdmin.value) return;
    deleteTarget.value = consultation;
    deleteForm.clearErrors();
    deleteDialogOpen.value = true;
}

function confirmDelete(reason) {
    if (!deleteTarget.value) return;
    deleteForm.deleted_reason = reason;
    deleteForm.delete(route('v2.consultations.destroy', deleteTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => { deleteDialogOpen.value = false; },
    });
}
</script>

<template>
    <Head title="Consultas Médicas" />

    <LayoutV2 title="Consultas Médicas">
        <template #breadcrumbs>
            <span v-contexto:navegacion>Inicio</span>
            <span style="margin: 0 6px; opacity: 0.5;">/</span>
            <span style="font-weight: 500;">Consultas</span>
        </template>

        <div class="v2-consultations">
            <!-- Header -->
            <div class="v2-consultations__header">
                <div>
                    <p class="v2-consultations__subtitle">Historial completo de consultas registradas.</p>
                </div>
                <v-btn variant="flat" color="primary" prepend-icon="mdi-plus" @click="goToCreate">Nueva Consulta</v-btn>
            </div>

            <!-- Search + Table Card -->
            <v-card variant="flat">
                <form
                    class="v2-consultations__toolbar"
                    toolname="searchConsultationsForm"
                    tooldescription="Search medical consultations by patient, diagnosis, or keyword"
                    toolautosubmit="true"
                    @submit.prevent
                >
                    <v-text-field v-model="search" name="search" label="Buscar consulta..." prepend-inner-icon="mdi-magnify" variant="outlined" density="compact" hide-details clearable :loading="searching" class="v2-consultations__search" />
                </form>

                <!-- Sin resultados de búsqueda -->
                <div v-if="rows.length === 0 && hasSearch" class="v2-consultations__empty">
                    <v-icon size="48" color="medium-emphasis">mdi-magnify-close</v-icon>
                    <p class="v2-consultations__empty-title">Sin resultados</p>
                    <p class="v2-consultations__empty-desc">Ninguna consulta coincide con «{{ filters.search }}».</p>
                    <v-btn variant="tonal" prepend-icon="mdi-close" @click="search = ''">Limpiar búsqueda</v-btn>
                </div>

                <!-- Empty State -->
                <div v-else-if="rows.length === 0" class="v2-consultations__empty">
                    <v-icon size="48" color="medium-emphasis">mdi-inbox</v-icon>
                    <p class="v2-consultations__empty-title">No hay consultas</p>
                    <p class="v2-consultations__empty-desc">Crea una nueva consulta para comenzar.</p>
                    <v-btn variant="tonal" prepend-icon="mdi-plus" @click="goToCreate">Nueva Consulta</v-btn>
                </div>

                <!-- Data Table (paginada en el servidor) -->
                <v-data-table-server
                    v-else
                    :items="rows"
                    :headers="headers"
                    :items-length="consultations.total"
                    :items-per-page="consultations.per_page"
                    :items-per-page-options="[consultations.per_page]"
                    :page="consultations.current_page"
                    :sort-by="sortBy"
                    :loading="searching"
                    hover
                    density="comfortable"
                    @update:page="goToPage"
                    @update:sort-by="onSortChange"
                >
                    <template #item.consulted_at="{ item }">
                        <span class="v2-cell-date">{{ formatDate(item.consulted_at) }}</span>
                    </template>
                    <template #item.patient="{ item }">
                        <div>
                            <span class="v2-cell-primary">{{ getPatientName(item) }}</span>
                            <span v-if="item.patient" class="v2-cell-secondary">
                                {{ item.patient.sex === 'M' ? 'Masculino' : 'Femenino' }}
                            </span>
                        </div>
                    </template>
                    <template #item.doctor="{ item }">
                        <span class="v2-cell-primary">{{ getDoctorName(item) }}</span>
                    </template>
                    <template #item.diagnosis="{ item }">
                        <v-chip v-if="getPrimaryDiagnosis(item) !== '—'" variant="outlined" size="small">{{ getPrimaryDiagnosis(item) }}</v-chip>
                        <span v-else class="v2-cell-muted">—</span>
                    </template>
                    <template #item.vitals="{ item }">
                        <span class="v2-cell-secondary">{{ getVitalSigns(item) }}</span>
                    </template>
                    <template #item.actions="{ item }">
                        <div class="v2-actions">
                            <v-btn v-if="item.can_edit" variant="text" size="small" prepend-icon="mdi-pencil" @click="goToEdit(item)">Editar</v-btn>
                            <v-btn v-if="isSuperAdmin" variant="text" size="small" color="error" prepend-icon="mdi-delete" @click="destroyRow(item)">Eliminar</v-btn>
                        </div>
                    </template>
                    <template #no-data>
                        <div class="v2-consultations__empty">
                            <p>No se encontraron resultados</p>
                        </div>
                    </template>
                </v-data-table-server>

                <!-- Pagination info -->
                <div v-if="consultations.total > 0" class="v2-consultations__pag-info">
                    Mostrando {{ consultations.from }} a {{ consultations.to }} de {{ consultations.total }} consultas
                </div>
            </v-card>

            <DeleteConsultationDialog
                v-model="deleteDialogOpen"
                :description="deleteTarget ? `Consulta del ${formatDate(deleteTarget.consulted_at)}` : ''"
                :loading="deleteForm.processing"
                :error="deleteForm.errors.deleted_reason"
                @confirm="confirmDelete"
            />

            <v-dialog v-model="confirmDialogOpen" max-width="450">
                <v-card>
                    <v-card-title>Confirmar</v-card-title>
                    <v-card-text>{{ confirmDialogMessage }}</v-card-text>
                    <v-card-actions class="justify-end">
                        <v-btn variant="text" @click="confirmDialogOpen = false">Cancelar</v-btn>
                        <v-btn color="error" variant="flat" @click="acceptConfirm">Confirmar</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>
        </div>
    </LayoutV2>
</template>

<style scoped>
.v2-consultations {
    /* Ancho común de las vistas (exclie-tema.css). */
    max-width: var(--exclie-ancho-vista);
    margin-inline: auto;
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.v2-consultations__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}

.v2-consultations__subtitle {
    font-size: 14px;
    color: rgb(var(--v-theme-on-surface-variant));
    margin: 0;
}

.v2-consultations__toolbar {
    padding: 16px 16px 0;
}

.v2-consultations__search {
    max-width: 400px;
}

/* ── Empty state ── */
.v2-consultations__empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 48px 16px;
    text-align: center;
}

.v2-consultations__empty-icon {
    font-size: 48px;
    color: rgb(var(--v-theme-outline));
    opacity: 0.5;
}

.v2-consultations__empty-title {
    font-size: 16px;
    font-weight: 500;
    color: rgb(var(--v-theme-on-surface));
    margin: 8px 0 0;
}

.v2-consultations__empty-desc {
    font-size: 14px;
    color: rgb(var(--v-theme-on-surface-variant));
    margin: 0 0 12px;
}

/* ── Cell styles ── */
.v2-cell-date {
    font-size: 13px;
    font-weight: 500;
    color: rgb(var(--v-theme-on-surface));
    font-variant-numeric: tabular-nums;
}

.v2-cell-primary {
    display: block;
    font-size: 14px;
    font-weight: 500;
    color: rgb(var(--v-theme-on-surface));
}

.v2-cell-secondary {
    display: block;
    font-size: 12px;
    color: rgb(var(--v-theme-on-surface-variant));
}

.v2-cell-muted {
    color: rgb(var(--v-theme-outline));
}

/* ── Actions ── */
.v2-actions {
    display: flex;
    gap: 4px;
}

/* ── Pagination info ── */
.v2-consultations__pag-info {
    padding: 12px 16px;
    font-size: 12px;
    color: rgb(var(--v-theme-on-surface-variant));
    border-top: 1px solid rgb(var(--v-theme-outline-variant));
}
</style>

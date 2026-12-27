<script setup>
import { ref, computed, reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { useSnackbar } from '@/composables/useSnackbar';
import axios from 'axios';
import { matchesSearch } from '@/Utils/searchText';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    template: { type: Object, required: true },
    fieldMaps: { type: Array, default: () => [] },
    transforms: { type: Array, default: () => [] },
    clinicalFields: { type: Array, default: () => [] },
});

const snackbar = useSnackbar();

const rows = reactive(props.fieldMaps.map(fm => ({ ...fm })));
const savingId = ref(null);
const autoMapping = ref(false);

const search = ref('');
const filter = ref('all');
const pageFilter = ref(null);
const currentPdfPage = ref(1);
const zoom = ref(100);
const iframeRef = ref(null);

const stats = computed(() => {
    const total = rows.length;
    const mapped = rows.filter(r => r.clinical_field).length;
    const verified = rows.filter(r => r.is_verified).length;
    return { total, mapped, verified };
});

const availablePages = computed(() => {
    const pages = new Set(rows.map(r => r.page).filter(p => p != null));
    return Array.from(pages).sort((a, b) => a - b);
});

const filteredRows = computed(() => {
    let result = rows;
    if (filter.value === 'unmapped') {
        result = result.filter(r => !r.clinical_field);
    } else if (filter.value === 'verified') {
        result = result.filter(r => r.is_verified);
    }
    if (pageFilter.value != null) {
        result = result.filter(r => r.page === pageFilter.value);
    }
    if (search.value) {
        // Sin distinguir acentos ni mayúsculas.
        result = result.filter(r => matchesSearch(search.value, r.pdf_field_name, r.tooltip, r.clinical_field));
    }
    return result;
});

const pdfBaseUrl = computed(() =>
    route('v2.admin.insurance-templates.pdf', { template: props.template.id }),
);

const pdfUrl = computed(() => {
    const params = `#page=${currentPdfPage.value}&zoom=${zoom.value}&toolbar=0&navpanes=0`;
    return pdfBaseUrl.value + params;
});

const headers = [
    { title: tr('Campo PDF'), key: 'pdf_field_name', sortable: true, width: '240px', minWidth: '240px' },
    { title: tr('Pág.'), key: 'page', sortable: true, align: 'center', width: '70px' },
    { title: tr('Concepto Clínico'), key: 'clinical_field', sortable: false, width: '320px', minWidth: '280px' },
    { title: tr('Formato'), key: 'format_rule', sortable: false, width: '160px', minWidth: '140px' },
    { title: tr('Transform'), key: 'transform', sortable: false, width: '200px', minWidth: '180px' },
    { title: tr('Verif.'), key: 'is_verified', sortable: true, align: 'center', width: '80px' },
    { title: '', key: 'actions', sortable: false, align: 'center', width: '70px' },
];

// Mapeo de categorías y etiquetas en español
const categoryConfig = [
    { prefix: 'patient.', label: tr('Paciente') },
    { prefix: 'doctor.', label: tr('Médico') },
    { prefix: 'consultation.', label: tr('Consulta') },
    { prefix: 'vitals.', label: tr('Signos vitales') },
    { prefix: 'insurance.', label: tr('Seguro') },
    { prefix: 'history.', label: tr('Antecedentes') },
    { prefix: 'hospital.', label: tr('Hospital') },
    { prefix: 'other.', label: tr('Otros') },
];

const fieldLabelsEs = {
    'patient.full_name': tr('Nombre completo'),
    'patient.first_name': tr('Nombre(s)'),
    'patient.last_name': tr('Apellidos'),
    'patient.paternal_last_name': tr('Apellido paterno'),
    'patient.maternal_last_name': tr('Apellido materno'),
    'patient.birth_date': tr('Fecha de nacimiento'),
    'patient.age': tr('Edad'),
    'patient.sex': tr('Sexo'),
    'patient.curp': tr('CURP'),
    'patient.phone': tr('Teléfono'),
    'patient.email': tr('Correo'),
    'patient.address': tr('Dirección'),
    'patient.blood_type': tr('Tipo de sangre'),
    'doctor.full_name': tr('Nombre completo'),
    'doctor.specialty': tr('Especialidad'),
    'doctor.license': tr('Cédula profesional'),
    'doctor.phone': tr('Teléfono'),
    'doctor.email': tr('Correo'),
    'doctor.address': tr('Dirección'),
    'doctor.rfc': tr('RFC'),
    'consultation.date': tr('Fecha de consulta'),
    'consultation.chief_complaint': tr('Motivo de consulta'),
    'consultation.symptoms': tr('Síntomas'),
    'consultation.physical_exam': tr('Exploración física'),
    'consultation.diagnosis_code': tr('Código diagnóstico (CIE)'),
    'consultation.diagnosis_description': tr('Diagnóstico (descripción)'),
    'consultation.treatment': tr('Tratamiento'),
    'consultation.prognosis': tr('Pronóstico'),
    'consultation.notes': tr('Notas'),
    'vitals.weight': tr('Peso'),
    'vitals.height': tr('Estatura'),
    'vitals.bmi': tr('IMC'),
    'vitals.blood_pressure': tr('Presión arterial'),
    'vitals.heart_rate': tr('Frecuencia cardiaca'),
    'vitals.respiratory_rate': tr('Frecuencia respiratoria'),
    'vitals.temperature': tr('Temperatura'),
    'vitals.spo2': tr('SpO₂'),
    'vitals.glucose': tr('Glucosa'),
    'insurance.policy_number': tr('Número de póliza'),
    'insurance.certificate': tr('Certificado'),
    'insurance.company': tr('Compañía'),
    'history.pathological': tr('Patológicos'),
    'history.non_pathological': tr('No patológicos'),
    'history.hereditary': tr('Heredofamiliares'),
    'history.allergies': tr('Alergias'),
    'history.medications': tr('Medicamentos actuales'),
    'history.surgical': tr('Quirúrgicos'),
    'history.obstetric': tr('Gineco-obstétricos'),
    'hospital.name': tr('Nombre del hospital'),
    'hospital.admission_date': tr('Fecha de ingreso'),
    'hospital.discharge_date': tr('Fecha de egreso'),
    'hospital.stay_type': tr('Tipo de estancia'),
    'other.date_today': tr('Fecha de hoy'),
    'other.signature_doctor': tr('Firma del médico'),
    'other.signature_patient': tr('Firma del paciente'),
    'other.observations': tr('Observaciones'),
};

function prettifySuffix(suffix) {
    return suffix
        .replace(/_/g, ' ')
        .replace(/\b\w/g, c => c.toUpperCase());
}

function labelFor(field) {
    if (field === '_skip') return tr('No mapear (omitir)');
    if (fieldLabelsEs[field]) return fieldLabelsEs[field];
    const dot = field.indexOf('.');
    if (dot === -1) return field;
    return prettifySuffix(field.slice(dot + 1));
}

function categoryLabel(field) {
    const cat = categoryConfig.find(c => field.startsWith(c.prefix));
    return cat ? cat.label : tr('Otros');
}

// Items agrupados para v-autocomplete
const clinicalFieldItems = computed(() => {
    const items = [];
    for (const cat of categoryConfig) {
        const fields = props.clinicalFields.filter(f => f.startsWith(cat.prefix));
        if (fields.length === 0) continue;
        items.push({ type: 'subheader', title: cat.label });
        for (const f of fields) {
            items.push({
                title: `${cat.label}: ${labelFor(f)}`,
                value: f,
            });
        }
    }
    // _skip y otros sin categoría
    const uncategorized = props.clinicalFields.filter(
        f => !categoryConfig.some(c => f.startsWith(c.prefix)),
    );
    if (uncategorized.length > 0) {
        items.push({ type: 'subheader', title: tr('Acciones') });
        for (const f of uncategorized) {
            items.push({ title: labelFor(f), value: f });
        }
    }
    return items;
});

function methodColor(method) {
    if (method === 'pypdf') return 'primary';
    if (method === 'browsershot') return 'warning';
    return 'grey';
}

const pageColors = ['teal', 'amber', 'purple', 'indigo', 'pink', 'green'];
function pageColor(page) {
    if (!page) return 'grey';
    return pageColors[(page - 1) % pageColors.length];
}

function rowClass(row) {
    if (row.clinical_field === '_skip') return 'row-skip';
    if (!row.clinical_field || row.clinical_field === '_unknown') return 'row-unmapped';
    if (row.is_verified) return 'row-verified';
    return '';
}

function goToPdfPage(page) {
    if (!page) return;
    currentPdfPage.value = page;
}

function zoomIn() {
    zoom.value = Math.min(zoom.value + 25, 300);
}

function zoomOut() {
    zoom.value = Math.max(zoom.value - 25, 50);
}

function resetPdfView() {
    currentPdfPage.value = 1;
    zoom.value = 100;
    pageFilter.value = null;
}

async function saveRow(row) {
    savingId.value = row.id;
    try {
        await axios.put(
            route('v2.admin.insurance-templates.update-field', row.id),
            {
                clinical_field: row.clinical_field,
                format_rule: row.format_rule,
                transform: row.transform,
                is_verified: row.is_verified,
            },
        );
        snackbar.success(tr('Campo guardado'));
    } catch (e) {
        const msg = e?.response?.data?.message || tr('Error al guardar el campo');
        snackbar.error(msg);
    } finally {
        savingId.value = null;
    }
}

async function autoMap() {
    autoMapping.value = true;
    try {
        await axios.post(route('v2.admin.insurance-templates.auto-map', props.template.id));
        snackbar.success(tr('Auto-mapeo completado. Recargando...'));
        router.reload({ only: ['fieldMaps'] });
    } catch (e) {
        snackbar.error(tr('Error en el auto-mapeo con IA'));
    } finally {
        autoMapping.value = false;
    }
}
</script>

<template>
    <Head :title="template.name" />

    <LayoutV2>
        <template #title>{{ template.name }}</template>

        <!-- Breadcrumb -->
        <div class="mb-4">
            <Link
                :href="route('v2.admin.insurance-templates.index')"
                class="text-primary text-decoration-none d-inline-flex align-center"
            >
                <v-icon size="small" class="me-1">mdi-arrow-left</v-icon>
                Volver a Templates
            </Link>
        </div>

        <!-- Header Card -->
        <v-card class="pa-4 mb-4" variant="flat">
            <div class="d-flex align-center justify-space-between flex-wrap ga-4">
                <div>
                    <div class="d-flex align-center ga-2 mb-1 flex-wrap">
                        <h2 class="text-h5 font-weight-bold">{{ template.name }}</h2>
                        <v-chip size="small" :color="methodColor(template.render_method)" variant="tonal">
                            {{ template.render_method }}
                        </v-chip>
                        <v-chip
                            v-if="template.is_active"
                            size="small"
                            color="success"
                            variant="tonal"
                            prepend-icon="mdi-check-circle"
                        >
                            Activa
                        </v-chip>
                        <v-chip v-else size="small" color="grey" variant="tonal">
                            Inactiva
                        </v-chip>
                    </div>
                    <p class="text-body-2 text-medium-emphasis mb-0">
                        {{ template.pdf_filename }} · {{ stats.total }} campos · {{ stats.mapped }} mapeados · {{ stats.verified }} verificados
                    </p>
                </div>

                <div class="d-flex ga-2 flex-wrap">
                    <v-btn
                        color="primary"
                        variant="tonal"
                        prepend-icon="mdi-auto-fix"
                        :loading="autoMapping"
                        @click="autoMap"
                    >
                        Auto-mapear con IA
                    </v-btn>
                    <v-btn variant="tonal" prepend-icon="mdi-eye" disabled>
                        Preview
                        <v-tooltip activator="parent" location="top">Próximamente</v-tooltip>
                    </v-btn>
                </div>
            </div>
        </v-card>

        <!-- Split View: PDF | Tabla -->
        <div class="split-view">
            <!-- Panel izquierdo: PDF -->
            <div class="pdf-panel">
                <div class="pdf-toolbar">
                    <div class="d-flex align-center ga-2">
                        <v-icon size="small" color="primary">mdi-file-pdf-box</v-icon>
                        <span class="text-subtitle-2">Vista del PDF</span>
                        <v-chip size="x-small" variant="tonal" :color="pageColor(currentPdfPage)">
                            Página {{ currentPdfPage }}
                        </v-chip>
                    </div>
                    <div class="d-flex align-center ga-1">
                        <v-btn
                            icon="mdi-refresh"
                            size="x-small"
                            variant="text"
                            @click="resetPdfView"
                        >
                            <v-icon>mdi-refresh</v-icon>
                            <v-tooltip activator="parent" location="top">Resetear vista</v-tooltip>
                        </v-btn>
                        <v-divider vertical class="mx-1" />
                        <v-btn icon="mdi-minus" size="x-small" variant="text" @click="zoomOut" />
                        <span class="text-caption" style="min-width: 40px; text-align: center;">{{ zoom }}%</span>
                        <v-btn icon="mdi-plus" size="x-small" variant="text" @click="zoomIn" />
                        <v-divider vertical class="mx-1" />
                        <v-btn
                            :href="pdfBaseUrl"
                            target="_blank"
                            icon="mdi-open-in-new"
                            size="x-small"
                            variant="text"
                        >
                            <v-icon>mdi-open-in-new</v-icon>
                            <v-tooltip activator="parent" location="top">Abrir en nueva pestaña</v-tooltip>
                        </v-btn>
                    </div>
                </div>
                <iframe
                    ref="iframeRef"
                    :src="pdfUrl"
                    class="pdf-iframe"
                    :key="pdfUrl"
                />
            </div>

            <!-- Panel derecho: tabla de campos -->
            <div class="table-panel">
                <!-- Filtros -->
                <v-card class="pa-4 mb-6 filter-card" variant="tonal" color="surface-variant">
                    <div class="d-flex align-center flex-wrap ga-3">
                        <v-text-field
                            v-model="search"
                            prepend-inner-icon="mdi-magnify"
                            placeholder="Buscar campo..."
                            variant="outlined"
                            density="compact"
                            hide-details
                            rounded
                            style="min-width: 220px; max-width: 280px; flex: 1;"
                        />

                        <v-select
                            v-model="pageFilter"
                            :items="[{ title: tr('Todas las páginas'), value: null }, ...availablePages.map(p => ({ title: tr`Página ${p}`, value: p }))]"
                            density="compact"
                            variant="outlined"
                            hide-details
                            style="max-width: 170px;"
                            @update:model-value="(v) => v && goToPdfPage(v)"
                        />

                        <v-btn-toggle
                            v-model="filter"
                            color="primary"
                            density="compact"
                            mandatory
                            variant="tonal"
                            divided
                            rounded="lg"
                        >
                            <v-btn value="all" size="small" variant="tonal">Todos</v-btn>
                            <v-btn value="unmapped" size="small" variant="tonal">Sin mapear</v-btn>
                            <v-btn value="verified" size="small" variant="tonal">Verif.</v-btn>
                        </v-btn-toggle>

                        <v-spacer />

                        <div class="text-caption text-medium-emphasis">
                            {{ filteredRows.length }} / {{ rows.length }}
                        </div>
                    </div>
                </v-card>

                <!-- Tabla editable -->
                <v-card variant="outlined" class="table-card">
                    <v-data-table
                        :headers="headers"
                        :items="filteredRows"
                        items-per-page="25"
                        :items-per-page-options="[25, 50, 100, -1]"
                        no-data-text="No hay campos que coincidan con los filtros"
                        density="compact"
                        class="mapping-table"
                        :row-props="(row) => ({ class: rowClass(row.item) })"
                    >
                        <template #item.pdf_field_name="{ item }">
                            <div class="py-1">
                                <div class="text-body-2 font-weight-medium">{{ item.pdf_field_name }}</div>
                                <div
                                    v-if="item.tooltip"
                                    class="text-caption text-medium-emphasis tooltip-line"
                                    :title="item.tooltip"
                                >
                                    {{ item.tooltip }}
                                </div>
                            </div>
                        </template>

                        <template #item.page="{ item }">
                            <v-chip
                                v-if="item.page"
                                :color="pageColor(item.page)"
                                size="x-small"
                                :variant="currentPdfPage === item.page ? 'flat' : 'tonal'"
                                class="cursor-pointer"
                                @click="goToPdfPage(item.page)"
                            >
                                p {{ item.page }}
                            </v-chip>
                            <span v-else class="text-caption text-medium-emphasis">—</span>
                        </template>

                        <template #item.clinical_field="{ item }">
                            <v-autocomplete
                                v-model="item.clinical_field"
                                :items="clinicalFieldItems"
                                density="compact"
                                variant="outlined"
                                hide-details
                                clearable
                                placeholder="Seleccionar..."
                                menu-icon="mdi-chevron-down"
                            />
                        </template>

                        <template #item.format_rule="{ item }">
                            <v-text-field
                                v-model="item.format_rule"
                                density="compact"
                                variant="outlined"
                                hide-details
                                placeholder="dd/mm/yyyy"
                            />
                        </template>

                        <template #item.transform="{ item }">
                            <v-select
                                v-model="item.transform"
                                :items="transforms"
                                item-title="name"
                                item-value="name"
                                density="compact"
                                variant="outlined"
                                hide-details
                                clearable
                                placeholder="Sin transform"
                            />
                        </template>

                        <template #item.is_verified="{ item }">
                            <v-checkbox
                                v-model="item.is_verified"
                                color="success"
                                density="compact"
                                hide-details
                            />
                        </template>

                        <template #item.actions="{ item }">
                            <v-btn
                                variant="text"
                                size="small"
                                color="primary"
                                :loading="savingId === item.id"
                                @click="saveRow(item)"
                            >
                                <v-icon>mdi-content-save</v-icon>
                                <v-tooltip activator="parent" location="top">Guardar</v-tooltip>
                            </v-btn>
                        </template>
                    </v-data-table>
                </v-card>
            </div>
        </div>
    </LayoutV2>
</template>

<style scoped>
.split-view {
    display: flex;
    gap: 16px;
    height: calc(100vh - 280px);
    min-height: 600px;
}

.pdf-panel {
    flex: 0 0 45%;
    min-width: 360px;
    border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    border-radius: 12px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    background: rgb(var(--v-theme-surface));
}

.pdf-toolbar {
    padding: 8px 12px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    background: rgb(var(--v-theme-surface-variant));
}

.pdf-iframe {
    flex: 1;
    width: 100%;
    border: none;
    background: #525659;
}

.table-panel {
    flex: 1;
    min-width: 0;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
}

/* Pantallas medianas: PDF más chico, tabla más grande */
@media (max-width: 1399px) {
    .pdf-panel {
        flex: 0 0 35%;
    }
}

/* Pantallas pequeñas: apilar verticalmente */
@media (max-width: 1099px) {
    .split-view {
        flex-direction: column;
        height: auto;
    }

    .pdf-panel {
        flex: 0 0 auto;
        height: 400px;
        min-width: unset;
    }

    .table-panel {
        min-width: unset;
    }
}

/* Tabla con scroll horizontal si no cabe */
.mapping-table :deep(.v-table__wrapper) {
    overflow-x: auto;
}

.mapping-table :deep(td) {
    padding: 6px 10px !important;
}

.mapping-table :deep(th) {
    padding: 10px !important;
    white-space: nowrap;
}

.mapping-table :deep(.v-field__input) {
    min-height: 36px;
    padding-top: 4px;
    padding-bottom: 4px;
}

.filter-card {
    border-radius: 12px;
}

.table-card {
    border-radius: 12px;
    overflow: hidden;
}

.table-card :deep(thead) {
    background: rgba(var(--v-theme-primary), 0.06);
}

.table-card :deep(thead th) {
    font-weight: 600 !important;
    border-bottom: 2px solid rgba(var(--v-theme-primary), 0.2) !important;
}

.tooltip-line {
    max-width: 220px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    line-height: 1.2;
}

.cursor-pointer {
    cursor: pointer;
}

/* Indicadores visuales de mapeo */
.mapping-table :deep(tr.row-skip) {
    opacity: 0.5;
    background: rgba(var(--v-theme-on-surface), 0.04);
}

.mapping-table :deep(tr.row-unmapped td:first-child) {
    border-left: 3px solid rgb(var(--v-theme-error));
}

.mapping-table :deep(tr.row-verified td:first-child) {
    border-left: 3px solid rgb(var(--v-theme-success));
}
</style>

<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useServerSearch } from '@/composables/useServerSearch'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    pendingConsultations: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
})

const snackbar = useSnackbar()
const confirmDialog = useConfirmDialog()
const page = usePage()
const form = useForm({})

const roles = computed(() => page.props?.auth?.user?.roles || [])
const isSuperAdmin = computed(() => Array.isArray(roles.value) && roles.value.includes('Super Admin'))

// La búsqueda va al servidor (paciente, médico o creador), con la paginación.
const { search, loading: searching, goToPage } = useServerSearch({
    routeName: 'v2.consultations.pending-approval',
    initial: props.filters?.search || '',
    only: ['pendingConsultations', 'filters'],
})
const hasSearch = computed(() => Boolean(props.filters?.search))
const rows = computed(() => props.pendingConsultations.data || [])

function formatDate(dateString) {
    if (!dateString) return 'N/A'
    // Normalize space-separated datetimes to T-separated to avoid UTC interpretation
    const safe = dateString.includes('T') ? dateString : (dateString.includes(' ') ? dateString.replace(' ', 'T') : dateString + 'T00:00:00')
    return new Date(safe).toLocaleDateString('es-MX', {
        year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit',
    })
}

function getPatientName(row) {
    if (!row.patient) return tr('Paciente eliminado')
    const p = row.patient
    return `${p.first_name} ${p.paternal_last_name} ${p.maternal_last_name || ''}`.trim()
}

function getDoctorName(row) {
    if (row.doctor) {
        const d = row.doctor
        return `${d.first_name} ${d.paternal_last_name} ${d.maternal_last_name || ''}`.trim()
    }
    if (row.created_by_user) return row.created_by_user.name
    return tr('Médico no asignado')
}

function getCreatorName(row) {
    if (!row.creator) return '—'
    return row.creator.name || '—'
}

function goToConsultation(row) {
    router.visit(route('v2.consultations.show', row.id))
}

async function approveRow(row) {
    const ok = await confirmDialog.confirm({
        message: tr`¿Aprobar esta consulta pendiente para ${getPatientName(row)}?`,
    })
    if (!ok) return
    form.post(route('v2.consultations.approve', row.id), {
        preserveScroll: true,
        onSuccess: () => snackbar.showSuccess('Consulta aprobada'),
        onError: () => snackbar.showError('Error al aprobar la consulta'),
    })
}

async function rejectRow(row) {
    if (!isSuperAdmin.value) return
    const ok = await confirmDialog.confirm({
        message: tr`¿Rechazar y eliminar esta consulta pendiente para ${getPatientName(row)}?`,
    })
    if (!ok) return
    form.delete(route('v2.consultations.reject', row.id), {
        preserveScroll: true,
        onSuccess: () => snackbar.showSuccess(tr('Consulta rechazada')),
        onError: () => snackbar.showError(tr('Error al rechazar la consulta')),
    })
}
</script>

<template>
    <Head title="Pendientes de Aprobacion" />

    <LayoutV2 title="Pendientes de Aprobacion">
        <template #breadcrumbs>
            <span style="font-weight: 500;">Consultas pendientes de aprobacion</span>
        </template>

        <div style="max-width: 1200px; margin: 0 auto;">
            <p class="text-body-2 text-medium-emphasis mb-4">
                Consultas creadas por enfermeria que requieren aprobacion medica.
            </p>

            <v-card rounded="xl" elevation="0" border class="pa-4">
                <v-text-field
                    v-model="search"
                    placeholder="Buscar por paciente, medico o creador..."
                    variant="outlined"
                    density="compact"
                    prepend-inner-icon="mdi-magnify"
                    hide-details
                    clearable
                    :loading="searching"
                    class="mb-4"
                    style="max-width: 400px;"
                />

                <EmptyState
                    v-if="rows.length === 0 && hasSearch"
                    icon="mdi-magnify-close"
                    title="Sin resultados"
                    :subtitle="`Ninguna consulta pendiente coincide con «${filters.search}».`"
                />

                <EmptyState
                    v-else-if="rows.length === 0"
                    icon="mdi-check-circle-outline"
                    title="No hay pendientes"
                    subtitle="No hay consultas pendientes de aprobacion por el momento."
                />

                <v-table v-else hover>
                    <thead>
                        <tr>
                            <th style="width: 160px;">Fecha</th>
                            <th style="width: 200px;">Paciente</th>
                            <th style="width: 200px;">Medico</th>
                            <th style="width: 160px;">Creado por</th>
                            <th style="width: 200px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.id">
                            <td class="text-body-2">{{ formatDate(row.created_at || row.consulted_at) }}</td>
                            <td class="text-body-2 font-weight-medium">{{ getPatientName(row) }}</td>
                            <td class="text-body-2">{{ getDoctorName(row) }}</td>
                            <td class="text-body-2 text-medium-emphasis">{{ getCreatorName(row) }}</td>
                            <td>
                                <div class="d-flex ga-1">
                                    <v-btn size="small" variant="text" color="primary" prepend-icon="mdi-eye" @click="goToConsultation(row)">Ver</v-btn>
                                    <v-btn size="small" variant="tonal" color="success" prepend-icon="mdi-check" @click="approveRow(row)">Aprobar</v-btn>
                                    <v-btn v-if="isSuperAdmin" size="small" variant="tonal" color="error" prepend-icon="mdi-close" @click="rejectRow(row)">Rechazar</v-btn>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </v-table>

                <div v-if="pendingConsultations.last_page > 1" class="d-flex align-center justify-space-between flex-wrap ga-2 mt-3">
                    <span class="text-caption text-medium-emphasis">
                        {{ pendingConsultations.from }} a {{ pendingConsultations.to }} de {{ pendingConsultations.total }}
                    </span>
                    <div class="d-flex ga-1">
                        <v-btn size="small" variant="text" prepend-icon="mdi-chevron-left" :disabled="pendingConsultations.current_page <= 1" @click="goToPage(pendingConsultations.current_page - 1)">Anterior</v-btn>
                        <v-btn size="small" variant="text" append-icon="mdi-chevron-right" :disabled="pendingConsultations.current_page >= pendingConsultations.last_page" @click="goToPage(pendingConsultations.current_page + 1)">Siguiente</v-btn>
                    </div>
                </div>
            </v-card>
        </div>
    </LayoutV2>
</template>

<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { Head, Link, useForm, router, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import StatusBadge from '@/Components/V2/StatusBadge.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import DeleteConsultationDialog from '@/Components/V2/DeleteConsultationDialog.vue'
import ConsultationSaveErrors from '@/Components/V2/ConsultationSaveErrors.vue'
import { useConsultationSaveErrors } from '@/composables/useConsultationSaveErrors'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    patient: { type: Object, required: true },
    consultations: { type: Array, default: () => [] },
    doctors: { type: Array, default: () => [] },
})

const snackbar = useSnackbar()
const confirmDialog = useConfirmDialog()
const page = usePage()

const isSuperAdmin = computed(() => {
    const roles = page.props?.auth?.user?.roles || []
    return Array.isArray(roles) && roles.includes('Super Admin')
})

const search = ref('')

const filtered = computed(() => {
    const q = search.value.trim().toLowerCase()
    if (!q) return props.consultations
    return props.consultations.filter(c => {
        const doctor = c.doctor
            ? `${c.doctor.first_name} ${c.doctor.paternal_last_name} ${c.doctor.maternal_last_name || ''}`
            : ''
        return (
            `${c.reason || ''}`.toLowerCase().includes(q) ||
            `${c.visit_kind || ''}`.toLowerCase().includes(q) ||
            `${c.clinic_or_hospital || ''}`.toLowerCase().includes(q) ||
            doctor.toLowerCase().includes(q)
        )
    })
})

// «—» solo al crear (toma el médico de quien captura) o si la consulta ya no tenía médico: al editar, en blanco es
// «sin cambio» y el servidor no quita al titular (N4), así que no se ofrece como si lo quitara.
const doctorOptions = computed(() => [
    ...(!editing.value || !editing.value.doctor_id ? [{ id: null, name: '—' }] : []),
    ...props.doctors.map(d => ({
        id: d.id,
        name: `${d.first_name} ${d.paternal_last_name}${d.maternal_last_name ? ' ' + d.maternal_last_name : ''}`,
    })),
])

const visitKindOptions = [
    { title: tr('Primera vez'), value: 'PRIMERA_VEZ' },
    { title: tr('Subsecuente'), value: 'SUBSECUENTE' },
]

const dialogOpen = ref(false)
const editing = ref(null)

const form = useForm({
    doctor_id: null,
    consulted_at: null,
    visit_kind: 'PRIMERA_VEZ',
    clinic_or_hospital: '',
    consult_charge: null,
    reason: '',
    subjective: '',
    objective: '',
    assessment: '',
    plan: '',
})

// Antes un rechazo del servidor solo apagaba el botón: ahora se marca en cada campo y se resume arriba (D-12).
const { messages: saveErrorMessages, clear: clearSaveErrors, visitOptions: saveVisitOptions } = useConsultationSaveErrors()

function openCreate() {
    editing.value = null
    form.reset()
    form.clearErrors()
    clearSaveErrors()
    form.visit_kind = 'PRIMERA_VEZ'
    // Usar hora local (no toISOString que daría UTC) para el datetime-local picker
    const now = new Date()
    form.consulted_at = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}T${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`
    dialogOpen.value = true
}

function openEdit(row) {
    editing.value = row
    form.clearErrors()
    clearSaveErrors()
    form.doctor_id = row.doctor_id ?? null
    const dateStr = row.consulted_at ? row.consulted_at.replace(' ', 'T') : ''
    form.consulted_at = dateStr.slice(0, 16)
    form.visit_kind = row.visit_kind || 'PRIMERA_VEZ'
    form.clinic_or_hospital = row.clinic_or_hospital || ''
    form.consult_charge = row.consult_charge ?? null
    form.reason = row.reason || ''
    form.subjective = row.subjective || ''
    form.objective = row.objective || ''
    form.assessment = row.assessment || ''
    form.plan = row.plan || ''
    dialogOpen.value = true
}

function submit() {
    // Enviamos la hora local tal cual (sin convertir a UTC) para que Laravel
    // la interprete en el timezone de la app (America/Chihuahua).
    // toISOString() convertiría a UTC y el servidor guardaría -6h.
    const consultedAt = form.consulted_at
        ? form.consulted_at.replace('T', ' ')
        : null

    const payload = { ...form.data(), consulted_at: consultedAt }

    if (!editing.value) {
        form.post(route('v2.patients.consultations.store', props.patient.id), saveVisitOptions({
            data: payload,
            onSuccess: () => { dialogOpen.value = false },
        }))
        return
    }

    form.put(route('v2.patients.consultations.update', [props.patient.id, editing.value.id]), saveVisitOptions({
        data: payload,
        onSuccess: () => { dialogOpen.value = false },
    }))
}

// Eliminar exige motivo (NOM-004)
const deleteTarget = ref(null)
const deleteDialogOpen = ref(false)
const deleteForm = useForm({ deleted_reason: '' })

function destroyRow(row) {
    if (!isSuperAdmin.value) return
    deleteTarget.value = row
    deleteForm.clearErrors()
    deleteDialogOpen.value = true
}

function confirmDelete(reason) {
    if (!deleteTarget.value) return
    deleteForm.deleted_reason = reason
    deleteForm.delete(route('v2.patients.consultations.destroy', [props.patient.id, deleteTarget.value.id]), {
        preserveScroll: true,
        onSuccess: () => { deleteDialogOpen.value = false },
    })
}

function getDoctorName(c) {
    if (!c.doctor) return '—'
    return `${c.doctor.first_name} ${c.doctor.paternal_last_name}${c.doctor.maternal_last_name ? ' ' + c.doctor.maternal_last_name : ''}`
}

function formatDate(dateStr) {
    if (!dateStr) return '—'
    // Normalize: space→T for datetimes, append T00:00:00 for date-only strings
    const safe = dateStr.includes('T') ? dateStr : (dateStr.includes(' ') ? dateStr.replace(' ', 'T') : dateStr + 'T00:00:00')
    return new Date(safe).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' })
}
</script>

<template>
    <Head title="Consultas del Paciente" />

    <LayoutV2 title="Consultas">
        <template #breadcrumbs>
            <Link :href="route('v2.patients.index')" style="text-decoration: none; color: inherit;">Pacientes</Link>
            <span style="margin: 0 6px; opacity: 0.5;">/</span>
            <Link :href="route('v2.patients.show', patient.id)" style="text-decoration: none; color: inherit;">{{ patient.first_name }} {{ patient.paternal_last_name }}</Link>
            <span style="margin: 0 6px; opacity: 0.5;">/</span>
            <span style="font-weight: 500;">Consultas</span>
        </template>

        <div style="max-width: 1200px; margin: 0 auto;">
            <!-- Header -->
            <div class="d-flex align-center justify-space-between mb-4 flex-wrap ga-2">
                <p class="text-body-2 text-medium-emphasis">
                    {{ patient.first_name }} {{ patient.paternal_last_name }} {{ patient.maternal_last_name || '' }}
                </p>
                <div class="d-flex ga-2">
                    <v-btn variant="text" size="small" @click="router.visit(route('v2.patients.show', patient.id))">Volver al Expediente</v-btn>
                    <v-btn variant="text" size="small" @click="router.visit(route('v2.patients.antecedents.index', patient.id))">Antecedentes</v-btn>
                    <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openCreate">Nueva Consulta</v-btn>
                </div>
            </div>

            <!-- Content -->
            <v-card rounded="xl" elevation="0" border class="pa-4">
                <v-text-field
                    v-model="search"
                    placeholder="Buscar por motivo, tipo, clinica o doctor..."
                    variant="outlined"
                    density="compact"
                    prepend-inner-icon="mdi-magnify"
                    hide-details
                    class="mb-4"
                    style="max-width: 400px;"
                />

                <EmptyState
                    v-if="filtered.length === 0"
                    icon="mdi-stethoscope"
                    title="Sin consultas"
                    subtitle="Crea la primera visita para este paciente."
                />

                <v-table v-else hover>
                    <thead>
                        <tr>
                            <th style="width: 140px;">Fecha</th>
                            <th style="width: 180px;">Medico</th>
                            <th style="width: 120px;">Tipo</th>
                            <th v-contexto:consulta>Motivo</th>
                            <th style="width: 160px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in filtered" :key="c.id">
                            <td class="text-body-2">{{ formatDate(c.consulted_at) }}</td>
                            <td class="text-body-2">{{ getDoctorName(c) }}</td>
                            <td>
                                <StatusBadge v-if="c.visit_kind" :status="c.visit_kind" />
                                <span v-else class="text-medium-emphasis">—</span>
                            </td>
                            <td>
                                <div class="text-body-2">{{ c.reason || '—' }}</div>
                                <div v-if="c.clinic_or_hospital" class="text-caption text-medium-emphasis">{{ c.clinic_or_hospital }}</div>
                            </td>
                            <td>
                                <v-btn size="small" variant="text" color="primary" @click="router.visit(route('v2.consultations.show', c.id))">Abrir</v-btn>
                                <v-btn icon="mdi-pencil" size="small" variant="text" @click="openEdit(c)" />
                                <v-btn v-if="isSuperAdmin" icon="mdi-delete" size="small" variant="text" color="error" @click="destroyRow(c)" />
                            </td>
                        </tr>
                    </tbody>
                </v-table>
            </v-card>
        </div>

        <!-- Dialog -->
        <v-dialog v-model="dialogOpen" max-width="700" persistent>
            <v-card rounded="xl">
                <v-card-title class="text-h6">{{ editing ? 'Editar consulta' : 'Nueva consulta' }}</v-card-title>
                <v-card-text class="pa-4">
                    <ConsultationSaveErrors :messages="saveErrorMessages" class="mb-3" @close="clearSaveErrors" />
                    <v-row dense class="mb-3">
                        <v-col cols="12" sm="6">
                            <v-text-field v-model="form.consulted_at" label="Fecha y hora" type="datetime-local" variant="outlined" density="compact" :error-messages="form.errors.consulted_at" />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-select
                                v-model="form.doctor_id"
                                :items="doctorOptions"
                                item-title="name"
                                item-value="id"
                                label="Doctor"
                                variant="outlined"
                                density="compact"
                                :error-messages="form.errors.doctor_id"
                            />
                        </v-col>
                    </v-row>
                    <v-row dense class="mb-3">
                        <v-col cols="12" sm="6">
                            <v-select
                                v-model="form.visit_kind"
                                :items="visitKindOptions"
                                item-title="title"
                                item-value="value"
                                label="Tipo de visita"
                                variant="outlined"
                                density="compact"
                                :error-messages="form.errors.visit_kind"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field v-model="form.clinic_or_hospital" label="Clinica / Hospital" variant="outlined" density="compact" :error-messages="form.errors.clinic_or_hospital" />
                        </v-col>
                    </v-row>
                    <v-text-field v-model="form.reason" label="Motivo" v-contexto:consulta variant="outlined" density="compact" class="mb-3" :error-messages="form.errors.reason" />
                    <v-textarea v-model="form.subjective" label="Subjetivo" variant="outlined" density="compact" rows="3" class="mb-3" :error-messages="form.errors.subjective" />
                    <v-textarea v-model="form.objective" label="Objetivo" v-contexto:soap variant="outlined" density="compact" rows="3" class="mb-3" :error-messages="form.errors.objective" />
                    <v-textarea v-model="form.assessment" label="Evaluacion" variant="outlined" density="compact" rows="3" class="mb-3" :error-messages="form.errors.assessment" />
                    <v-textarea v-model="form.plan" label="Plan" v-contexto:soap variant="outlined" density="compact" rows="3" :error-messages="form.errors.plan" />
                </v-card-text>
                <v-card-actions class="pa-4 pt-0">
                    <v-spacer />
                    <v-btn variant="text" @click="dialogOpen = false">Cancelar</v-btn>
                    <v-btn color="primary" variant="flat" :loading="form.processing" @click="submit">Guardar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <DeleteConsultationDialog
            v-model="deleteDialogOpen"
            :description="deleteTarget ? `Consulta del ${formatDate(deleteTarget.consulted_at)}` : ''"
            :loading="deleteForm.processing"
            :error="deleteForm.errors.deleted_reason"
            @confirm="confirmDelete"
        />
    </LayoutV2>
</template>

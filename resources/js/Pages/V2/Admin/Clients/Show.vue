<script setup>
import { ref } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()
const snackbar = useSnackbar()
const { confirmDelete } = useConfirmDialog()

const props = defineProps({
    client: { type: Object, required: true },
})

const activeTab = ref('info')

// Helpers
const planColors = { free: 'default', basic: 'info', professional: 'primary', enterprise: 'warning' }
const statusColors = { active: 'success', trial: 'info', inactive: 'default', suspended: 'error' }
const statusLabels = { active: tr('Activo'), trial: tr('Trial'), inactive: tr('Inactivo'), suspended: tr('Suspendido') }
const planLabels = { free: 'Free', basic: 'Basic', professional: 'Professional', enterprise: 'Enterprise' }
const roleLabels = { recepcionista: tr('Recepcionista'), enfermero: tr('Enfermero/a'), auxiliar: tr('Auxiliar'), administrador: tr('Administrador'), otro: tr('Otro') }
const templateStatusColors = { pending: 'default', in_progress: 'info', review: 'warning', approved: 'success', rejected: 'error', delivered: 'primary' }
const templateStatusLabels = { pending: tr('Pendiente'), in_progress: tr('En progreso'), review: tr('En revisión'), approved: tr('Aprobado'), rejected: tr('Rechazado'), delivered: tr('Entregado') }
const paymentStatusColors = { pending: 'warning', completed: 'success', failed: 'error', refunded: 'info' }
const paymentStatusLabels = { pending: tr('Pendiente'), completed: tr('Completado'), failed: tr('Fallido'), refunded: tr('Reembolsado') }
const priorityColors = { low: 'default', normal: 'info', high: 'warning', urgent: 'error' }

function formatDate(d) {
    if (!d) return '—'
    return new Date(d).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' })
}

function formatMoney(v) {
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(v || 0)
}

// ─── TAB 1: Info General ───
const infoForm = useForm({
    user_id: props.client.user_id,
    organization_id: props.client.organization_id,
    display_name: props.client.display_name || '',
    business_name: props.client.business_name || '',
    rfc: props.client.rfc || '',
    phone: props.client.phone || '',
    email_contact: props.client.email_contact || '',
    website: props.client.website || '',
    plan: props.client.plan || 'free',
    status: props.client.status || 'trial',
    monthly_rate: props.client.monthly_rate || 0,
    trial_ends_at: props.client.trial_ends_at?.slice(0, 10) || '',
    subscription_starts_at: props.client.subscription_starts_at?.slice(0, 10) || '',
    subscription_ends_at: props.client.subscription_ends_at?.slice(0, 10) || '',
    notes: props.client.notes || '',
})

function saveInfo() {
    infoForm.put(route('v2.admin.clients.update', props.client.id), {
        onSuccess: () => snackbar.showSuccess(tr('Cliente actualizado')),
        onError: () => snackbar.showError(tr('Error al actualizar')),
    })
}

// ─── TAB 2: Consultorios ───
const officeDialogOpen = ref(false)
const editingOffice = ref(null)
const officeForm = useForm({
    name: '',
    address: '',
    city: '',
    state: '',
    postal_code: '',
    phone: '',
    email: '',
    is_primary: false,
    is_active: true,
    schedule: null,
})

function openOfficeCreate() {
    editingOffice.value = null
    officeForm.reset()
    officeForm.clearErrors()
    officeDialogOpen.value = true
}

function openOfficeEdit(office) {
    editingOffice.value = office
    officeForm.name = office.name || ''
    officeForm.address = office.address || ''
    officeForm.city = office.city || ''
    officeForm.state = office.state || ''
    officeForm.postal_code = office.postal_code || ''
    officeForm.phone = office.phone || ''
    officeForm.email = office.email || ''
    officeForm.is_primary = office.is_primary || false
    officeForm.is_active = office.is_active ?? true
    officeForm.clearErrors()
    officeDialogOpen.value = true
}

function submitOffice() {
    if (editingOffice.value) {
        officeForm.put(route('v2.admin.clients.offices.update', [props.client.id, editingOffice.value.id]), {
            onSuccess: () => { officeDialogOpen.value = false; snackbar.showSuccess(tr('Consultorio actualizado')) },
            onError: () => snackbar.showError(tr('Error al guardar')),
        })
    } else {
        officeForm.post(route('v2.admin.clients.offices.store', props.client.id), {
            onSuccess: () => { officeDialogOpen.value = false; snackbar.showSuccess(tr('Consultorio creado')) },
            onError: () => snackbar.showError(tr('Error al crear')),
        })
    }
}

async function deleteOffice(office) {
    const confirmed = await confirmDelete(office.name)
    if (confirmed) {
        router.delete(route('v2.admin.clients.offices.destroy', [props.client.id, office.id]), {
            onSuccess: () => snackbar.showSuccess(tr('Consultorio eliminado')),
        })
    }
}

// ─── TAB 3: Personal ───
const staffDialogOpen = ref(false)
const staffForm = useForm({
    user_id: null,
    office_id: null,
    staff_role: 'recepcionista',
    position_title: '',
    hired_at: '',
    notes: '',
})

function openStaffCreate() {
    staffForm.reset()
    staffForm.clearErrors()
    staffDialogOpen.value = true
}

function submitStaff() {
    staffForm.post(route('v2.admin.clients.staff.store', props.client.id), {
        onSuccess: () => { staffDialogOpen.value = false; snackbar.showSuccess(tr('Personal agregado')) },
        onError: () => snackbar.showError(tr('Error al agregar personal')),
    })
}

async function removeStaff(member) {
    const confirmed = await confirmDelete(member.user?.name || 'este miembro')
    if (confirmed) {
        router.delete(route('v2.admin.clients.staff.destroy', [props.client.id, member.id]), {
            onSuccess: () => snackbar.showSuccess(tr('Personal desactivado')),
        })
    }
}

// ─── TAB 5: Cobranza ───
const paymentDialogOpen = ref(false)
const paymentForm = useForm({
    amount: null,
    payment_method: 'transfer',
    concept: '',
    reference: '',
    period_start: '',
    period_end: '',
    paid_at: '',
    status: 'completed',
    notes: '',
})

function openPaymentCreate() {
    paymentForm.reset()
    paymentForm.clearErrors()
    paymentDialogOpen.value = true
}

function submitPayment() {
    paymentForm.post(route('v2.admin.clients.payments.store', props.client.id), {
        onSuccess: () => { paymentDialogOpen.value = false; snackbar.showSuccess(tr('Pago registrado')) },
        onError: () => snackbar.showError(tr('Error al registrar pago')),
    })
}

// Payment totals
const totalPayments = (props.client.payments || [])
    .filter(p => p.status === 'completed')
    .reduce((sum, p) => sum + parseFloat(p.amount || 0), 0)
</script>

<template>
    <Head title="Detalle de Cliente" />
    <LayoutV2>
        <template #title>
            <v-btn icon variant="text" size="small" class="mr-2" @click="router.visit(route('v2.admin.clients.index'))">
                <v-icon>mdi-arrow-left</v-icon>
            </v-btn>
            {{ client.display_name }}
            <v-chip :color="planColors[client.plan]" size="small" variant="tonal" class="ml-3">
                {{ planLabels[client.plan] || client.plan }}
            </v-chip>
            <v-chip :color="statusColors[client.status]" size="small" variant="flat" class="ml-2">
                {{ statusLabels[client.status] || client.status }}
            </v-chip>
        </template>

        <v-card rounded="xl" elevation="0" border>
            <v-tabs v-model="activeTab" color="primary">
                <v-tab value="info" prepend-icon="mdi-information-outline">Info General</v-tab>
                <v-tab value="offices" prepend-icon="mdi-office-building">
                    Consultorios
                    <v-badge :content="client.offices?.length || 0" color="primary" inline />
                </v-tab>
                <v-tab value="staff" prepend-icon="mdi-account-group" v-contexto:equipo>
                    Personal
                    <v-badge :content="client.staff?.length || 0" color="primary" inline />
                </v-tab>
                <v-tab value="templates" prepend-icon="mdi-file-document-edit">Plantillas</v-tab>
                <v-tab value="payments" prepend-icon="mdi-cash-multiple">Cobranza</v-tab>
                <v-tab value="activity" prepend-icon="mdi-history" v-contexto:bitacora>Actividad</v-tab>
            </v-tabs>

            <v-divider />

            <v-tabs-window v-model="activeTab">
                <!-- TAB: Info General -->
                <v-tabs-window-item value="info">
                    <v-card-text class="pa-6">
                        <v-form @submit.prevent="saveInfo">
                            <v-row dense>
                                <v-col cols="12" md="6">
                                    <v-text-field v-model="infoForm.display_name" label="Nombre del cliente *" variant="outlined" :error-messages="infoForm.errors.display_name" />
                                </v-col>
                                <v-col cols="12" md="6">
                                    <v-text-field v-model="infoForm.business_name" label="Razón social" variant="outlined" :error-messages="infoForm.errors.business_name" />
                                </v-col>
                                <v-col cols="12" md="4">
                                    <v-text-field v-model="infoForm.rfc" label="RFC" variant="outlined" maxlength="13" :error-messages="infoForm.errors.rfc" />
                                </v-col>
                                <v-col cols="12" md="4">
                                    <v-text-field v-model="infoForm.phone" label="Teléfono" variant="outlined" :error-messages="infoForm.errors.phone" />
                                </v-col>
                                <v-col cols="12" md="4">
                                    <v-text-field v-model="infoForm.email_contact" label="Email de contacto" variant="outlined" type="email" :error-messages="infoForm.errors.email_contact" />
                                </v-col>
                                <v-col cols="12" md="6">
                                    <v-text-field v-model="infoForm.website" label="Sitio web" variant="outlined" :error-messages="infoForm.errors.website" />
                                </v-col>
                                <v-col cols="12" md="3">
                                    <v-select v-model="infoForm.plan" :items="['free', 'basic', 'professional', 'enterprise']" label="Plan" variant="outlined" />
                                </v-col>
                                <v-col cols="12" md="3">
                                    <v-select v-model="infoForm.status" :items="['active', 'inactive', 'suspended', 'trial']" label="Estado" v-contexto:estatus variant="outlined" />
                                </v-col>
                                <v-col cols="12" md="3">
                                    <v-text-field v-model.number="infoForm.monthly_rate" label="Tarifa mensual" variant="outlined" type="number" prefix="$" />
                                </v-col>
                                <v-col cols="12" md="3">
                                    <v-text-field v-model="infoForm.trial_ends_at" label="Fin de trial" variant="outlined" type="date" />
                                </v-col>
                                <v-col cols="12" md="3">
                                    <v-text-field v-model="infoForm.subscription_starts_at" label="Inicio suscripción" variant="outlined" type="date" />
                                </v-col>
                                <v-col cols="12" md="3">
                                    <v-text-field v-model="infoForm.subscription_ends_at" label="Fin suscripción" variant="outlined" type="date" />
                                </v-col>
                                <v-col cols="12">
                                    <v-textarea v-model="infoForm.notes" label="Notas" variant="outlined" rows="3" />
                                </v-col>
                            </v-row>
                            <div class="d-flex justify-end mt-2">
                                <v-btn color="primary" variant="flat" type="submit" :loading="infoForm.processing" prepend-icon="mdi-content-save">
                                    Guardar Cambios
                                </v-btn>
                            </div>
                        </v-form>
                    </v-card-text>
                </v-tabs-window-item>

                <!-- TAB: Consultorios -->
                <v-tabs-window-item value="offices">
                    <v-card-text class="pa-6">
                        <div class="d-flex justify-end mb-4">
                            <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" rounded="lg" @click="openOfficeCreate">
                                Nuevo Consultorio
                            </v-btn>
                        </div>

                        <div v-if="!client.offices?.length" class="text-center py-8">
                            <v-icon icon="mdi-office-building" size="64" color="medium-emphasis" class="mb-4" />
                            <div class="text-h6 text-medium-emphasis">Sin consultorios</div>
                            <div class="text-body-2 text-medium-emphasis">Agrega el primer consultorio de este cliente</div>
                        </div>

                        <v-row v-else>
                            <v-col v-for="office in client.offices" :key="office.id" cols="12" md="6" lg="4">
                                <v-card rounded="lg" variant="outlined" class="h-100">
                                    <v-card-title class="d-flex align-center ga-2 text-subtitle-1">
                                        <v-icon icon="mdi-office-building" size="20" color="primary" />
                                        {{ office.name }}
                                        <v-chip v-if="office.is_primary" size="x-small" color="primary" variant="tonal">Principal</v-chip>
                                        <v-spacer />
                                        <v-btn icon="mdi-pencil-outline" variant="text" size="x-small" @click="openOfficeEdit(office)" />
                                        <v-btn icon="mdi-delete-outline" variant="text" size="x-small" color="error" @click="deleteOffice(office)" />
                                    </v-card-title>
                                    <v-card-text class="text-body-2">
                                        <div v-if="office.address" class="mb-1">
                                            <v-icon size="14" class="mr-1">mdi-map-marker</v-icon>
                                            {{ office.address }}<span v-if="office.city">, {{ office.city }}</span><span v-if="office.state">, {{ office.state }}</span>
                                        </div>
                                        <div v-if="office.phone" class="mb-1">
                                            <v-icon size="14" class="mr-1">mdi-phone</v-icon>
                                            {{ office.phone }}
                                        </div>
                                        <div v-if="office.email">
                                            <v-icon size="14" class="mr-1">mdi-email</v-icon>
                                            {{ office.email }}
                                        </div>
                                        <v-chip v-if="!office.is_active" size="x-small" color="error" variant="tonal" class="mt-2">Inactivo</v-chip>
                                    </v-card-text>
                                </v-card>
                            </v-col>
                        </v-row>
                    </v-card-text>
                </v-tabs-window-item>

                <!-- TAB: Personal -->
                <v-tabs-window-item value="staff">
                    <v-card-text class="pa-6">
                        <div class="d-flex justify-end mb-4">
                            <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" rounded="lg" @click="openStaffCreate">
                                Agregar Personal
                            </v-btn>
                        </div>

                        <div v-if="!client.staff?.length" class="text-center py-8">
                            <v-icon icon="mdi-account-group" size="64" color="medium-emphasis" class="mb-4" />
                            <div class="text-h6 text-medium-emphasis">Sin personal registrado</div>
                        </div>

                        <v-table v-else hover>
                            <thead>
                                <tr>
                                    <th>Nombre</th>
                                    <th>Email</th>
                                    <th>Rol</th>
                                    <th>Consultorio</th>
                                    <th v-contexto:estatus>Estado</th>
                                    <th class="text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="member in client.staff" :key="member.id">
                                    <td class="font-weight-medium">{{ member.user?.name || '—' }}</td>
                                    <td class="text-medium-emphasis">{{ member.user?.email || '—' }}</td>
                                    <td>
                                        <v-chip size="small" variant="tonal">
                                            {{ roleLabels[member.staff_role] || member.staff_role }}
                                        </v-chip>
                                    </td>
                                    <td>{{ member.office?.name || '—' }}</td>
                                    <td>
                                        <v-chip :color="member.is_active ? 'success' : 'error'" size="small" variant="flat">
                                            {{ member.is_active ? 'Activo' : 'Inactivo' }}
                                        </v-chip>
                                    </td>
                                    <td class="text-center">
                                        <v-btn icon="mdi-account-remove" variant="text" size="small" color="error" @click="removeStaff(member)" />
                                    </td>
                                </tr>
                            </tbody>
                        </v-table>
                    </v-card-text>
                </v-tabs-window-item>

                <!-- TAB: Plantillas Custom -->
                <v-tabs-window-item value="templates">
                    <v-card-text class="pa-6">
                        <div v-if="!client.custom_templates?.length" class="text-center py-8">
                            <v-icon icon="mdi-file-document-edit" size="64" color="medium-emphasis" class="mb-4" />
                            <div class="text-h6 text-medium-emphasis">Sin plantillas personalizadas</div>
                            <div class="text-body-2 text-medium-emphasis">Las solicitudes de plantillas aparecerán aquí</div>
                        </div>

                        <v-table v-else hover>
                            <thead>
                                <tr>
                                    <th>Título</th>
                                    <th>Tipo</th>
                                    <th v-contexto:estatus>Estado</th>
                                    <th>Prioridad</th>
                                    <th>Solicitado por</th>
                                    <th>Fecha límite</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="tmpl in client.custom_templates" :key="tmpl.id">
                                    <td class="font-weight-medium">{{ tmpl.title }}</td>
                                    <td>{{ tmpl.type }}</td>
                                    <td>
                                        <v-chip :color="templateStatusColors[tmpl.status]" size="small" variant="flat">
                                            {{ templateStatusLabels[tmpl.status] || tmpl.status }}
                                        </v-chip>
                                    </td>
                                    <td>
                                        <v-chip :color="priorityColors[tmpl.priority]" size="small" variant="tonal">
                                            {{ tmpl.priority }}
                                        </v-chip>
                                    </td>
                                    <td>{{ tmpl.requester?.name || '—' }}</td>
                                    <td>{{ formatDate(tmpl.due_date) }}</td>
                                </tr>
                            </tbody>
                        </v-table>
                    </v-card-text>
                </v-tabs-window-item>

                <!-- TAB: Cobranza -->
                <v-tabs-window-item value="payments">
                    <v-card-text class="pa-6">
                        <div class="d-flex align-center justify-space-between mb-4">
                            <div>
                                <span class="text-body-1 text-medium-emphasis mr-4">
                                    Total cobrado:
                                    <strong class="text-on-surface">{{ formatMoney(totalPayments) }}</strong>
                                </span>
                            </div>
                            <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" rounded="lg" @click="openPaymentCreate">
                                Registrar Pago
                            </v-btn>
                        </div>

                        <div v-if="!client.payments?.length" class="text-center py-8">
                            <v-icon icon="mdi-cash-multiple" size="64" color="medium-emphasis" class="mb-4" />
                            <div class="text-h6 text-medium-emphasis">Sin pagos registrados</div>
                        </div>

                        <v-table v-else hover>
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Concepto</th>
                                    <th class="text-end">Monto</th>
                                    <th>Método</th>
                                    <th v-contexto:estatus>Estado</th>
                                    <th v-contexto:pago>Referencia</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="payment in client.payments" :key="payment.id">
                                    <td>{{ formatDate(payment.paid_at || payment.created_at) }}</td>
                                    <td class="font-weight-medium">{{ payment.concept }}</td>
                                    <td class="text-end">{{ formatMoney(payment.amount) }}</td>
                                    <td>{{ payment.payment_method }}</td>
                                    <td>
                                        <v-chip :color="paymentStatusColors[payment.status]" size="small" variant="flat">
                                            {{ paymentStatusLabels[payment.status] || payment.status }}
                                        </v-chip>
                                    </td>
                                    <td class="text-medium-emphasis">{{ payment.reference || '—' }}</td>
                                </tr>
                            </tbody>
                        </v-table>
                    </v-card-text>
                </v-tabs-window-item>

                <!-- TAB: Actividad -->
                <v-tabs-window-item value="activity">
                    <v-card-text class="pa-6">
                        <div class="text-center py-8">
                            <v-icon icon="mdi-history" size="64" color="medium-emphasis" class="mb-4" />
                            <div class="text-h6 text-medium-emphasis">Log de actividad</div>
                            <div class="text-body-2 text-medium-emphasis">Próximamente — registro de cambios y acciones</div>
                        </div>
                    </v-card-text>
                </v-tabs-window-item>
            </v-tabs-window>
        </v-card>

        <!-- Office Dialog -->
        <v-dialog v-model="officeDialogOpen" max-width="600" persistent>
            <v-card rounded="xl">
                <v-card-title class="text-h6 pa-4">
                    {{ editingOffice ? 'Editar Consultorio' : 'Nuevo Consultorio' }}
                </v-card-title>
                <v-divider />
                <v-card-text class="pa-4">
                    <v-form @submit.prevent="submitOffice">
                        <v-row dense>
                            <v-col cols="12">
                                <v-text-field v-model="officeForm.name" label="Nombre *" variant="outlined" :error-messages="officeForm.errors.name" />
                            </v-col>
                            <v-col cols="12">
                                <v-textarea v-model="officeForm.address" label="Dirección" variant="outlined" rows="2" :error-messages="officeForm.errors.address" />
                            </v-col>
                            <v-col cols="12" md="4">
                                <v-text-field v-model="officeForm.city" label="Ciudad" variant="outlined" />
                            </v-col>
                            <v-col cols="12" md="4">
                                <v-text-field v-model="officeForm.state" label="Estado" v-contexto:entidad variant="outlined" />
                            </v-col>
                            <v-col cols="12" md="4">
                                <v-text-field v-model="officeForm.postal_code" label="C.P." variant="outlined" maxlength="10" />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-text-field v-model="officeForm.phone" label="Teléfono" variant="outlined" />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-text-field v-model="officeForm.email" label="Email" variant="outlined" />
                            </v-col>
                            <v-col cols="6">
                                <v-switch v-model="officeForm.is_primary" label="Consultorio principal" color="primary" />
                            </v-col>
                            <v-col cols="6">
                                <v-switch v-model="officeForm.is_active" label="Activo" color="success" />
                            </v-col>
                        </v-row>
                    </v-form>
                </v-card-text>
                <v-divider />
                <v-card-actions class="pa-4">
                    <v-spacer />
                    <v-btn variant="text" @click="officeDialogOpen = false">Cancelar</v-btn>
                    <v-btn color="primary" variant="flat" :loading="officeForm.processing" @click="submitOffice">
                        {{ editingOffice ? 'Actualizar' : 'Crear' }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Staff Dialog -->
        <v-dialog v-model="staffDialogOpen" max-width="500" persistent>
            <v-card rounded="xl">
                <v-card-title class="text-h6 pa-4">Agregar Personal</v-card-title>
                <v-divider />
                <v-card-text class="pa-4">
                    <v-form @submit.prevent="submitStaff">
                        <v-row dense>
                            <v-col cols="12">
                                <v-text-field v-model.number="staffForm.user_id" label="User ID *" variant="outlined" type="number" :error-messages="staffForm.errors.user_id" />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-select
                                    v-model="staffForm.staff_role"
                                    :items="[
                                        { title: tr('Recepcionista'), value: 'recepcionista' },
                                        { title: tr('Enfermero/a'), value: 'enfermero' },
                                        { title: tr('Auxiliar'), value: 'auxiliar' },
                                        { title: tr('Administrador'), value: 'administrador' },
                                        { title: tr('Otro'), value: 'otro' },
                                    ]"
                                    label="Rol *"
                                    variant="outlined"
                                    :error-messages="staffForm.errors.staff_role"
                                />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-select
                                    v-model="staffForm.office_id"
                                    :items="[{ title: tr('Sin asignar'), value: null }, ...(client.offices || []).map(o => ({ title: o.name, value: o.id }))]"
                                    label="Consultorio"
                                    variant="outlined"
                                />
                            </v-col>
                            <v-col cols="12">
                                <v-text-field v-model="staffForm.position_title" label="Título del puesto" variant="outlined" />
                            </v-col>
                            <v-col cols="12">
                                <v-text-field v-model="staffForm.hired_at" label="Fecha de contratación" variant="outlined" type="date" />
                            </v-col>
                        </v-row>
                    </v-form>
                </v-card-text>
                <v-divider />
                <v-card-actions class="pa-4">
                    <v-spacer />
                    <v-btn variant="text" @click="staffDialogOpen = false">Cancelar</v-btn>
                    <v-btn color="primary" variant="flat" :loading="staffForm.processing" @click="submitStaff">
                        Agregar
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Payment Dialog -->
        <v-dialog v-model="paymentDialogOpen" max-width="600" persistent>
            <v-card rounded="xl">
                <v-card-title class="text-h6 pa-4">Registrar Pago</v-card-title>
                <v-divider />
                <v-card-text class="pa-4">
                    <v-form @submit.prevent="submitPayment">
                        <v-row dense>
                            <v-col cols="12" md="6">
                                <v-text-field v-model.number="paymentForm.amount" label="Monto *" variant="outlined" type="number" prefix="$" :error-messages="paymentForm.errors.amount" />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-select
                                    v-model="paymentForm.payment_method"
                                    :items="[
                                        { title: tr('Transferencia'), value: 'transfer' },
                                        { title: 'Stripe', value: 'stripe' },
                                        { title: tr('Efectivo'), value: 'cash' },
                                        { title: tr('Otro'), value: 'other' },
                                    ]"
                                    label="Método de pago *"
                                    variant="outlined"
                                    :error-messages="paymentForm.errors.payment_method"
                                />
                            </v-col>
                            <v-col cols="12">
                                <v-text-field v-model="paymentForm.concept" label="Concepto *" variant="outlined" :error-messages="paymentForm.errors.concept" />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-text-field v-model="paymentForm.reference" label="Referencia" v-contexto:pago variant="outlined" />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-text-field v-model="paymentForm.paid_at" label="Fecha de pago" variant="outlined" type="date" />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-text-field v-model="paymentForm.period_start" label="Periodo inicio" variant="outlined" type="date" />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-text-field v-model="paymentForm.period_end" label="Periodo fin" variant="outlined" type="date" />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-select
                                    v-model="paymentForm.status"
                                    :items="[
                                        { title: tr('Completado'), value: 'completed' },
                                        { title: tr('Pendiente'), value: 'pending' },
                                        { title: tr('Fallido'), value: 'failed' },
                                        { title: tr('Reembolsado'), value: 'refunded' },
                                    ]"
                                    label="Estado"
                                    variant="outlined"
                                />
                            </v-col>
                            <v-col cols="12">
                                <v-textarea v-model="paymentForm.notes" label="Notas" variant="outlined" rows="2" />
                            </v-col>
                        </v-row>
                    </v-form>
                </v-card-text>
                <v-divider />
                <v-card-actions class="pa-4">
                    <v-spacer />
                    <v-btn variant="text" @click="paymentDialogOpen = false">Cancelar</v-btn>
                    <v-btn color="primary" variant="flat" :loading="paymentForm.processing" @click="submitPayment">
                        Registrar Pago
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </LayoutV2>
</template>

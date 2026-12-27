<script setup>
import { ref, computed } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()
const snackbar = useSnackbar()

const props = defineProps({
    clients: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    stats: { type: Object, default: () => ({}) },
})

// Search & Filters
const search = ref(props.filters.search || '')
const statusFilter = ref(props.filters.status || null)
const planFilter = ref(props.filters.plan || null)
let searchTimeout = null

function applyFilters() {
    router.get(route('v2.admin.clients.index'), {
        search: search.value || undefined,
        status: statusFilter.value || undefined,
        plan: planFilter.value || undefined,
    }, { preserveState: true, replace: true })
}

function onSearchInput() {
    clearTimeout(searchTimeout)
    searchTimeout = setTimeout(applyFilters, 400)
}

function onStatusFilter(val) {
    statusFilter.value = statusFilter.value === val ? null : val
    applyFilters()
}

// Table
const headers = [
    { title: tr('Cliente'), key: 'display_name' },
    { title: tr('Plan'), key: 'plan', width: 130 },
    { title: trEn('estatus')('Estado'), key: 'status', width: 130 },
    { title: 'MRR', key: 'monthly_rate', align: 'end', width: 120 },
    { title: tr('Consultorios'), key: 'offices_count', align: 'center', width: 120 },
    { title: trEn('equipo')('Personal'), key: 'staff_count', align: 'center', width: 110 },
    { title: tr('Registrado'), key: 'created_at', width: 130 },
]

function onUpdateOptions(opts) {
    router.get(route('v2.admin.clients.index'), {
        page: opts.page,
        per_page: opts.itemsPerPage,
        search: search.value || undefined,
        status: statusFilter.value || undefined,
        plan: planFilter.value || undefined,
    }, { preserveState: true, replace: true })
}

function goToClient(item) {
    router.visit(route('v2.admin.clients.show', item.id))
}

// Plan / Status helpers
const planColors = { free: 'default', basic: 'info', professional: 'primary', enterprise: 'warning' }
const statusColors = { active: 'success', trial: 'info', inactive: 'default', suspended: 'error' }
const statusLabels = { active: tr('Activo'), trial: tr('Trial'), inactive: tr('Inactivo'), suspended: tr('Suspendido') }
const planLabels = { free: 'Free', basic: 'Basic', professional: 'Professional', enterprise: 'Enterprise' }

function formatDate(d) {
    if (!d) return '—'
    return new Date(d).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' })
}

function formatMoney(v) {
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(v || 0)
}

// Create dialog
const dialogOpen = ref(false)
const form = useForm({
    user_id: null,
    organization_id: null,
    display_name: '',
    business_name: '',
    rfc: '',
    phone: '',
    email_contact: '',
    website: '',
    plan: 'free',
    status: 'trial',
    monthly_rate: 0,
    notes: '',
})

function openCreate() {
    form.reset()
    form.clearErrors()
    dialogOpen.value = true
}

function submitCreate() {
    form.post(route('v2.admin.clients.store'), {
        onSuccess: () => {
            dialogOpen.value = false
            snackbar.showSuccess(tr('Cliente creado exitosamente'))
        },
        onError: () => snackbar.showError(tr('Error al crear el cliente')),
    })
}
</script>

<template>
    <Head title="Clientes Médicos" />
    <LayoutV2>
        <template #title>{{ tr('Clientes Médicos') }}</template>

        <!-- KPI Cards -->
        <v-row class="mb-6">
            <v-col cols="6" md="3">
                <v-card rounded="xl" variant="tonal" color="primary" class="pa-4">
                    <div class="text-overline text-medium-emphasis">Total</div>
                    <div class="text-h4 font-weight-bold">{{ stats.total || 0 }}</div>
                </v-card>
            </v-col>
            <v-col cols="6" md="3">
                <v-card rounded="xl" variant="tonal" color="success" class="pa-4">
                    <div class="text-overline text-medium-emphasis">Activos</div>
                    <div class="text-h4 font-weight-bold">{{ stats.active || 0 }}</div>
                </v-card>
            </v-col>
            <v-col cols="6" md="3">
                <v-card rounded="xl" variant="tonal" color="info" class="pa-4">
                    <div class="text-overline text-medium-emphasis">En Trial</div>
                    <div class="text-h4 font-weight-bold">{{ stats.trial || 0 }}</div>
                </v-card>
            </v-col>
            <v-col cols="6" md="3">
                <v-card rounded="xl" variant="tonal" color="warning" class="pa-4">
                    <div class="text-overline text-medium-emphasis">MRR Mensual</div>
                    <div class="text-h4 font-weight-bold">{{ formatMoney(stats.mrr) }}</div>
                </v-card>
            </v-col>
        </v-row>

        <!-- Main Card -->
        <v-card rounded="xl" elevation="0" border>
            <v-card-title class="d-flex align-center ga-3 pa-4">
                <v-icon icon="mdi-domain" color="primary" />
                <span class="text-h6">{{ tr('Clientes Médicos') }}</span>
                <v-spacer />
                <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" rounded="lg" @click="openCreate">
                    Nuevo Cliente
                </v-btn>
            </v-card-title>

            <v-divider />

            <v-card-text class="pa-4">
                <!-- Search + Filters -->
                <div class="d-flex flex-wrap align-center ga-3 mb-4">
                    <v-text-field
                        v-model="search"
                        placeholder="Buscar por nombre, razón social o email..."
                        prepend-inner-icon="mdi-magnify"
                        variant="outlined"
                        density="compact"
                        hide-details
                        clearable
                        rounded="lg"
                        style="max-width: 400px; min-width: 250px;"
                        @input="onSearchInput"
                        @click:clear="search = ''; applyFilters()"
                    />

                    <v-chip-group>
                        <v-chip
                            v-for="(label, key) in statusLabels"
                            :key="key"
                            :color="statusFilter === key ? statusColors[key] : undefined"
                            :variant="statusFilter === key ? 'flat' : 'outlined'"
                            size="small"
                            @click="onStatusFilter(key)"
                        >
                            {{ label }}
                        </v-chip>
                    </v-chip-group>

                    <v-select
                        v-model="planFilter"
                        :items="[
                            { title: tr('Todos los planes'), value: null },
                            { title: 'Free', value: 'free' },
                            { title: 'Basic', value: 'basic' },
                            { title: 'Professional', value: 'professional' },
                            { title: 'Enterprise', value: 'enterprise' },
                        ]"
                        variant="outlined"
                        density="compact"
                        hide-details
                        rounded="lg"
                        style="max-width: 200px;"
                        @update:model-value="applyFilters"
                    />
                </div>

                <!-- Data Table -->
                <v-data-table-server
                    :headers="headers"
                    :items="clients.data"
                    :items-length="clients.total"
                    :items-per-page="Number(clients.per_page)"
                    :page="clients.current_page"
                    hover
                    @update:options="onUpdateOptions"
                    @click:row="(e, { item }) => goToClient(item)"
                >
                    <template #item.display_name="{ item }">
                        <div>
                            <div class="font-weight-medium">{{ item.display_name }}</div>
                            <div class="text-caption text-medium-emphasis">{{ item.user?.email || item.email_contact }}</div>
                        </div>
                    </template>

                    <template #item.plan="{ item }">
                        <v-chip :color="planColors[item.plan]" size="small" variant="tonal">
                            {{ planLabels[item.plan] || item.plan }}
                        </v-chip>
                    </template>

                    <template #item.status="{ item }">
                        <v-chip :color="statusColors[item.status]" size="small" variant="flat">
                            {{ statusLabels[item.status] || item.status }}
                        </v-chip>
                    </template>

                    <template #item.monthly_rate="{ item }">
                        {{ formatMoney(item.monthly_rate) }}
                    </template>

                    <template #item.offices_count="{ item }">
                        <v-chip size="small" variant="text">
                            <v-icon start size="16">mdi-office-building</v-icon>
                            {{ item.offices_count || 0 }}
                        </v-chip>
                    </template>

                    <template #item.staff_count="{ item }">
                        <v-chip size="small" variant="text">
                            <v-icon start size="16">mdi-account-group</v-icon>
                            {{ item.staff_count || 0 }}
                        </v-chip>
                    </template>

                    <template #item.created_at="{ item }">
                        {{ formatDate(item.created_at) }}
                    </template>

                    <template #no-data>
                        <div class="text-center py-8">
                            <v-icon icon="mdi-domain" size="64" color="medium-emphasis" class="mb-4" />
                            <div class="text-h6 text-medium-emphasis">Sin clientes registrados</div>
                            <div class="text-body-2 text-medium-emphasis mb-4">Agrega tu primer cliente médico</div>
                            <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openCreate">
                                Nuevo Cliente
                            </v-btn>
                        </div>
                    </template>
                </v-data-table-server>
            </v-card-text>
        </v-card>

        <!-- Create Dialog -->
        <v-dialog v-model="dialogOpen" max-width="700" persistent>
            <v-card rounded="xl">
                <v-card-title class="text-h6 pa-4">
                    Nuevo Cliente Médico
                </v-card-title>
                <v-divider />
                <v-card-text class="pa-4">
                    <v-form @submit.prevent="submitCreate">
                        <v-row dense>
                            <v-col cols="12" md="6">
                                <v-text-field
                                    v-model="form.display_name"
                                    label="Nombre del cliente *"
                                    variant="outlined"
                                    :error-messages="form.errors.display_name"
                                />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-text-field
                                    v-model="form.business_name"
                                    label="Razón social"
                                    variant="outlined"
                                    :error-messages="form.errors.business_name"
                                />
                            </v-col>
                            <v-col cols="12" md="4">
                                <v-text-field
                                    v-model="form.rfc"
                                    label="RFC"
                                    variant="outlined"
                                    maxlength="13"
                                    :error-messages="form.errors.rfc"
                                />
                            </v-col>
                            <v-col cols="12" md="4">
                                <v-text-field
                                    v-model="form.phone"
                                    label="Teléfono"
                                    variant="outlined"
                                    :error-messages="form.errors.phone"
                                />
                            </v-col>
                            <v-col cols="12" md="4">
                                <v-text-field
                                    v-model="form.email_contact"
                                    label="Email de contacto"
                                    variant="outlined"
                                    type="email"
                                    :error-messages="form.errors.email_contact"
                                />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-text-field
                                    v-model="form.website"
                                    label="Sitio web"
                                    variant="outlined"
                                    :error-messages="form.errors.website"
                                />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-text-field
                                    v-model.number="form.user_id"
                                    label="User ID *"
                                    variant="outlined"
                                    type="number"
                                    :error-messages="form.errors.user_id"
                                />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-text-field
                                    v-model.number="form.organization_id"
                                    label="Organization ID *"
                                    variant="outlined"
                                    type="number"
                                    :error-messages="form.errors.organization_id"
                                />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-select
                                    v-model="form.plan"
                                    :items="['free', 'basic', 'professional', 'enterprise']"
                                    label="Plan *"
                                    variant="outlined"
                                    :error-messages="form.errors.plan"
                                />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-select
                                    v-model="form.status"
                                    :items="['active', 'inactive', 'suspended', 'trial']"
                                    label="Estado *"
                                    variant="outlined"
                                    :error-messages="form.errors.status"
                                />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-text-field
                                    v-model.number="form.monthly_rate"
                                    label="Tarifa mensual (MXN)"
                                    variant="outlined"
                                    type="number"
                                    prefix="$"
                                    :error-messages="form.errors.monthly_rate"
                                />
                            </v-col>
                            <v-col cols="12">
                                <v-textarea
                                    v-model="form.notes"
                                    label="Notas"
                                    variant="outlined"
                                    rows="2"
                                    :error-messages="form.errors.notes"
                                />
                            </v-col>
                        </v-row>
                    </v-form>
                </v-card-text>
                <v-divider />
                <v-card-actions class="pa-4">
                    <v-spacer />
                    <v-btn variant="text" @click="dialogOpen = false">Cancelar</v-btn>
                    <v-btn color="primary" variant="flat" :loading="form.processing" @click="submitCreate">
                        Crear Cliente
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </LayoutV2>
</template>

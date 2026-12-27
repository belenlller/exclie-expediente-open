<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    visible: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:visible']);

const searchQuery = ref('');

const routeExists = (name) => {
    if (!name) return false;
    try {
        if (typeof route === 'function') {
            if (typeof route().has === 'function') {
                return route().has(name);
            }
            route(name);
            return true;
        }
    } catch (_error) {
        return false;
    }
    return false;
};

const views = [
    {
        category: tr('Clínico'),
        icon: 'mdi-hospital-box',
        color: 'error',
        items: [
            { name: tr('Pacientes'), route: 'v2.patients.index', icon: 'mdi-account-group', desc: tr('Lista y gestión de pacientes') },
            { name: tr('Nuevo Paciente'), route: 'v2.patients.create', icon: 'mdi-account-plus', desc: tr('Registrar paciente nuevo') },
            { name: tr('Consultas'), route: 'v2.consultations.index', icon: 'mdi-stethoscope', desc: tr('Historial de consultas') },
            { name: tr('Agenda'), route: 'v2.clinical.agenda.index', icon: 'mdi-calendar', desc: tr('Calendario de citas') },
            { name: tr('Médicos'), route: 'v2.clinical.doctors.index', icon: 'mdi-doctor', desc: tr('Directorio médico') },
            { name: tr('Diagnósticos'), route: 'v2.clinical.diagnoses.index', icon: 'mdi-clipboard-list', desc: tr('Catálogo CIE-11') },
            { name: tr('Pendientes'), route: 'v2.consultations.pending-approval', icon: 'mdi-check-circle-outline', desc: tr('Consultas por aprobar') },
        ],
    },
    {
        category: tr('Administración'),
        icon: 'mdi-cog',
        color: 'primary',
        items: [
            { name: tr('Servicios'), route: 'v2.admin.services.index', icon: 'mdi-briefcase', desc: tr('Catálogo de servicios') },
            { name: tr('Recibos'), route: 'v2.admin.receipts.index', icon: 'mdi-receipt-text', desc: tr('Facturación y recibos') },
            { name: tr('Reportes'), route: 'v2.admin.reports.index', icon: 'mdi-chart-bar', desc: tr('Estadísticas e informes') },
            { name: tr('Plantillas'), route: 'v2.admin.templates.index', icon: 'mdi-file-document-edit', desc: tr('Diseño de documentos') },
        ],
    },
    {
        category: tr('Usuarios'),
        icon: 'mdi-account-multiple',
        color: 'success',
        items: [
            { name: tr('Lista de Usuarios'), route: 'v2.admin.users.index', icon: 'mdi-account-edit', desc: tr('Gestión de usuarios') },
            { name: tr('Invitar Médicos'), route: 'v2.invitations.index', icon: 'mdi-send', desc: tr('Envío de invitaciones') },
            { name: tr('Mensajes'), route: 'v2.messages.index', icon: 'mdi-email', desc: tr('Centro de mensajes') },
        ],
    },
    {
        category: tr('Sistema'),
        icon: 'mdi-wrench',
        color: 'secondary',
        items: [
            { name: tr('Debug del Sistema'), route: 'v2.admin.debug.index', icon: 'mdi-bug', desc: tr('Panel de diagnóstico') },
            { name: tr('Configuración'), route: 'v2.settings.index', icon: 'mdi-cog', desc: tr('Ajustes del sistema') },
            { name: tr('Catálogos'), route: 'v2.catalogs.mx-postal-codes.index', icon: 'mdi-book-open-variant', desc: tr('Códigos postales') },
            { name: tr('Estados'), route: 'v2.catalogs.mx-states.index', icon: 'mdi-map', desc: tr('Estados de México') },
        ],
    },
    {
        category: tr('Portal'),
        icon: 'mdi-cellphone',
        color: 'warning',
        items: [
            { name: tr('Mi Portal'), route: 'v2.portal.index', icon: 'mdi-card-account-details', desc: tr('Portal del paciente') },
            { name: tr('Compartidos'), route: 'v2.patient-shares.doctor-index', icon: 'mdi-share-variant', desc: tr('Pacientes compartidos') },
        ],
    },
];

const availableViews = computed(() => {
    return views
        .map((category) => ({
            ...category,
            items: category.items.filter((item) => routeExists(item.route)),
        }))
        .filter((category) => category.items.length > 0);
});

const filteredViews = computed(() => {
    if (!searchQuery.value) return availableViews.value;
    const query = searchQuery.value.toLowerCase();
    return availableViews.value.map(category => ({
        ...category,
        items: category.items.filter(item =>
            item.name.toLowerCase().includes(query) ||
            item.desc.toLowerCase().includes(query)
        ),
    })).filter(category => category.items.length > 0);
});

function navigateTo(item) {
    emit('update:visible', false);
    searchQuery.value = '';
    router.visit(route(item.route, item.params || {}));
}

function onClose() {
    emit('update:visible', false);
    searchQuery.value = '';
}
</script>

<template>
    <v-dialog
        :model-value="visible"
        @update:model-value="onClose"
        max-width="900"
        scrollable
    >
        <v-card rounded="xl">
            <v-card-title class="d-flex align-center ga-2 pa-4">
                <v-icon>mdi-rocket-launch</v-icon>
                <span>Acceso Rápido — Todas las Vistas</span>
                <v-spacer />
                <v-btn icon variant="text" size="small" @click="onClose">
                    <v-icon>mdi-close</v-icon>
                </v-btn>
            </v-card-title>

            <v-card-text class="pa-4 pt-0">
                <v-text-field
                    v-model="searchQuery"
                    prepend-inner-icon="mdi-magnify"
                    placeholder="Buscar vista..."
                    variant="outlined"
                    density="compact"
                    hide-details
                    autofocus
                    class="mb-4"
                />

                <div v-if="filteredViews.length > 0" class="d-flex flex-wrap ga-4">
                    <v-card
                        v-for="category in filteredViews"
                        :key="category.category"
                        variant="outlined"
                        rounded="lg"
                        style="flex: 1 1 400px; min-width: 300px;"
                    >
                        <v-card-title class="text-subtitle-1 d-flex align-center ga-2 pa-3" :class="`text-${category.color}`">
                            <v-icon :icon="category.icon" size="20" />
                            <span>{{ category.category }}</span>
                            <v-spacer />
                            <v-chip size="x-small" variant="tonal">{{ category.items.length }}</v-chip>
                        </v-card-title>

                        <v-divider />

                        <v-list density="compact" nav>
                            <v-list-item
                                v-for="item in category.items"
                                :key="item.name"
                                :prepend-icon="item.icon"
                                :title="item.name"
                                :subtitle="item.desc"
                                @click="navigateTo(item)"
                            >
                                <template #append>
                                    <v-icon size="14" color="medium-emphasis">mdi-chevron-right</v-icon>
                                </template>
                            </v-list-item>
                        </v-list>
                    </v-card>
                </div>

                <div v-else class="text-center py-8">
                    <v-icon size="48" color="medium-emphasis" class="mb-3">mdi-magnify</v-icon>
                    <p class="text-body-1 text-medium-emphasis">No se encontraron vistas para "{{ searchQuery }}"</p>
                </div>
            </v-card-text>
        </v-card>
    </v-dialog>
</template>

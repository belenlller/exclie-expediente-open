<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { useSnackbar } from '@/composables/useSnackbar';
import axios from 'axios';
import { matchesSearch } from '@/Utils/searchText';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    templates: { type: Array, default: () => [] },
});

const snackbar = useSnackbar();
const search = ref('');

const headers = [
    { title: tr('Nombre'), key: 'name', sortable: true },
    { title: tr('Método'), key: 'render_method', sortable: true, align: 'center' },
    { title: tr('Campos'), key: 'total_fields', sortable: true, align: 'center' },
    { title: tr('Progreso'), key: 'progress', sortable: false, align: 'center' },
    { title: tr('Verificados'), key: 'verified_fields', sortable: true, align: 'center' },
    { title: tr('Activa'), key: 'is_active', sortable: true, align: 'center' },
    { title: tr('Acciones'), key: 'actions', sortable: false, align: 'end' },
];

// Filtro local sin distinguir acentos (el de Vuetify sí los distingue), sobre las mismas columnas
// que buscaba el `:search` de Vuetify: todas las de la tabla.
const searchKeys = headers.map(h => h.key).filter(k => k !== 'actions');
const items = computed(() => (props.templates || []).filter(t => matchesSearch(search.value, searchKeys.map(k => t[k]))));

function methodColor(method) {
    if (method === 'pypdf') return 'primary';
    if (method === 'browsershot') return 'warning';
    return 'grey';
}

function progressColor(t) {
    if (!t.total_fields) return 'grey';
    if (t.verified_fields === t.total_fields) return 'success';
    if (t.mapped_fields > 0) return 'warning';
    return 'error';
}

function progressPercent(t) {
    if (!t.total_fields) return 0;
    return Math.round((t.mapped_fields / t.total_fields) * 100);
}

function goToShow(template) {
    router.visit(route('v2.admin.insurance-templates.show', template.id));
}

async function toggleActive(template) {
    try {
        await axios.post(route('v2.admin.insurance-templates.toggle-active', template.id));
        template.is_active = !template.is_active;
        snackbar.success(`Template ${template.is_active ? 'activado' : 'desactivado'}`);
    } catch (e) {
        snackbar.error(tr('Error al cambiar el estado'));
    }
}
</script>

<template>
    <Head title="Templates Aseguradoras" />

    <LayoutV2>
        <template #title>Templates Aseguradoras</template>

        <v-card class="pa-4 mb-4" variant="flat">
            <div class="d-flex align-center justify-space-between flex-wrap ga-3">
                <div>
                    <h2 class="text-h5 font-weight-bold mb-1">
                        <v-icon icon="mdi-file-certificate-outline" class="me-2" />
                        Templates de Aseguradoras
                    </h2>
                    <p class="text-body-2 text-medium-emphasis mb-0">
                        Administra el mapeo de campos PDF a conceptos clínicos para cada aseguradora.
                    </p>
                </div>
                <v-text-field
                    v-model="search"
                    prepend-inner-icon="mdi-magnify"
                    placeholder="Buscar template..."
                    variant="outlined"
                    density="compact"
                    hide-details
                    rounded
                    style="max-width: 320px;"
                />
            </div>
        </v-card>

        <v-card variant="flat">
            <v-data-table
                :headers="headers"
                :items="items"
                items-per-page="25"
                hover
                no-data-text="No hay templates registrados"
            >
                <template #item.name="{ item }">
                    <a
                        href="#"
                        class="text-primary font-weight-medium text-decoration-none"
                        @click.prevent="goToShow(item)"
                    >
                        {{ item.name }}
                    </a>
                </template>

                <template #item.render_method="{ item }">
                    <v-chip
                        size="small"
                        :color="methodColor(item.render_method)"
                        variant="tonal"
                    >
                        {{ item.render_method }}
                    </v-chip>
                </template>

                <template #item.total_fields="{ item }">
                    <span class="text-body-2">{{ item.total_fields }}</span>
                </template>

                <template #item.progress="{ item }">
                    <div class="d-flex align-center ga-2" style="min-width: 180px;">
                        <v-progress-linear
                            :model-value="progressPercent(item)"
                            :color="progressColor(item)"
                            height="8"
                            rounded
                        />
                        <span class="text-caption text-no-wrap">
                            {{ item.mapped_fields }}/{{ item.total_fields }}
                        </span>
                    </div>
                </template>

                <template #item.verified_fields="{ item }">
                    <v-chip
                        v-if="item.total_fields > 0 && item.verified_fields === item.total_fields"
                        size="small"
                        color="success"
                        variant="tonal"
                        prepend-icon="mdi-check-all"
                    >
                        {{ item.verified_fields }}
                    </v-chip>
                    <span v-else class="text-body-2">
                        {{ item.verified_fields }}
                    </span>
                </template>

                <template #item.is_active="{ item }">
                    <v-switch
                        :model-value="item.is_active"
                        color="primary"
                        density="compact"
                        hide-details
                        inset
                        @update:model-value="toggleActive(item)"
                    />
                </template>

                <template #item.actions="{ item }">
                    <v-btn
                        icon="mdi-pencil"
                        variant="text"
                        size="small"
                        color="primary"
                        @click="goToShow(item)"
                    >
                        <v-icon>mdi-pencil</v-icon>
                        <v-tooltip activator="parent" location="top">Editar mapeos</v-tooltip>
                    </v-btn>
                </template>
            </v-data-table>
        </v-card>
    </LayoutV2>
</template>

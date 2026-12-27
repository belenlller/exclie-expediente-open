<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { Head } from '@inertiajs/vue3'
import { ref } from 'vue'
import { useSnackbar } from '@/composables/useSnackbar'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

const snackbar = useSnackbar()

const search = ref('')
const results = ref([])
const loading = ref(false)
const dialogOpen = ref(false)
const saving = ref(false)

const form = ref({
    code: '',
    description: '',
    code_system: 'custom',
})

const codeSystemOptions = [
    { title: tr('CIE-11'), value: 'cie11' },
    { title: tr('CIE-10'), value: 'cie10' },
    { title: trEn('diagnostico')('Personal'), value: 'custom' },
]

let searchTimeout = null

// El buscador regresa `type` (CIE10, CIE11, PERSONAL), no `code_system`.
function systemLabel(item) {
    if (item.type === 'PERSONAL') return trEn('diagnostico')('Personal')
    if (item.type === 'CIE10') return tr('CIE-10')
    if (item.type === 'CIE11') return tr('CIE-11')
    return item.type || 'CIE'
}

function onSearch(query) {
    clearTimeout(searchTimeout)
    const q = (query || '').trim()
    if (q.length < 2) { results.value = []; return }

    searchTimeout = setTimeout(() => {
        loading.value = true
        // La ruta vive en el grupo `clinical.` y responde { results, count, query, fallback }.
        axios.get(route('clinical.medical-catalogs.search'), { params: { q } })
            .then(response => { results.value = response.data?.results || [] })
            .catch(() => { results.value = [] })
            .finally(() => { loading.value = false })
    }, 300)
}

function openCreate() {
    form.value = { code: '', description: '', code_system: 'custom' }
    dialogOpen.value = true
}

function saveCustom() {
    if (!form.value.description.trim()) {
        snackbar.showError(tr('La descripcion es obligatoria'))
        return
    }
    saving.value = true
    axios.post(route('clinical.medical-catalogs.store'), form.value)
        .then(() => {
            snackbar.showSuccess(tr('Diagnostico creado'))
            dialogOpen.value = false
            if (search.value) onSearch(search.value)
        })
        .catch(error => {
            snackbar.showError(error.response?.data?.message || tr('Error al crear diagnostico'))
        })
        .finally(() => { saving.value = false })
}
</script>

<template>
    <Head title="Diagnosticos CIE-11" />

    <LayoutV2 title="Diagnosticos">
        <template #breadcrumbs>
            <span style="font-weight: 500;">Catalogo de Diagnosticos CIE-11</span>
        </template>

        <div style="max-width: 1000px; margin: 0 auto;">
            <div class="d-flex align-center justify-space-between mb-4">
                <p class="text-body-2 text-medium-emphasis">
                    Busca diagnosticos CIE-11 o agrega diagnosticos personalizados.
                </p>
                <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openCreate">
                    Nuevo Diagnostico
                </v-btn>
            </div>

            <v-card rounded="xl" elevation="0" border class="pa-4">
                <v-text-field
                    v-model="search"
                    placeholder="Buscar por codigo o descripcion (min. 2 caracteres)..."
                    variant="outlined"
                    density="compact"
                    prepend-inner-icon="mdi-magnify"
                    hide-details
                    clearable
                    class="mb-4"
                    :loading="loading"
                    @update:model-value="onSearch"
                />

                <EmptyState
                    v-if="results.length === 0 && !loading && !search"
                    icon="mdi-medical-bag"
                    title="Buscar diagnosticos"
                    subtitle="Escribe un codigo o descripcion para buscar en el catalogo CIE-11."
                />

                <EmptyState
                    v-else-if="results.length === 0 && !loading && search && search.length >= 2"
                    icon="mdi-magnify-close"
                    title="Sin resultados"
                    subtitle="No se encontraron diagnosticos para tu busqueda."
                />

                <v-table v-else-if="results.length > 0" hover>
                    <thead>
                        <tr>
                            <th style="width: 140px;">Codigo</th>
                            <th>Descripcion</th>
                            <th style="width: 120px;">Sistema</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(item, idx) in results" :key="item.id ?? idx">
                            <td>
                                <v-chip size="small" variant="tonal" color="primary">{{ item.code || '—' }}</v-chip>
                            </td>
                            <td class="text-body-2">{{ item.description }}</td>
                            <td>
                                <v-chip size="x-small" variant="flat" :color="item.type === 'PERSONAL' ? 'warning' : 'info'">
                                    {{ systemLabel(item) }}
                                </v-chip>
                            </td>
                        </tr>
                    </tbody>
                </v-table>
            </v-card>
        </div>

        <!-- Create Dialog -->
        <v-dialog v-model="dialogOpen" max-width="500" persistent>
            <v-card rounded="xl">
                <v-card-title class="text-h6">Nuevo Diagnostico</v-card-title>
                <v-card-text class="pa-4">
                    <v-select
                        v-model="form.code_system"
                        :items="codeSystemOptions"
                        item-title="title"
                        item-value="value"
                        label="Sistema de codificacion"
                        variant="outlined"
                        density="compact"
                        class="mb-3"
                    />
                    <v-text-field
                        v-model="form.code"
                        label="Codigo (opcional)"
                        variant="outlined"
                        density="compact"
                        placeholder="ej. BA00"
                        class="mb-3"
                    />
                    <v-textarea
                        v-model="form.description"
                        label="Descripcion *"
                        variant="outlined"
                        density="compact"
                        rows="3"
                    />
                </v-card-text>
                <v-card-actions class="pa-4 pt-0">
                    <v-spacer />
                    <v-btn variant="text" @click="dialogOpen = false">Cancelar</v-btn>
                    <v-btn color="primary" variant="flat" :loading="saving" @click="saveCustom">Guardar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </LayoutV2>
</template>

<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useServerSearch } from '@/composables/useServerSearch'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    files: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
})

const snackbar = useSnackbar()
const confirmDialog = useConfirmDialog()
const page = usePage()

// La búsqueda va al servidor (nombre del archivo), con la paginación.
const { search, loading: searching, goToPage } = useServerSearch({
    routeName: 'v2.files.index',
    initial: props.filters?.search || '',
    only: ['files', 'filters'],
})
const hasSearch = computed(() => Boolean(props.filters?.search))
const uploading = ref(false)
const uploadProgress = ref(0)
const fileInput = ref(null)

const rows = computed(() => props.files?.data || [])

function humanSize(bytes) {
    if (!bytes && bytes !== 0) return '—'
    const units = ['B', 'KB', 'MB', 'GB']
    let n = bytes
    let i = 0
    while (n >= 1024 && i < units.length - 1) { n /= 1024; i++ }
    return `${n.toFixed(i === 0 ? 0 : 1)} ${units[i]}`
}

function iconFor(file) {
    if (file.extension === 'pdf') return 'mdi-file-pdf-box'
    if (file.extension === 'dcm') return 'mdi-file-image'
    if ((file.mime_type || '').startsWith('image/')) return 'mdi-image'
    return 'mdi-file-document-outline'
}

function iconColor(file) {
    if (file.extension === 'pdf') return 'error'
    if ((file.mime_type || '').startsWith('image/')) return 'info'
    return 'grey'
}

function formatDate(dateString) {
    if (!dateString) return '—'
    return new Date(dateString).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' })
}

async function uploadFile(file) {
    if (!file) return
    uploading.value = true
    uploadProgress.value = 0

    const formData = new FormData()
    formData.append('file', file)

    try {
        await axios.post(route('files.store'), formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
            onUploadProgress: (evt) => {
                if (evt.total) uploadProgress.value = Math.round((evt.loaded / evt.total) * 100)
            },
        })
        snackbar.showSuccess(tr('Archivo subido'))
        router.reload({ only: ['files'] })
    } catch {
        snackbar.showError(tr('Error al subir archivo'))
    } finally {
        uploading.value = false
        uploadProgress.value = 0
    }
}

function onFileInputChange(e) {
    const file = e.target.files?.[0]
    if (file) uploadFile(file)
    e.target.value = ''
}

function onDrop(e) {
    e.preventDefault()
    const file = e.dataTransfer?.files?.[0]
    if (file) uploadFile(file)
}

function onDragOver(e) {
    e.preventDefault()
}

async function onPaste(e) {
    const items = e.clipboardData?.items || []
    for (const item of items) {
        if (item.kind === 'file') {
            const file = item.getAsFile()
            if (file) { await uploadFile(file); return }
        }
    }
}

async function deleteFile(file) {
    const ok = await confirmDialog.confirm({
        message: tr`¿Eliminar "${file.original_name}"?`,
    })
    if (!ok) return
    router.delete(route('files.destroy', file.id), {
        preserveScroll: true,
        onSuccess: () => {
            snackbar.showSuccess(tr('Archivo eliminado'))
            router.reload({ only: ['files'] })
        },
    })
}

function downloadFile(file) {
    window.open(route('files.download', file.id), '_blank')
}

onMounted(() => { window.addEventListener('paste', onPaste) })
onBeforeUnmount(() => { window.removeEventListener('paste', onPaste) })
</script>

<template>
    <Head title="Archivos" />

    <LayoutV2 title="Archivos">
        <template #breadcrumbs>
            <span style="font-weight: 500;">Gestion de Archivos</span>
        </template>

        <div style="max-width: 1200px; margin: 0 auto;">
            <!-- Header -->
            <div class="d-flex align-center justify-space-between mb-4 flex-wrap ga-2">
                <p class="text-body-2 text-medium-emphasis">
                    Gestiona documentos, imagenes y archivos DICOM.
                </p>
                <div>
                    <input ref="fileInput" type="file" hidden @change="onFileInputChange" />
                    <v-btn color="primary" variant="flat" prepend-icon="mdi-upload" @click="fileInput?.click()">
                        Subir Archivo
                    </v-btn>
                </div>
            </div>

            <!-- Content -->
            <v-card rounded="xl" elevation="0" border class="pa-4" @drop="onDrop" @dragover="onDragOver">
                <div class="d-flex align-center ga-3 mb-4 flex-wrap">
                    <v-text-field
                        v-model="search"
                        placeholder="Buscar archivos..."
                        variant="outlined"
                        density="compact"
                        prepend-inner-icon="mdi-magnify"
                        hide-details
                        clearable
                        :loading="searching"
                        style="max-width: 360px;"
                    />
                    <p class="text-caption text-medium-emphasis">
                        Arrastra, pega desde portapapeles, o usa el boton Subir.
                    </p>
                </div>

                <v-progress-linear v-if="uploading" :model-value="uploadProgress" color="primary" height="6" rounded class="mb-4" />

                <EmptyState
                    v-if="rows.length === 0 && hasSearch"
                    icon="mdi-magnify-close"
                    title="Sin resultados"
                    :subtitle="`Ningún archivo coincide con «${filters.search}».`"
                />

                <EmptyState
                    v-else-if="rows.length === 0"
                    icon="mdi-file-upload-outline"
                    title="Aun no hay archivos"
                    subtitle="Sube un PDF o imagen para previsualizarlo aqui."
                />

                <v-table v-else hover>
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th style="width: 120px;">Tipo</th>
                            <th style="width: 100px;">Tamano</th>
                            <th style="width: 160px;">Fecha</th>
                            <th style="width: 160px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="file in rows" :key="file.id">
                            <td>
                                <div class="d-flex align-center ga-2">
                                    <v-icon :icon="iconFor(file)" :color="iconColor(file)" size="20" />
                                    <span class="text-body-2 text-truncate" style="max-width: 300px;">{{ file.original_name }}</span>
                                </div>
                            </td>
                            <td class="text-body-2 text-medium-emphasis">{{ file.mime_type || '—' }}</td>
                            <td class="text-body-2">{{ humanSize(file.size_bytes) }}</td>
                            <td class="text-body-2">{{ formatDate(file.created_at) }}</td>
                            <td>
                                <v-btn icon="mdi-download" size="small" variant="text" color="primary" @click="downloadFile(file)" />
                                <v-btn icon="mdi-delete" size="small" variant="text" color="error" @click="deleteFile(file)" />
                            </td>
                        </tr>
                    </tbody>
                </v-table>

                <div v-if="files.last_page > 1" class="d-flex align-center justify-space-between flex-wrap ga-2 mt-3">
                    <span class="text-caption text-medium-emphasis">
                        {{ files.from }} a {{ files.to }} de {{ files.total }}
                    </span>
                    <div class="d-flex ga-1">
                        <v-btn size="small" variant="text" prepend-icon="mdi-chevron-left" :disabled="files.current_page <= 1" @click="goToPage(files.current_page - 1)">Anterior</v-btn>
                        <v-btn size="small" variant="text" append-icon="mdi-chevron-right" :disabled="files.current_page >= files.last_page" @click="goToPage(files.current_page + 1)">Siguiente</v-btn>
                    </div>
                </div>
            </v-card>
        </div>
    </LayoutV2>
</template>

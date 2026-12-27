<script setup>
/**
 * Estudio de imagen: importar una liga de PACS en línea o subir un ZIP de DICOM por partes con
 * seguimiento del procesamiento. Es el mismo formulario que vivía dentro de la pestaña Radiología de
 * Show.vue, movido aquí sin cambiar rutas ni reglas para usarlo también desde «Agregar al expediente».
 */
import { ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    patientId: { type: [Number, String], required: true },
    consultationOptions: { type: Array, default: () => [] },
    archivoInicial: { type: Object, default: null },
    ligaInicial: { type: String, default: '' },
    sinMarco: { type: Boolean, default: false },
})

const emit = defineEmits(['subido', 'importado', 'subiendo'])

const snackbar = useSnackbar()

// --- Liga de PACS ---
const pacsLink = ref('')
const pacsConsultationId = ref(null)
const importingPacs = ref(false)

watch(() => props.ligaInicial, (v) => { if (v) pacsLink.value = v }, { immediate: true })

function importPacs() {
    if (!pacsLink.value) return
    importingPacs.value = true
    router.post(route('clinical.patients.pacs.import', props.patientId), {
        pacs_url: pacsLink.value,
        consultation_id: pacsConsultationId.value || undefined,
    }, {
        preserveScroll: true,
        onSuccess: (page) => {
            const flash = page.props?.flash || {}
            if (flash.success) {
                snackbar.showSuccess(flash.success, 5000)
            } else if (flash.error) {
                snackbar.showError(flash.error, 6000)
            } else {
                snackbar.showInfo(tr('Solicitud enviada. Revisa los estudios en unos minutos.'))
            }
            pacsLink.value = ''
            emit('importado', { ok: !flash.error })
        },
        onError: (errors) => {
            snackbar.showError(errors?.pacs_url || tr('Error al importar el enlace.'), 5000)
        },
        onFinish: () => {
            importingPacs.value = false
        },
    })
}

// --- ZIP de DICOM por partes ---
const dicomConsultationId = ref(null)
const dicomZipFile = ref(null)
const dicomUpload = ref({ inProgress: false, progress: 0, statusText: '', error: '', uploadUuid: '' })
const DICOM_CHUNK_SIZE = 2 * 1024 * 1024 // 2MB (compatible con upload_max_filesize=2M default de PHP)
const DICOM_MAX_CONCURRENT_CHUNKS = 3
const DICOM_CHUNK_MAX_RETRIES = 3

watch(() => props.archivoInicial, (archivo) => {
    if (archivo instanceof File) dicomZipFile.value = archivo
}, { immediate: true })

watch(() => dicomUpload.value.inProgress, (v) => emit('subiendo', v))

function onDicomZipSelected(value) {
    dicomZipFile.value = Array.isArray(value) ? (value[0] || null) : (value || null)
    dicomUpload.value.error = ''
}

function removeDicomFile() {
    dicomZipFile.value = null
}

function formatBytes(bytes) {
    if (bytes === 0) return '0 B'
    const k = 1024
    const sizes = ['B', 'KB', 'MB', 'GB']
    const i = Math.floor(Math.log(bytes) / Math.log(k))
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i]
}

async function uploadSingleChunk(file, uploadUuid, chunkIndex, totalChunks) {
    const start = chunkIndex * DICOM_CHUNK_SIZE
    const end = Math.min(file.size, start + DICOM_CHUNK_SIZE)
    const formData = new FormData()
    formData.append('upload_uuid', uploadUuid)
    formData.append('chunk_index', String(chunkIndex))
    formData.append('chunk', file.slice(start, end), `${file.name}.part.${chunkIndex}`)

    for (let attempt = 1; attempt <= DICOM_CHUNK_MAX_RETRIES; attempt++) {
        try {
            await axios.post(route('clinical.patients.pacs.upload.chunk', props.patientId), formData, {
                headers: { 'Content-Type': 'multipart/form-data' },
            })
            return
        } catch (err) {
            if (attempt === DICOM_CHUNK_MAX_RETRIES) {
                throw new Error(tr`Chunk ${chunkIndex + 1}/${totalChunks} falló después de ${DICOM_CHUNK_MAX_RETRIES} intentos: ${err?.response?.data?.error || err.message}`)
            }
            await new Promise((r) => setTimeout(r, 1000 * attempt))
        }
    }
}

async function uploadDicomChunked() {
    if (!dicomZipFile.value) {
        dicomUpload.value.error = tr('Selecciona un archivo ZIP DICOM.')
        return
    }

    const file = dicomZipFile.value
    const totalChunks = Math.ceil(file.size / DICOM_CHUNK_SIZE)
    dicomUpload.value = { inProgress: true, progress: 0, statusText: tr('Inicializando carga...'), error: '', uploadUuid: '' }

    try {
        const initResponse = await axios.post(route('clinical.patients.pacs.upload.init', props.patientId), {
            file_name: file.name,
            mime_type: file.type || 'application/zip',
            size_bytes: file.size,
            total_chunks: totalChunks,
            consultation_id: dicomConsultationId.value || undefined,
        })

        const uploadUuid = initResponse?.data?.upload_uuid
        if (!uploadUuid) throw new Error(tr('No se recibió upload_uuid del servidor.'))
        dicomUpload.value.uploadUuid = uploadUuid

        // Tres partes a la vez, con avance y tiempo restante.
        let completedChunks = 0
        const uploadStartTime = Date.now()
        const queue = Array.from({ length: totalChunks }, (_, i) => i)

        async function worker() {
            while (queue.length > 0) {
                const idx = queue.shift()
                if (idx === undefined) break
                await uploadSingleChunk(file, uploadUuid, idx, totalChunks)
                completedChunks++
                const pct = Math.floor((completedChunks / totalChunks) * 100)
                const bytesUploaded = completedChunks * DICOM_CHUNK_SIZE
                const elapsedMs = Date.now() - uploadStartTime
                const speedBps = bytesUploaded / (elapsedMs / 1000)
                const remainingBytes = file.size - Math.min(bytesUploaded, file.size)
                const etaSeconds = speedBps > 0 ? Math.ceil(remainingBytes / speedBps) : 0
                const etaText = etaSeconds > 60 ? tr`~${Math.ceil(etaSeconds / 60)} min restantes` : tr`~${etaSeconds}s restantes`
                dicomUpload.value.progress = pct
                dicomUpload.value.statusText = tr`Subiendo: ${pct}% — ${formatBytes(Math.min(bytesUploaded, file.size))} de ${formatBytes(file.size)} — ${etaText}`
            }
        }

        await Promise.all(Array.from({ length: DICOM_MAX_CONCURRENT_CHUNKS }, () => worker()))

        dicomUpload.value.statusText = tr('Finalizando carga y enviando a procesamiento DICOM...')
        await axios.post(route('clinical.patients.pacs.upload.complete', props.patientId), { upload_uuid: uploadUuid })
        await pollRadiologyUploadStatus(uploadUuid, file.size)
    } catch (error) {
        console.error('Chunk upload error:', error?.message)
        dicomUpload.value.error = error?.response?.data?.error || error?.message || tr('Error durante la carga DICOM.')
        dicomUpload.value.inProgress = false
    }
}

async function pollRadiologyUploadStatus(uploadUuid, fileSizeBytes = 0) {
    // Polling timeout proporcional: mínimo 10 min, +10 min por cada GB, máximo 40 min
    const fileSizeGb = fileSizeBytes / (1024 * 1024 * 1024)
    const maxMinutes = Math.min(40, Math.max(10, Math.ceil(10 + fileSizeGb * 10)))
    const pollIntervalMs = 3000
    const maxAttempts = Math.ceil((maxMinutes * 60 * 1000) / pollIntervalMs)
    let attempts = 0

    dicomUpload.value.statusText = tr`Procesando estudio en servidor (puede tomar hasta ${maxMinutes} min)...`

    while (attempts < maxAttempts) {
        await new Promise((resolve) => setTimeout(resolve, pollIntervalMs))
        attempts++

        const response = await axios.get(route('clinical.patients.pacs.upload.status', { patient: props.patientId, uploadUuid }))
        const upload = response?.data?.upload
        if (!upload) continue

        const status = upload.status
        if (status === 'completed' || status === 'partial_no_pacs') {
            dicomUpload.value.progress = 100
            dicomUpload.value.statusText = status === 'completed'
                ? tr('Procesamiento completado. Actualizando estudios...')
                : tr('ZIP guardado, visor local listo. PACS no respondió — sin acceso a Healthcare API.')
            dicomUpload.value.inProgress = false
            dicomZipFile.value = null
            emit('subido', { status })
            return
        }
        if (status === 'partial_no_gcs') {
            throw new Error(upload.error_message || tr('No se pudo guardar el estudio en el almacenamiento de expedientes de Exclie. Reintenta en unos minutos.'))
        }
        if (status === 'failed') {
            throw new Error(upload.error_message || tr('Falló el procesamiento del estudio DICOM.'))
        }

        const elapsed = Math.floor((attempts * pollIntervalMs) / 60000)
        dicomUpload.value.statusText = tr`Procesando en servidor... ${elapsed} min transcurridos`
    }

    throw new Error(tr`Timeout (${maxMinutes} min) esperando el procesamiento DICOM. Puedes refrescar manualmente.`)
}
</script>

<template>
    <div>
        <!-- Liga de PACS en línea -->
        <div class="subir-bloque" :class="{ 'subir-bloque--marco': !sinMarco }">
            <h3 class="text-subtitle-2 font-weight-medium mb-2 d-flex align-center ga-2">
                <v-icon size="small">mdi-cloud-download</v-icon>
                Importar desde PACS en línea (Eva, Eden, etc.)
            </h3>
            <div class="d-flex ga-2 mb-3">
                <v-text-field
                    v-model="pacsLink"
                    variant="outlined"
                    density="compact"
                    hide-details
                    class="flex-grow-1"
                    placeholder="https://pacs.evacenter.com/v2/mobile_viewer/..."
                    aria-label="Liga del visor PACS"
                />
                <v-btn color="primary" variant="flat" prepend-icon="mdi-download" size="small" :loading="importingPacs" :disabled="!pacsLink" @click="importPacs">Importar</v-btn>
            </div>
            <v-autocomplete
                v-model="pacsConsultationId"
                :items="consultationOptions"
                label="Consulta relacionada (opcional)"
                variant="outlined"
                density="compact"
                clearable
                hide-details
                prepend-inner-icon="mdi-stethoscope"
                no-data-text="Sin consultas"
            />
        </div>

        <!-- ZIP de DICOM -->
        <div class="subir-bloque" :class="{ 'subir-bloque--marco': !sinMarco }">
            <h3 class="text-subtitle-2 font-weight-medium mb-2 d-flex align-center ga-2">
                <v-icon size="small">mdi-upload</v-icon>
                Subir archivo DICOM (.zip)
            </h3>
            <div class="d-flex flex-column flex-sm-row align-sm-center ga-3">
                <v-file-input
                    accept=".zip,application/zip,application/x-zip-compressed"
                    variant="outlined"
                    density="compact"
                    hide-details
                    label="Archivo ZIP DICOM"
                    prepend-icon="mdi-folder-zip-outline"
                    :disabled="dicomUpload.inProgress"
                    :model-value="dicomZipFile"
                    class="flex-grow-1"
                    @update:model-value="onDicomZipSelected"
                />
                <div class="d-flex ga-2">
                    <v-btn color="primary" variant="flat" prepend-icon="mdi-upload" size="small" :loading="dicomUpload.inProgress" :disabled="!dicomZipFile || dicomUpload.inProgress" @click="uploadDicomChunked">Subir</v-btn>
                    <v-btn variant="tonal" prepend-icon="mdi-close" size="small" :disabled="dicomUpload.inProgress" @click="removeDicomFile">Limpiar</v-btn>
                </div>
            </div>
            <div v-if="dicomUpload.inProgress || dicomUpload.statusText" class="mt-3">
                <v-progress-linear v-if="dicomUpload.inProgress" :model-value="dicomUpload.progress" color="primary" rounded height="8" striped />
                <div class="mt-1 text-caption text-medium-emphasis">{{ dicomUpload.statusText }}</div>
            </div>
            <v-alert v-if="dicomUpload.error" type="error" variant="tonal" density="compact" class="mt-2">{{ dicomUpload.error }}</v-alert>
            <v-autocomplete
                v-model="dicomConsultationId"
                :items="consultationOptions"
                label="Consulta relacionada (opcional)"
                variant="outlined"
                density="compact"
                clearable
                hide-details
                prepend-inner-icon="mdi-stethoscope"
                no-data-text="Sin consultas"
                class="mt-3"
            />
            <div class="mt-1 text-caption text-medium-emphasis">Máximo 2GB por archivo ZIP DICOM. Se almacena de forma segura en la infraestructura de Exclie.</div>
        </div>
    </div>
</template>

<style scoped>
.subir-bloque { margin-bottom: 20px; }
.subir-bloque--marco { border: 1px solid rgb(var(--v-theme-outline-variant)); border-radius: 8px; padding: 16px; }
</style>

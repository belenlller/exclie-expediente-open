<script setup>
/**
 * Subida de un registro de bioseñales por partes (init → chunks → complete). Es el mismo formulario
 * que vivía dentro de la pestaña Bioseñales de Show.vue, movido aquí sin cambiar rutas ni reglas para
 * usarlo también desde «Agregar al expediente».
 */
import { ref, computed, watch } from 'vue'
import axios from 'axios'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    patientId: { type: [Number, String], required: true },
    consultationOptions: { type: Array, default: () => [] },
    archivoInicial: { type: Object, default: null },
    sinMarco: { type: Boolean, default: false },
})

const emit = defineEmits(['subido', 'subiendo'])

const biosignalFiles = ref(null)
const biosignalUploading = ref(false)
const biosignalUploadError = ref('')
const biosignalSpecialty = ref('')
const biosignalConsultationId = ref(null)
const biosignalUploadProgress = ref(0)
const BIOSIGNAL_CHUNK_SIZE = 2 * 1024 * 1024 // 2MB por chunk (dentro del límite de PHP)

watch(() => props.archivoInicial, (archivo) => {
    if (archivo instanceof File) biosignalFiles.value = archivo
}, { immediate: true })

watch(biosignalUploading, (v) => emit('subiendo', v))

const biosignalFileReady = computed(() => biosignalFiles.value instanceof File)

async function uploadBiosignal() {
    const file = biosignalFiles.value
    if (!(file instanceof File)) return

    biosignalUploading.value = true
    biosignalUploadError.value = ''
    biosignalUploadProgress.value = 0

    const totalChunks = Math.ceil(file.size / BIOSIGNAL_CHUNK_SIZE)

    try {
        // Paso 1: Inicializar upload
        const initResponse = await axios.post(
            route('clinical.patients.biosignals.upload.init', props.patientId),
            {
                file_name: file.name,
                size_bytes: file.size,
                total_chunks: totalChunks,
                specialty: biosignalSpecialty.value || undefined,
                consultation_id: biosignalConsultationId.value || undefined,
            },
        )

        const { upload_uuid, study_id } = initResponse.data

        // Paso 2: Enviar chunks
        for (let i = 0; i < totalChunks; i++) {
            const start = i * BIOSIGNAL_CHUNK_SIZE
            const end = Math.min(file.size, start + BIOSIGNAL_CHUNK_SIZE)
            const chunkForm = new FormData()
            chunkForm.append('upload_uuid', upload_uuid)
            chunkForm.append('chunk_index', String(i))
            chunkForm.append('chunk', file.slice(start, end), `${file.name}.part.${i}`)

            await axios.post(route('clinical.patients.biosignals.upload.chunk', props.patientId), chunkForm)
            biosignalUploadProgress.value = Math.floor(((i + 1) / totalChunks) * 100)
        }

        // Paso 3: Completar upload
        const completeResponse = await axios.post(
            route('clinical.patients.biosignals.upload.complete', props.patientId),
            { upload_uuid, study_id, total_chunks: totalChunks },
        )
        if (completeResponse.data?.status === 'failed') {
            biosignalUploadError.value = completeResponse.data.error_message || tr('El archivo se recibió, pero no se pudo leer.')
        }

        biosignalFiles.value = null
        biosignalSpecialty.value = ''
        biosignalConsultationId.value = null
        biosignalUploadProgress.value = 0
        emit('subido', { failed: completeResponse.data?.status === 'failed' })
    } catch (error) {
        console.error('Biosignal upload error:', error?.response?.status)
        const data = error?.response?.data
        biosignalUploadError.value =
            data?.errors?.file_name?.[0] ||
            data?.errors?.chunk?.[0] ||
            data?.error ||
            data?.message ||
            tr('Error al subir el archivo.')
    } finally {
        biosignalUploading.value = false
    }
}
</script>

<template>
    <div :class="{ 'subir-marco': !sinMarco }">
        <h3 v-if="!sinMarco" class="text-subtitle-2 font-weight-medium mb-1 d-flex align-center ga-2">
            <v-icon size="small" color="primary">mdi-upload</v-icon>
            Subir estudio de bioseñales
        </h3>
        <p class="text-caption text-medium-emphasis mb-3">
            Sube el registro que exporta el equipo (electroencefalograma, electrocardiograma, electromiografía, polisomnografía) y revísalo en el visor: canales, filtros, medición e informe.
        </p>
        <div class="d-flex flex-column ga-3">
            <div class="d-flex flex-column flex-sm-row align-sm-end ga-3 flex-wrap">
                <v-file-input
                    v-model="biosignalFiles"
                    accept=".edf,.bdf,.eeg,.ecg,.gdf,.vhdr,.data,.lay,.cnt,.set,.snirf"
                    variant="outlined"
                    density="compact"
                    hide-details
                    label="Archivo de bioseñales"
                    prepend-icon="mdi-pulse"
                    :disabled="biosignalUploading"
                    class="flex-grow-1"
                    style="min-width: 220px;"
                />
                <v-select
                    v-model="biosignalSpecialty"
                    :items="[
                        { title: tr('Auto-detectar'), value: '' },
                        { title: tr('Neurología'), value: 'neurologia' },
                        { title: tr('Cardiología'), value: 'cardiologia' },
                        { title: tr('Ginecología'), value: 'ginecologia' },
                        { title: tr('General'), value: 'general' },
                    ]"
                    variant="outlined"
                    density="compact"
                    hide-details
                    label="Especialidad"
                    style="max-width: 200px;"
                />
                <v-autocomplete
                    v-model="biosignalConsultationId"
                    :items="consultationOptions"
                    label="Consulta (opcional)"
                    variant="outlined"
                    density="compact"
                    hide-details
                    clearable
                    prepend-inner-icon="mdi-stethoscope"
                    no-data-text="Sin consultas"
                    style="max-width: 280px;"
                />
                <v-btn
                    color="primary"
                    variant="flat"
                    prepend-icon="mdi-cloud-upload"
                    :loading="biosignalUploading"
                    :disabled="!biosignalFileReady"
                    @click="uploadBiosignal"
                >
                    Subir
                </v-btn>
            </div>
            <div v-if="biosignalUploading" class="d-flex flex-column ga-1">
                <v-progress-linear :model-value="biosignalUploadProgress" color="primary" rounded height="8" />
                <div class="text-caption text-medium-emphasis">
                    {{ biosignalUploadProgress < 100 ? `Subiendo… ${biosignalUploadProgress}%` : 'Leyendo la señal…' }}
                </div>
            </div>
            <v-alert
                v-if="biosignalUploadError"
                type="error"
                variant="tonal"
                density="compact"
                closable
                @click:close="biosignalUploadError = ''"
            >
                {{ biosignalUploadError }}
            </v-alert>
            <div class="text-caption text-medium-emphasis">
                Formatos: EDF y BDF; también EEG (Nihon Kohden), GDF, BrainVision, Nicolet, Persyst y CNT. Máx. 200 MB.
            </div>
        </div>
    </div>
</template>

<style scoped>
.subir-marco { border: 1px solid rgb(var(--v-theme-outline-variant)); border-radius: 8px; padding: 16px; margin-bottom: 16px; }
</style>

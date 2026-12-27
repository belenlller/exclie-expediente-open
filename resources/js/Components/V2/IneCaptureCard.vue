<script setup>
import { ref, onBeforeUnmount } from 'vue';
import axios from 'axios';
import { useSnackbar } from '@/composables/useSnackbar';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const emit = defineEmits(['extracted']);

const snackbar = useSnackbar();

const processing = ref(false);
const error = ref(null);
const lastResult = ref(null); // { confidence, warnings }

// Cámara
const cameraDialog = ref(false);
const videoRef = ref(null);
const cameraError = ref(null);
let mediaStream = null;

const fileInput = ref(null);

async function openCamera() {
    cameraError.value = null;
    cameraDialog.value = true;
    try {
        mediaStream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'environment', width: { ideal: 1920 } },
            audio: false,
        });
        // Esperar al render del dialog para enganchar el stream
        requestAnimationFrame(() => {
            if (videoRef.value) {
                videoRef.value.srcObject = mediaStream;
            }
        });
    } catch (e) {
        cameraError.value = tr('No se pudo acceder a la cámara. Revisa los permisos del navegador o usa "Subir imagen".');
    }
}

function stopCamera() {
    if (mediaStream) {
        mediaStream.getTracks().forEach((t) => t.stop());
        mediaStream = null;
    }
    cameraDialog.value = false;
}

onBeforeUnmount(stopCamera);

function capturePhoto() {
    const video = videoRef.value;
    if (!video || !video.videoWidth) return;

    const canvas = document.createElement('canvas');
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    canvas.getContext('2d').drawImage(video, 0, 0);

    canvas.toBlob(
        (blob) => {
            stopCamera();
            if (blob) submitPhoto(blob, 'ine.jpg');
        },
        'image/jpeg',
        0.92,
    );
}

function onFileSelected(event) {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (file) submitPhoto(file, file.name);
}

async function submitPhoto(blob, filename) {
    processing.value = true;
    error.value = null;
    lastResult.value = null;

    const formData = new FormData();
    formData.append('photo', blob, filename);

    try {
        const { data } = await axios.post(route('v2.identity.ine.extract'), formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        if (!data.success) {
            error.value = data.message || tr('No se pudo leer el documento.');
            return;
        }

        lastResult.value = {
            confidence: data.confidence,
            warnings: data.warnings || [],
        };
        emit('extracted', data);
        snackbar.success(tr('Datos del INE aplicados al formulario. Revisa cada campo antes de guardar.'));
    } catch (e) {
        error.value =
            e.response?.data?.message
            || e.response?.data?.errors?.photo?.[0]
            || tr('No se pudo procesar el documento. Intenta de nuevo.');
    } finally {
        processing.value = false;
    }
}
</script>

<template>
    <v-card variant="tonal" color="primary" rounded="lg" class="mb-2">
        <v-card-text class="pa-4">
            <div class="d-flex flex-wrap align-center ga-4">
                <v-icon size="40">mdi-card-account-details-outline</v-icon>
                <div class="flex-grow-1">
                    <div class="text-body-1 font-weight-medium">
                        Llenado rápido con INE
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                        Toma una foto del frente de la credencial y los datos se llenan solos.
                        La imagen no se guarda: solo se usa para leer los datos.
                    </div>
                </div>
                <div class="d-flex ga-2">
                    <v-btn
                        color="primary"
                        variant="flat"
                        prepend-icon="mdi-camera"
                        :loading="processing"
                        @click="openCamera"
                    >
                        Tomar foto
                    </v-btn>
                    <v-btn
                        color="primary"
                        variant="tonal"
                        prepend-icon="mdi-upload"
                        :disabled="processing"
                        @click="fileInput.click()"
                    >
                        Subir imagen
                    </v-btn>
                    <input
                        ref="fileInput"
                        type="file"
                        accept="image/jpeg,image/png,image/webp,image/heic,image/heif"
                        class="d-none"
                        @change="onFileSelected"
                    >
                </div>
            </div>

            <v-progress-linear
                v-if="processing"
                indeterminate
                color="primary"
                class="mt-3"
                rounded
            />
            <div v-if="processing" class="text-caption text-medium-emphasis mt-1">
                Leyendo documento…
            </div>

            <v-alert
                v-if="error"
                type="error"
                variant="tonal"
                density="compact"
                class="mt-3"
                icon="mdi-image-off-outline"
            >
                <div class="text-body-2">{{ error }}</div>
                <div class="text-caption mt-1">
                    Consejos: buena luz, sin reflejos, el documento ocupando la mayor parte de la foto.
                </div>
            </v-alert>

            <v-alert
                v-if="lastResult && lastResult.warnings.length"
                type="warning"
                variant="tonal"
                density="compact"
                class="mt-3"
                icon="mdi-alert-circle-outline"
            >
                <div v-for="(w, i) in lastResult.warnings" :key="i" class="text-body-2">
                    • {{ w }}
                </div>
            </v-alert>
        </v-card-text>

        <!-- Dialog de cámara -->
        <v-dialog
            :model-value="cameraDialog"
            max-width="640"
            persistent
            @update:model-value="stopCamera"
        >
            <v-card rounded="lg">
                <v-card-title class="d-flex align-center ga-2 pa-4">
                    <v-icon>mdi-camera</v-icon>
                    <span>Captura el frente del INE</span>
                    <v-spacer />
                    <v-btn icon="mdi-close" variant="text" size="small" @click="stopCamera" />
                </v-card-title>

                <v-divider />

                <v-card-text class="pa-4">
                    <v-alert
                        v-if="cameraError"
                        type="warning"
                        variant="tonal"
                        density="compact"
                        class="mb-3"
                    >
                        {{ cameraError }}
                    </v-alert>
                    <video
                        v-else
                        ref="videoRef"
                        autoplay
                        playsinline
                        muted
                        class="camera-preview"
                    />
                    <div class="text-caption text-medium-emphasis mt-2">
                        Encuadra la credencial completa, con buena luz y sin reflejos.
                    </div>
                </v-card-text>

                <v-divider />

                <v-card-actions class="pa-3">
                    <v-spacer />
                    <v-btn variant="text" @click="stopCamera">Cancelar</v-btn>
                    <v-btn
                        color="primary"
                        variant="flat"
                        prepend-icon="mdi-camera-iris"
                        :disabled="!!cameraError"
                        @click="capturePhoto"
                    >
                        Capturar
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </v-card>
</template>

<style scoped>
.camera-preview {
    width: 100%;
    border-radius: 8px;
    background: rgb(var(--v-theme-surface-variant));
}
</style>

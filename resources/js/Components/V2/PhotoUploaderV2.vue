<script setup>
import { ref, onMounted } from 'vue';
import { useSnackbar } from '@/composables/useSnackbar';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import axios from 'axios';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    consultationId: { type: Number, required: true },
    patientId: { type: Number, required: true },
    readonly: { type: Boolean, default: false },
});

const emit = defineEmits(['image-added', 'image-deleted']);

const snackbar = useSnackbar();
const confirmDialog = useConfirmDialog();

const images = ref([]);
const isLoading = ref(false);
const isUploading = ref(false);
const dragOver = ref(false);
const fileInput = ref(null);
const notes = ref('');
const previewDialog = ref(false);
const previewImage = ref(null);

onMounted(() => {
    loadImages();
});

async function loadImages() {
    isLoading.value = true;
    try {
        const response = await axios.get(
            route('clinical.consultations.photos.index', props.consultationId)
        );
        if (response.data.success) {
            images.value = response.data.images;
        }
    } catch (error) {
        console.error('Error loading images:', error);
    } finally {
        isLoading.value = false;
    }
}

function triggerFileInput() {
    fileInput.value?.click();
}

function handleDragOver(event) {
    event.preventDefault();
    dragOver.value = true;
}

function handleDragLeave(event) {
    event.preventDefault();
    dragOver.value = false;
}

function handleDrop(event) {
    event.preventDefault();
    dragOver.value = false;
    const files = event.dataTransfer.files;
    if (files.length > 0) {
        uploadFile(files[0]);
    }
}

function handleFileSelect(event) {
    const file = event.target.files[0];
    if (file) {
        uploadFile(file);
    }
}

async function uploadFile(file) {
    const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
    if (!allowedTypes.includes(file.type)) {
        snackbar.show(tr('Solo se permiten imágenes JPG, PNG o WebP.'), 'warning');
        return;
    }

    if (file.size > 10 * 1024 * 1024) {
        snackbar.show(tr('El archivo es demasiado grande. Máximo 10MB.'), 'warning');
        return;
    }

    isUploading.value = true;

    const formData = new FormData();
    formData.append('image', file);
    if (notes.value.trim()) {
        formData.append('notes', notes.value.trim());
    }

    try {
        const response = await axios.post(
            route('clinical.consultations.photos.store', props.consultationId),
            formData,
            { headers: { 'Content-Type': 'multipart/form-data' } }
        );

        if (response.data.success) {
            images.value.unshift(response.data.image);
            notes.value = '';
            emit('image-added', response.data.image);
            snackbar.show(tr('Imagen subida correctamente'), 'success');
        } else {
            snackbar.show(response.data.message || tr('Error al subir la imagen.'), 'error');
        }
    } catch (error) {
        const message = error.response?.data?.message || tr('Error al subir la imagen.');
        snackbar.show(message, 'error');
    } finally {
        isUploading.value = false;
        if (fileInput.value) fileInput.value.value = '';
    }
}

async function deleteImage(image) {
    confirmDialog.open({
        title: tr('Eliminar imagen'),
        message: tr('¿Estás seguro de que deseas eliminar esta imagen? Esta acción no se puede deshacer.'),
        confirmText: tr('Eliminar'),
        confirmColor: 'error',
        confirmIcon: 'mdi-delete',
        onConfirm: async () => {
            try {
                const response = await axios.delete(
                    route('clinical.consultations.photos.destroy', {
                        consultation: props.consultationId,
                        image: image.id,
                    })
                );
                if (response.data.success) {
                    images.value = images.value.filter((img) => img.id !== image.id);
                    emit('image-deleted', image);
                    snackbar.show(tr('Imagen eliminada'), 'success');
                } else {
                    snackbar.show(response.data.message || tr('Error al eliminar.'), 'error');
                }
            } catch (error) {
                snackbar.show(tr('Error al eliminar la imagen.'), 'error');
            }
        },
    });
}

function openPreview(image) {
    previewImage.value = image;
    previewDialog.value = true;
}

function formatDate(dateString) {
    if (!dateString) return '';
    const date = new Date(dateString);
    return date.toLocaleDateString('es-MX', {
        year: 'numeric', month: 'short', day: 'numeric',
        hour: '2-digit', minute: '2-digit',
    });
}
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Upload Area -->
        <v-card
            v-if="!readonly"
            variant="outlined"
            rounded="xl"
            :class="{ 'border-primary': dragOver }"
            :color="dragOver ? 'primary' : undefined"
            @dragover="handleDragOver"
            @dragleave="handleDragLeave"
            @drop="handleDrop"
        >
            <input
                ref="fileInput"
                type="file"
                accept=".jpg,.jpeg,.png,.webp"
                style="display: none"
                @change="handleFileSelect"
            />

            <v-card-text class="text-center pa-8">
                <div v-if="isUploading" class="d-flex flex-column align-center ga-3">
                    <v-progress-circular indeterminate color="primary" size="40" />
                    <p class="text-body-2 text-medium-emphasis">Subiendo imagen...</p>
                </div>

                <div v-else class="d-flex flex-column align-center ga-3">
                    <v-avatar color="primary" variant="tonal" size="64">
                        <v-icon size="32">mdi-camera</v-icon>
                    </v-avatar>

                    <div>
                        <p class="text-body-1 font-weight-medium">
                            Arrastra y suelta una imagen aquí
                        </p>
                        <p class="text-body-2 text-medium-emphasis">o</p>
                    </div>

                    <v-btn
                        variant="tonal"
                        color="primary"
                        prepend-icon="mdi-upload"
                        @click="triggerFileInput"
                    >
                        Seleccionar archivo
                    </v-btn>

                    <p class="text-caption text-medium-emphasis">
                        Formatos: JPG, PNG, WebP. Máximo 10MB.
                    </p>

                    <v-textarea
                        v-model="notes"
                        variant="outlined"
                        density="compact"
                        rows="2"
                        placeholder="Notas sobre la imagen (opcional)..."
                        hide-details
                        style="max-width: 400px; width: 100%;"
                    />
                </div>
            </v-card-text>
        </v-card>

        <!-- Loading -->
        <div v-if="isLoading" class="d-flex justify-center py-8">
            <v-progress-circular indeterminate color="primary" />
        </div>

        <!-- Empty State -->
        <v-card v-else-if="images.length === 0 && readonly" variant="outlined" rounded="xl">
            <v-card-text class="text-center pa-8">
                <v-icon size="48" color="disabled" class="mb-2">mdi-image-off</v-icon>
                <p class="text-body-2 text-medium-emphasis">
                    No hay fotografías en esta consulta.
                </p>
            </v-card-text>
        </v-card>

        <!-- Images Grid -->
        <div v-else-if="images.length > 0">
            <div class="d-flex flex-wrap ga-3">
                <v-card
                    v-for="image in images"
                    :key="image.id"
                    variant="outlined"
                    rounded="lg"
                    class="photo-card"
                    style="width: 180px; flex-shrink: 0;"
                >
                    <v-img
                        :src="image.url"
                        :alt="'Foto clínica ' + image.id"
                        aspect-ratio="1"
                        cover
                        class="cursor-pointer"
                        @click="openPreview(image)"
                    >
                        <template #placeholder>
                            <div class="d-flex align-center justify-center fill-height">
                                <v-progress-circular indeterminate color="primary" size="24" />
                            </div>
                        </template>
                    </v-img>

                    <v-card-text class="pa-2">
                        <p v-if="image.notes" class="text-caption mb-1 text-truncate-2">
                            {{ image.notes }}
                        </p>
                        <p class="text-caption text-medium-emphasis">
                            {{ formatDate(image.created_at) }}
                        </p>
                    </v-card-text>

                    <v-card-actions v-if="!readonly" class="pa-2 pt-0">
                        <v-btn
                            size="small"
                            variant="text"
                            icon="mdi-open-in-new"
                            :href="image.url"
                            target="_blank"
                        />
                        <v-spacer />
                        <v-btn
                            size="small"
                            variant="text"
                            icon="mdi-delete"
                            color="error"
                            @click="deleteImage(image)"
                        />
                    </v-card-actions>
                </v-card>
            </div>

            <p class="text-caption text-medium-emphasis text-right mt-2">
                {{ images.length }} foto{{ images.length !== 1 ? 's' : '' }}
            </p>
        </div>

        <!-- Preview Dialog -->
        <v-dialog v-model="previewDialog" max-width="800">
            <v-card v-if="previewImage" rounded="xl">
                <v-toolbar density="compact" color="transparent">
                    <v-toolbar-title class="text-body-1">
                        Foto clínica
                    </v-toolbar-title>
                    <v-spacer />
                    <v-btn icon="mdi-open-in-new" variant="text" :href="previewImage.url" target="_blank" />
                    <v-btn icon="mdi-close" variant="text" @click="previewDialog = false" />
                </v-toolbar>

                <v-img :src="previewImage.url" max-height="600" contain />

                <v-card-text v-if="previewImage.notes" class="pa-4">
                    <p class="text-body-2">{{ previewImage.notes }}</p>
                </v-card-text>

                <v-card-text class="pa-4 pt-0">
                    <p class="text-caption text-medium-emphasis">
                        {{ formatDate(previewImage.created_at) }}
                    </p>
                </v-card-text>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
.photo-card {
    transition: box-shadow 0.2s ease;
}
.photo-card:hover {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
}
.cursor-pointer {
    cursor: pointer;
}
.text-truncate-2 {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
</style>

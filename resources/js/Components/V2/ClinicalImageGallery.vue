<script setup>
import { ref, reactive, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    images: { type: Array, default: () => [] },
    patientId: { type: Number, required: true },
    patient: { type: Object, default: () => ({}) },
});

const activeIndex = ref(0);
const lightboxOpen = ref(false);
// Marca por id la imagen cuyo <img> emitió onerror — placeholder para huérfanos legacy v1.
const failedImages = reactive(new Set());

function onImageError(image) {
    failedImages.add(image.id);
}

function hasFailed(image) {
    return failedImages.has(image?.id);
}

const groupedImages = computed(() => {
    const groups = {};

    props.images.forEach((image) => {
        const dateKey = image.consultation?.consulted_at
            ? formatDate(image.consultation.consulted_at)
            : tr('Sin fecha');

        if (!groups[dateKey]) {
            groups[dateKey] = [];
        }
        groups[dateKey].push(image);
    });

    return Object.entries(groups).sort((a, b) => {
        if (a[0] === tr('Sin fecha')) return 1;
        if (b[0] === tr('Sin fecha')) return -1;
        return new Date(b[0]) - new Date(a[0]);
    });
});

const allImages = computed(() => {
    return props.images.map((image) => ({
        id: image.id,
        src: image.url,
        thumbnail: image.thumbnail_url || image.url,
        alt: image.notes || (isVideo(image) ? tr('Video clínico') : tr('Foto clínica')),
        title: image.notes || '',
        date: image.consultation?.consulted_at
            ? formatDate(image.consultation.consulted_at)
            : tr('Sin fecha'),
        consultationId: image.consultation?.id,
        createdAt: image.created_at,
        mediaType: isVideo(image) ? 'video' : 'image',
    }));
});

const currentImage = computed(() => allImages.value[activeIndex.value] || null);

function imageClick(index) {
    activeIndex.value = index;
    lightboxOpen.value = true;
}

function prevImage() {
    activeIndex.value = (activeIndex.value - 1 + allImages.value.length) % allImages.value.length;
}

function nextImage() {
    activeIndex.value = (activeIndex.value + 1) % allImages.value.length;
}

function formatDate(dateString) {
    if (!dateString) return '';
    const date = new Date(dateString);
    return date.toLocaleDateString('es-MX', { year: 'numeric', month: 'long', day: 'numeric' });
}

function formatDateTime(dateString) {
    if (!dateString) return '';
    const date = new Date(dateString);
    return date.toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
}

function goToConsultation(consultationId) {
    if (consultationId) {
        router.visit(route('v2.consultations.show', consultationId));
    }
}

const videoExtensions = ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv'];

function isVideo(item) {
    if (item.mime_type && item.mime_type.startsWith('video/')) return true;
    if (item.type === 'video') return true;
    const url = item.url || item.src || '';
    const ext = url.split('.').pop()?.toLowerCase()?.split('?')[0];
    return videoExtensions.includes(ext);
}

function getGlobalIndex(groupIndex, imageIndex) {
    let count = 0;
    for (let i = 0; i < groupIndex; i++) {
        count += groupedImages.value[i][1].length;
    }
    return count + imageIndex;
}
</script>

<template>
    <div class="d-flex flex-column ga-6">
        <!-- Empty State -->
        <div v-if="images.length === 0" class="text-center py-12">
            <v-icon size="64" color="grey-lighten-1" class="mb-4">mdi-video-image</v-icon>
            <h3 class="text-h6 font-weight-medium mb-1">No hay fotograf&iacute;as ni videos cl&iacute;nicos</h3>
            <p class="text-body-2 text-medium-emphasis" style="max-width: 440px; margin: 0 auto;">
                Este paciente a&uacute;n no tiene archivos multimedia. Las fotos y videos se agregan desde cada consulta m&eacute;dica.
            </p>
            <v-btn
                v-if="patient.consultations?.length > 0"
                variant="text"
                color="primary"
                prepend-icon="mdi-arrow-right"
                class="mt-4"
                @click="goToConsultation(patient.consultations[0]?.id)"
            >Ir a la &uacute;ltima consulta</v-btn>
        </div>

        <!-- Grouped Images -->
        <template v-else>
            <div v-for="([date, groupImages], groupIdx) in groupedImages" :key="date" class="d-flex flex-column ga-3">
                <!-- Date Header -->
                <div class="d-flex align-center ga-3">
                    <v-avatar size="32" color="blue-lighten-4">
                        <v-icon size="small" color="blue">mdi-calendar</v-icon>
                    </v-avatar>
                    <span class="text-subtitle-2 font-weight-bold">{{ date }}</span>
                    <v-divider class="flex-grow-1" />
                    <span class="text-caption text-medium-emphasis">
                        {{ groupImages.length }} archivo{{ groupImages.length !== 1 ? 's' : '' }}
                    </span>
                </div>

                <!-- Images Grid -->
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 12px;">
                    <div
                        v-for="(image, idx) in groupImages"
                        :key="image.id"
                        class="image-thumb"
                        @click="imageClick(getGlobalIndex(groupIdx, idx))"
                    >
                        <v-img
                            :src="image.thumbnail_url || image.url"
                            :alt="image.notes || (isVideo(image) ? 'Video clínico' : 'Foto clínica')"
                            cover
                            aspect-ratio="1"
                            class="rounded-lg"
                            @error="onImageError(image)"
                        >
                            <!-- Placeholder cuando el archivo legacy v1 no está en GCS (huérfano sin físico) -->
                            <template #error>
                                <div class="legacy-missing">
                                    <v-icon size="32" color="grey-lighten-1">mdi-image-off-outline</v-icon>
                                    <span class="text-caption text-medium-emphasis mt-2">Imagen no disponible</span>
                                    <span class="text-caption text-disabled">(legacy v1)</span>
                                </div>
                            </template>
                            <!-- Indicador de video -->
                            <div v-if="isVideo(image)" class="video-indicator">
                                <v-icon size="36" color="white">mdi-play-circle</v-icon>
                            </div>
                            <div class="image-thumb__overlay">
                                <div class="pa-2" style="width: 100%;">
                                    <p v-if="image.notes" class="text-caption text-white" style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                                        {{ image.notes }}
                                    </p>
                                    <p class="text-caption" style="color: rgba(255,255,255,0.7);">
                                        {{ formatDateTime(image.created_at) }}
                                    </p>
                                </div>
                            </div>
                        </v-img>
                    </div>
                </div>
            </div>

            <!-- Total Count -->
            <v-divider />
            <div class="text-center text-caption text-medium-emphasis">
                Total: {{ images.length }} archivo{{ images.length !== 1 ? 's' : '' }} multimedia
            </div>
        </template>

        <!-- Lightbox Dialog -->
        <v-dialog v-model="lightboxOpen" max-width="900" content-class="lightbox-dialog">
            <v-card color="black" rounded="xl" class="overflow-hidden">
                <v-card-text class="pa-0 d-flex flex-column align-center justify-center" style="min-height: 500px; position: relative;">
                    <!-- Navigation -->
                    <v-btn
                        v-if="allImages.length > 1"
                        icon="mdi-chevron-left"
                        variant="flat"
                        color="white"
                        size="large"
                        style="position: absolute; left: 8px; top: 50%; transform: translateY(-50%); z-index: 1; opacity: 0.8;"
                        @click="prevImage"
                    />
                    <v-btn
                        v-if="allImages.length > 1"
                        icon="mdi-chevron-right"
                        variant="flat"
                        color="white"
                        size="large"
                        style="position: absolute; right: 8px; top: 50%; transform: translateY(-50%); z-index: 1; opacity: 0.8;"
                        @click="nextImage"
                    />

                    <!-- Close -->
                    <v-btn
                        icon="mdi-close"
                        variant="flat"
                        color="white"
                        size="small"
                        style="position: absolute; right: 8px; top: 8px; z-index: 1; opacity: 0.8;"
                        @click="lightboxOpen = false"
                    />

                    <!-- Media (imagen o video) -->
                    <video
                        v-if="currentImage && currentImage.mediaType === 'video'"
                        :src="currentImage.src"
                        controls
                        style="max-height: 70vh; max-width: 100%; object-fit: contain;"
                        @error="onImageError(currentImage)"
                    />
                    <div
                        v-else-if="currentImage && hasFailed(currentImage)"
                        class="text-center text-white pa-8"
                        style="min-height: 400px; display: flex; flex-direction: column; align-items: center; justify-content: center;"
                    >
                        <v-icon size="80" color="grey-lighten-1">mdi-image-off-outline</v-icon>
                        <p class="text-h6 mt-4">Imagen no disponible</p>
                        <p class="text-body-2 text-medium-emphasis">El archivo no se encuentra en el almacenamiento legacy v1.</p>
                    </div>
                    <img
                        v-else-if="currentImage"
                        :src="currentImage.src"
                        :alt="currentImage.alt"
                        style="max-height: 70vh; max-width: 100%; object-fit: contain;"
                        @error="onImageError(currentImage)"
                    />

                    <!-- Caption -->
                    <div v-if="currentImage" class="text-center pa-4">
                        <p v-if="currentImage.title" class="text-body-1 text-white">{{ currentImage.title }}</p>
                        <p class="text-caption" style="color: rgba(255,255,255,0.7);">{{ currentImage.date }}</p>
                        <div class="d-flex justify-center ga-2 mt-2">
                            <v-btn
                                v-if="currentImage.consultationId"
                                variant="text"
                                color="white"
                                size="small"
                                prepend-icon="mdi-open-in-new"
                                @click="goToConsultation(currentImage.consultationId)"
                            >Ver Consulta</v-btn>
                        </div>
                        <div class="text-caption mt-2" style="color: rgba(255,255,255,0.5);">
                            {{ activeIndex + 1 }} / {{ allImages.length }}
                        </div>
                    </div>
                </v-card-text>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
.image-thumb {
    cursor: pointer;
    border-radius: 12px;
    overflow: hidden;
    border: 1px solid rgba(0, 0, 0, 0.12);
    transition: transform 150ms ease;
}
.image-thumb:hover {
    transform: scale(1.03);
}
.image-thumb__overlay {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: flex-end;
    background: linear-gradient(to top, rgba(0,0,0,0.6), transparent);
    opacity: 0;
    transition: opacity 200ms;
}
.image-thumb:hover .image-thumb__overlay {
    opacity: 1;
}
.video-indicator {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    z-index: 1;
    pointer-events: none;
    filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.5));
}
.legacy-missing {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 100%;
    background: rgb(var(--v-theme-surface-variant), 0.4);
    text-align: center;
    padding: 12px;
}
</style>

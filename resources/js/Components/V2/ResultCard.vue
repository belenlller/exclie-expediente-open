<template>
  <v-card
    variant="outlined"
    class="result-card"
    :class="{ 'result-card--clickable': isClickable }"
    @click="onCardClick"
  >
    <!-- Preview (thumbnail imagen o icono según tipo) -->
    <div v-if="hasPreview" class="result-preview" :class="`result-preview--${previewKind}`">
      <img
        v-if="previewKind === 'image' && !thumbFailed"
        :src="result.url"
        :alt="result.title"
        loading="lazy"
        @error="thumbFailed = true"
      />
      <div v-else class="result-preview__icon">
        <v-icon
          :icon="previewIcon"
          :color="previewIconColor"
          size="48"
        />
        <span v-if="thumbFailed" class="text-caption text-medium-emphasis mt-2">No disponible</span>
      </div>
    </div>

    <v-card-text>
      <h6 class="text-subtitle-1 font-weight-bold">{{ result.title }}</h6>
      <p class="text-caption text-grey mt-1">{{ formattedDate }}</p>

      <p
        v-if="result.result_text"
        class="text-body-2 mt-2"
        style="display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; overflow: hidden;"
      >
        {{ result.result_text }}
      </p>

      <div v-if="result.link" class="d-flex ga-2 mt-2">
        <v-btn
          variant="text"
          size="small"
          prepend-icon="mdi-open-in-new"
          :href="result.link"
          target="_blank"
          @click.stop
        >
          Enlace Externo
        </v-btn>
      </div>

      <v-btn
        v-if="hasContent && showAiButton"
        color="primary"
        variant="tonal"
        size="small"
        prepend-icon="mdi-creation"
        class="mt-3"
        @click.stop="$emit('ai-summary')"
      >
        Resumen IA
      </v-btn>
    </v-card-text>
  </v-card>
</template>

<script setup>
import { computed, ref } from 'vue'

const props = defineProps({
  result: {
    type: Object,
    required: true,
  },
  showAiButton: {
    type: Boolean,
    default: true,
  },
})

const emit = defineEmits(['open-file', 'ai-summary'])

const thumbFailed = ref(false)

const hasContent = computed(() => {
  return !!(props.result.result_text || props.result.file || props.result.url || props.result.legacy_filename)
})

// preview_kind viene del accessor del modelo: 'image' | 'pdf' | 'other'
// Para results sin file backend, derivar a partir de result.url + extensión del title.
const previewKind = computed(() => {
  if (props.result.preview_kind) return props.result.preview_kind
  // Fallback heurístico para resultados con file moderno
  const mime = props.result.file?.mime_type || ''
  if (mime.startsWith('image/')) return 'image'
  if (mime === 'application/pdf') return 'pdf'
  return 'other'
})

const hasOpenableFile = computed(() => Boolean(props.result.url))
const hasPreview = computed(() => hasOpenableFile.value)
const isClickable = computed(() => hasOpenableFile.value)

const previewIcon = computed(() => {
  switch (previewKind.value) {
    case 'pdf': return 'mdi-file-pdf-box'
    case 'image': return 'mdi-image-off-outline'
    default: return 'mdi-file-document-outline'
  }
})

const previewIconColor = computed(() => {
  switch (previewKind.value) {
    case 'pdf': return 'red'
    case 'image': return 'grey-lighten-1'
    default: return 'blue-grey'
  }
})

const formattedDate = computed(() => {
  if (!props.result.observed_at) return ''
  const d = new Date(props.result.observed_at)
  if (Number.isNaN(d.getTime())) return props.result.observed_at
  return d.toLocaleDateString('es-MX', { year: 'numeric', month: 'long', day: 'numeric' })
})

function onCardClick() {
  if (!isClickable.value) return
  emit('open-file', {
    url: props.result.url,
    title: props.result.title,
    previewKind: previewKind.value,
    result: props.result,
  })
}
</script>

<style scoped>
.result-card {
  display: flex;
  flex-direction: column;
  transition: box-shadow 0.2s ease, transform 0.2s ease;
}

.result-card--clickable {
  cursor: pointer;
}

.result-card--clickable:hover {
  box-shadow: 0 4px 12px rgba(var(--v-theme-on-surface), 0.12);
  transform: translateY(-1px);
}

.result-preview {
  width: 100%;
  height: 140px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgb(var(--v-theme-surface-variant), 0.4);
  overflow: hidden;
  border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}

.result-preview img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.result-preview__icon {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
}

.result-preview--pdf {
  background: rgb(var(--v-theme-error), 0.05);
}
</style>

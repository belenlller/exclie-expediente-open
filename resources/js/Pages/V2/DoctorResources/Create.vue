<script setup>
import { ref, computed } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  categories: Object,
  resource: { type: Object, default: null },
})

const isEditing = computed(() => !!props.resource)
const { showSuccess } = useSnackbar()

const categoryOptions = Object.entries(props.categories).map(([key, label]) => ({
  title: label,
  value: key,
}))

const form = useForm({
  name: props.resource?.name || '',
  description: props.resource?.description || '',
  category: props.resource?.category || '',
  content: props.resource?.content || '',
  file: null,
  tags: props.resource?.tags || [],
  is_active: props.resource?.is_active ?? true,
})

// File handling
const fileSelected = ref(false)
const fileName = ref(props.resource?.file?.original_name || '')
if (props.resource?.file) fileSelected.value = true

function onFileChange(files) {
  if (files && files.length > 0) {
    form.file = files[0]
    fileName.value = files[0].name
    fileSelected.value = true
  }
}

function removeFile() {
  form.file = null
  fileName.value = ''
  fileSelected.value = false
}

// Tags handling
const tagInput = ref('')

function addTag() {
  const tag = tagInput.value.trim()
  if (tag && !form.tags.includes(tag)) {
    form.tags.push(tag)
  }
  tagInput.value = ''
}

function removeTag(index) {
  form.tags.splice(index, 1)
}

// Submit
function submit() {
  if (isEditing.value) {
    form.put(route('v2.clinical.doctor-resources.update', props.resource.id), {
      preserveScroll: true,
      onSuccess: () => showSuccess(tr('Recurso actualizado')),
    })
  } else {
    form.post(route('v2.clinical.doctor-resources.store'), {
      preserveScroll: true,
      onSuccess: () => {
        showSuccess(tr('Recurso creado'))
        form.reset()
      },
    })
  }
}
</script>

<template>
  <Head :title="isEditing ? 'Editar Recurso' : 'Nuevo Recurso Médico'" />

  <div class="d-flex align-center ga-3 mb-6">
    <v-btn
      icon="mdi-arrow-left"
      variant="text"
      @click="router.visit(route('v2.clinical.doctor-resources.index'))"
    />
    <div>
      <h1 class="text-h5 font-weight-bold">
        {{ isEditing ? 'Editar Recurso' : 'Nuevo Recurso Médico' }}
      </h1>
      <p class="text-body-2 text-medium-emphasis ma-0">
        {{ isEditing ? 'Modifica la información del recurso' : 'Cree un nuevo recurso reutilizable: dieta, recomendación, formato, etc.' }}
      </p>
    </div>
  </div>

  <v-card rounded="xl" elevation="0" border>
    <v-card-text class="pa-6">
      <v-form @submit.prevent="submit">
        <v-row>
          <!-- Nombre -->
          <v-col cols="12" md="6">
            <v-text-field
              v-model="form.name"
              label="Nombre *"
              variant="outlined"
              placeholder="Ej: Dieta Hipocalórica 1500kcal"
              :error-messages="form.errors.name"
            />
          </v-col>

          <!-- Categoría -->
          <v-col cols="12" md="6">
            <v-select
              v-model="form.category"
              label="Categoría *"
              variant="outlined"
              :items="categoryOptions"
              item-title="title"
              item-value="value"
              placeholder="Seleccione una categoría"
              :error-messages="form.errors.category"
            />
          </v-col>

          <!-- Descripción -->
          <v-col cols="12">
            <v-textarea
              v-model="form.description"
              label="Descripción"
              variant="outlined"
              rows="3"
              placeholder="Breve descripción del recurso..."
              :error-messages="form.errors.description"
            />
          </v-col>

          <!-- Contenido de texto -->
          <v-col cols="12" md="6">
            <v-textarea
              v-model="form.content"
              label="Contenido (Texto)"
              variant="outlined"
              rows="8"
              placeholder="Escriba aquí el contenido del recurso..."
              :disabled="fileSelected"
              :error-messages="form.errors.content"
              hint="Use este campo para contenido de texto o suba un archivo PDF"
              persistent-hint
            />
          </v-col>

          <!-- Archivo adjunto -->
          <v-col cols="12" md="6">
            <div v-if="!fileSelected">
              <v-file-input
                label="Archivo Adjunto (PDF)"
                variant="outlined"
                accept=".pdf,.doc,.docx"
                prepend-icon=""
                prepend-inner-icon="mdi-paperclip"
                hint="Máximo 10MB. Formatos: PDF, DOC, DOCX"
                persistent-hint
                :error-messages="form.errors.file"
                @update:model-value="onFileChange"
              />
            </div>
            <div v-else>
              <label class="v-label text-caption mb-1 d-block">Archivo Adjunto</label>
              <v-card variant="tonal" rounded="lg" class="pa-4">
                <div class="d-flex align-center justify-space-between">
                  <div class="d-flex align-center ga-3">
                    <v-icon icon="mdi-file-pdf-box" color="error" size="32" />
                    <span class="font-weight-medium">{{ fileName }}</span>
                  </div>
                  <v-btn
                    icon="mdi-close"
                    variant="text"
                    color="error"
                    size="small"
                    @click="removeFile"
                  />
                </div>
              </v-card>
            </div>
          </v-col>

          <!-- Etiquetas -->
          <v-col cols="12">
            <v-text-field
              v-model="tagInput"
              label="Etiquetas"
              variant="outlined"
              placeholder="Escriba y presione Enter"
              hint="Agregue etiquetas para facilitar la búsqueda (ej: diabetes, hipertensión, pediatría)"
              persistent-hint
              @keydown.enter.prevent="addTag"
            >
              <template #append-inner>
                <v-btn
                  v-if="tagInput.trim()"
                  icon="mdi-plus"
                  variant="text"
                  size="small"
                  @click="addTag"
                />
              </template>
            </v-text-field>
            <div v-if="form.tags.length" class="d-flex flex-wrap ga-2 mt-2">
              <v-chip
                v-for="(tag, i) in form.tags"
                :key="i"
                closable
                color="info"
                variant="tonal"
                size="small"
                @click:close="removeTag(i)"
              >
                {{ tag }}
              </v-chip>
            </div>
          </v-col>

          <!-- Activo -->
          <v-col cols="12">
            <v-switch
              v-model="form.is_active"
              label="Recurso activo (visible para uso)"
              color="primary"
              hide-details
            />
          </v-col>
        </v-row>

        <!-- Botones -->
        <v-divider class="my-4" />
        <div class="d-flex justify-end ga-3">
          <v-btn
            variant="text"
            @click="router.visit(route('v2.clinical.doctor-resources.index'))"
          >
            Cancelar
          </v-btn>
          <v-btn
            type="submit"
            color="primary"
            variant="flat"
            prepend-icon="mdi-check"
            :loading="form.processing"
          >
            {{ isEditing ? 'Actualizar Recurso' : 'Guardar Recurso' }}
          </v-btn>
        </div>
      </v-form>
    </v-card-text>
  </v-card>
</template>

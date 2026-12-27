<script setup>
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  templates: { type: Array, required: true },
})

const confirm = useConfirmDialog()
const snackbar = useSnackbar()

function formatDate(dateString) {
  return new Date(dateString).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' })
}

async function deleteTemplate(template) {
  const ok = await confirm.open(tr('Eliminar plantilla'), tr`¿Eliminar "${template.name}"?`)
  if (!ok) return
  router.delete(route('v2.admin.templates.destroy', template.id), {
    onSuccess: () => snackbar.showSuccess(tr('Plantilla eliminada.')),
  })
}
</script>

<template>
  <LayoutV2>
    <Head title="Plantillas" />
    <template #title>Plantillas</template>

    <div class="d-flex justify-space-between align-center mb-6">
      <div>
        <h1 class="text-h5 font-weight-bold">Gestor de Documentos y Plantillas</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">Disena recetas medicas e informes para aseguradoras con editor visual</p>
      </div>
      <v-menu>
        <template #activator="{ props: menuProps }">
          <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" v-bind="menuProps">
            Nueva Plantilla
          </v-btn>
        </template>
        <v-list density="compact">
          <v-list-item prepend-icon="mdi-pill" @click="router.visit(route('v2.admin.templates.designer', { type: 'prescription' }))">
            <v-list-item-title>Receta Médica</v-list-item-title>
          </v-list-item>
          <v-list-item prepend-icon="mdi-flask-outline" @click="router.visit(route('v2.admin.templates.designer', { type: 'study_order' }))">
            <v-list-item-title>Orden de Estudios</v-list-item-title>
          </v-list-item>
          <v-list-item prepend-icon="mdi-receipt-text-outline" @click="router.visit(route('v2.admin.templates.designer', { type: 'receipt' }))">
            <v-list-item-title>Recibo de Honorarios</v-list-item-title>
          </v-list-item>
          <v-list-item prepend-icon="mdi-file-document-outline" @click="router.visit(route('v2.admin.templates.designer', { type: 'insurance_report' }))">
            <v-list-item-title>Informe Aseguradora</v-list-item-title>
          </v-list-item>
        </v-list>
      </v-menu>
    </div>

    <v-row v-if="templates.length > 0">
      <v-col v-for="template in templates" :key="template.id" cols="12" md="6" lg="4">
        <v-card rounded="xl" elevation="0" border class="h-100">
          <!-- Preview -->
          <div class="position-relative" style="height: 180px; overflow: hidden">
            <div
              v-if="template.background_image_path"
              class="position-absolute w-100 h-100"
              style="opacity: 0.4; background-size: cover; background-position: center"
              :style="{ backgroundImage: `url(/storage/${template.background_image_path})` }"
            />
            <div class="position-absolute w-100 h-100 d-flex align-center justify-center bg-surface-variant">
              <div class="text-center">
                <v-icon icon="mdi-file-document-outline" size="48" color="primary" class="mb-2" />
                <div class="text-caption text-medium-emphasis">
                  {{ Object.keys(template.layout_data || {}).length }} elementos
                </div>
              </div>
            </div>
            <v-chip
              v-if="template.is_active"
              color="success"
              variant="flat"
              size="small"
              class="position-absolute"
              style="top: 8px; right: 8px"
            >
              Activa
            </v-chip>
          </div>

          <v-card-text class="pa-4">
            <div class="d-flex align-center ga-2 mb-2">
              <span class="text-subtitle-1 font-weight-bold">{{ template.name }}</span>
              <v-chip
                size="x-small"
                :color="{ prescription: 'info', insurance_report: 'purple', study_order: 'warning', receipt: 'success' }[template.type] || 'default'"
                variant="tonal"
              >
                {{ { prescription: tr('Receta'), insurance_report: tr('Informe'), study_order: tr('Orden'), receipt: tr('Recibo') }[template.type] || template.type }}
              </v-chip>
            </div>
            <div class="text-caption text-medium-emphasis">Creada: {{ formatDate(template.created_at) }}</div>
            <div class="text-caption text-medium-emphasis">Actualizada: {{ formatDate(template.updated_at) }}</div>
          </v-card-text>

          <v-card-actions class="pa-4 pt-0">
            <v-btn variant="outlined" block class="mr-2" @click="router.visit(route('v2.admin.templates.designer', template.id))">
              Editar
            </v-btn>
            <v-btn variant="outlined" color="error" icon="mdi-delete" @click="deleteTemplate(template)" />
          </v-card-actions>
        </v-card>
      </v-col>
    </v-row>

    <EmptyState
      v-else
      icon="mdi-palette-outline"
      title="No hay plantillas"
      subtitle="Crea tu primera plantilla de receta medica"
      action-text="Crear Plantilla"
      @action="router.visit(route('v2.admin.templates.designer'))"
    />
  </LayoutV2>
</template>

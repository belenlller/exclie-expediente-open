<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { Head, router, usePage } from '@inertiajs/vue3'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineProps({
  organizationId: { type: Number, required: true },
})

const page = usePage()
const currentUserId = computed(() => Number(page.props.auth?.user?.id ?? 0))
function isMine(row) { return Number(row?.created_by_user_id) === currentUserId.value }

const snackbar = useSnackbar()
const confirm = useConfirmDialog()

const loading = ref(false)
const plans = ref([])
const paginator = reactive({ page: 1, last_page: 1, total: 0 })
const searchQuery = ref('')

const showKanban = ref(false)
const kanbanPlan = ref(null)
const kanbanLoading = ref(false)

const mealTypeLabels = { desayuno: tr('Desayuno'), colacion1: tr('Colacion AM'), comida: tr('Comida'), colacion2: tr('Colacion PM'), cena: tr('Cena'), 'post-entreno': tr('Post-entreno') }
const mealTypeColors = { desayuno: 'amber', colacion1: 'lime', comida: 'info', colacion2: 'purple', cena: 'indigo', 'post-entreno': 'error' }
const dayNames = [tr('Lunes'), tr('Martes'), tr('Miercoles'), tr('Jueves'), tr('Viernes'), tr('Sabado'), tr('Domingo')]

function fmtDate(value) {
  if (!value) return ''
  const d = new Date(value)
  if (isNaN(d.getTime())) return String(value).slice(0, 10)
  return d.toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' })
}
function fmtTime(value) {
  if (!value) return ''
  return String(value).slice(0, 5)
}

const filteredPlans = computed(() => {
  if (!searchQuery.value.trim()) return plans.value
  const q = searchQuery.value.toLowerCase()
  return plans.value.filter(p => (p.title || '').toLowerCase().includes(q))
})

async function fetchPlans(page = 1) {
  loading.value = true
  try {
    const res = await window.axios.get('/nutrition/plans', { params: { page, per_page: 30 } })
    plans.value = res.data.data || []
    paginator.page = res.data.current_page
    paginator.last_page = res.data.last_page
    paginator.total = res.data.total
  } catch {
    snackbar.showError(tr('No se pudieron cargar los planes.'))
  } finally {
    loading.value = false
  }
}

async function openKanban(plan) {
  kanbanLoading.value = true
  showKanban.value = true
  kanbanPlan.value = null
  try {
    const res = await window.axios.get('/nutrition/plans/' + plan.id)
    kanbanPlan.value = res.data
  } catch {
    snackbar.showError(tr('No se pudo cargar el plan.'))
    showKanban.value = false
  } finally {
    kanbanLoading.value = false
  }
}

const kanbanDays = computed(() => {
  if (!kanbanPlan.value?.days) return []
  return kanbanPlan.value.days.map((day, idx) => {
    const meals = (day.meals || []).map((meal) => {
      const item = meal.items?.[0]
      const recipe = item?.recipe
      return {
        id: meal.id,
        meal_code: meal.meal_code,
        scheduled_time: meal.scheduled_time || '',
        recipe_name: recipe?.name ?? '-',
        kcal: recipe?.calculated_totals?.total?.kcal ?? '-',
      }
    })
    return { day_name: dayNames[idx] || day.day_date, day_date: day.day_date, meals }
  })
})

function viewPdf(plan) {
  window.open('/nutrition/plans/' + plan.id + '/pdf', '_blank')
}

async function deletePlan(plan) {
  if (!isMine(plan)) {
    snackbar.showError(tr('Solo puedes borrar planes que tú creaste.'))
    return
  }
  const ok = await confirm.open(tr('Borrar plan'), tr`¿Borrar "${plan.title}"?`)
  if (!ok) return
  try {
    await window.axios.delete('/nutrition/plans/' + plan.id)
    snackbar.showSuccess(tr('Plan borrado.'))
    await fetchPlans(paginator.page)
  } catch {
    snackbar.showError(tr('No se pudo borrar.'))
  }
}

function daysCount(plan) {
  if (!plan.starts_on || !plan.ends_on) return '-'
  const s = new Date(plan.starts_on); const e = new Date(plan.ends_on)
  if (isNaN(s.getTime()) || isNaN(e.getTime())) return '-'
  return Math.round((e - s) / 86400000) + 1
}

onMounted(() => fetchPlans(1))
</script>

<template>
  <Head title="Planes guardados" />
  <LayoutV2>
    <template #title>Dietas - Planes Guardados</template>

    <!-- Header -->
    <div class="d-flex justify-space-between align-center mb-4">
      <div>
        <h1 class="text-h5 font-weight-bold">Planes Guardados</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Planes nutricionales semanales generados. Puedes verlos, descargarlos o borrarlos.
        </p>
      </div>
      <div class="d-flex ga-2">
        <v-btn variant="outlined" prepend-icon="mdi-arrow-left" @click="router.visit(route('v2.settings.diets'))">Volver</v-btn>
        <v-btn color="warning" variant="flat" prepend-icon="mdi-creation" @click="router.visit(route('v2.settings.diets.recipes'))">Generar Dieta IA</v-btn>
      </div>
    </div>

    <!-- Search -->
    <v-text-field
      v-model="searchQuery"
      placeholder="Buscar por nombre del plan..."
      variant="outlined"
      density="compact"
      hide-details
      prepend-inner-icon="mdi-magnify"
      clearable
      class="mb-3"
    />

    <!-- Table -->
    <v-card rounded="xl" elevation="0" border>
      <v-table hover density="compact" :loading="loading">
        <thead>
          <tr>
            <th>Nombre</th>
            <th style="width: 160px">Fechas</th>
            <th style="width: 60px">Días</th>
            <th style="width: 100px">Kcal/día</th>
            <th style="width: 180px">Paciente</th>
            <th style="width: 200px"></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="plan in filteredPlans" :key="plan.id">
            <td class="font-weight-medium">{{ plan.title }}</td>
            <td class="text-caption">{{ fmtDate(plan.starts_on) }} → {{ fmtDate(plan.ends_on) }}</td>
            <td class="text-body-2">{{ daysCount(plan) }}</td>
            <td class="text-body-2">{{ plan.target_kcal_daily ?? '-' }}</td>
            <td class="text-caption text-medium-emphasis">
              <span v-if="plan.patient">{{ plan.patient.first_name }} {{ plan.patient.paternal_last_name }}</span>
              <span v-else>—</span>
            </td>
            <td>
              <div class="d-flex justify-end ga-1">
                <v-btn size="small" variant="text" prepend-icon="mdi-eye" @click="openKanban(plan)">Ver</v-btn>
                <v-btn size="small" variant="text" prepend-icon="mdi-file-pdf-box" @click="viewPdf(plan)">PDF</v-btn>
                <v-btn v-if="isMine(plan)" size="x-small" variant="text" icon="mdi-delete" color="error" @click="deletePlan(plan)" />
              </div>
            </td>
          </tr>
        </tbody>
      </v-table>
      <EmptyState
        v-if="!loading && filteredPlans.length === 0"
        icon="mdi-calendar-blank-outline"
        title="No hay planes guardados"
        subtitle="Genera tu primera dieta semanal con IA desde la pantalla de Recetas."
      />
      <div class="d-flex align-center justify-space-between pa-3 border-t">
        <v-btn size="small" variant="text" :disabled="paginator.page <= 1" @click="fetchPlans(paginator.page - 1)">Anterior</v-btn>
        <span class="text-caption text-medium-emphasis">{{ paginator.page }} / {{ paginator.last_page }} ({{ paginator.total }})</span>
        <v-btn size="small" variant="text" :disabled="paginator.page >= paginator.last_page" @click="fetchPlans(paginator.page + 1)">Siguiente</v-btn>
      </div>
    </v-card>

    <!-- Kanban Dialog -->
    <v-dialog v-model="showKanban" max-width="1200" scrollable>
      <v-card rounded="xl">
        <v-card-title class="text-h6 font-weight-bold">{{ kanbanPlan?.title ?? 'Plan' }}</v-card-title>
        <v-card-subtitle>
          {{ fmtDate(kanbanPlan?.starts_on) }} a {{ fmtDate(kanbanPlan?.ends_on) }}
        </v-card-subtitle>
        <v-card-text>
          <div v-if="kanbanLoading" class="text-center pa-8">
            <v-progress-circular indeterminate color="primary" />
          </div>
          <div v-else class="d-flex ga-2" style="overflow-x: auto; padding-bottom: 8px">
            <div v-for="day in kanbanDays" :key="day.day_name" style="min-width: 160px; flex-shrink: 0">
              <v-card rounded="lg" variant="tonal" class="pa-2 mb-2 text-center">
                <div class="text-caption font-weight-bold text-uppercase">{{ day.day_name }}</div>
                <div class="text-caption text-medium-emphasis">{{ fmtDate(day.day_date) }}</div>
              </v-card>
              <div class="d-flex flex-column ga-1">
                <v-card v-for="meal in day.meals" :key="meal.id" rounded="lg" variant="outlined" class="pa-2">
                  <div class="d-flex justify-space-between align-center mb-1">
                    <span class="text-caption text-medium-emphasis">{{ fmtTime(meal.scheduled_time) }}</span>
                    <v-chip size="x-small" :color="mealTypeColors[meal.meal_code] || 'default'" variant="tonal">{{ mealTypeLabels[meal.meal_code] || meal.meal_code }}</v-chip>
                  </div>
                  <div class="text-body-2 font-weight-medium">{{ meal.recipe_name }}</div>
                  <div class="text-caption text-medium-emphasis">{{ meal.kcal }} kcal</div>
                </v-card>
                <div v-if="!day.meals.length" class="text-caption text-medium-emphasis text-center pa-4 font-italic">Sin comidas</div>
              </div>
            </div>
          </div>
        </v-card-text>
        <v-card-actions class="pa-4">
          <v-btn v-if="kanbanPlan?.id" color="primary" variant="flat" prepend-icon="mdi-file-pdf-box" @click="viewPdf(kanbanPlan)">Ver / Imprimir PDF</v-btn>
          <v-spacer />
          <v-btn variant="text" @click="showKanban = false">Cerrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </LayoutV2>
</template>

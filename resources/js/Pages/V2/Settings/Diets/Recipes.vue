<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import RecipeSelectorDialog from '@/Components/V2/Nutrition/RecipeSelectorDialog.vue'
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
const aiLoading = ref(false)
const recipes = ref([])
const paginator = reactive({ page: 1, last_page: 1, total: 0 })
const searchQuery = ref('')

const foodsCache = ref([])
const foodsLoading = ref(false)

const showRecipeDialog = ref(false)
const savingRecipe = ref(false)
const recipeForm = reactive(resetRecipeForm())
const recipeTab = ref('info')

const weeklyPlanResult = ref(null)
const showWeeklyPlanDialog = ref(false)

/* AI Plan Wizard */
const showPlanWizard = ref(false)
const planWizardStep = ref(1)
const planConfig = reactive({
  title: '',
  starts_on: new Date().toISOString().split('T')[0],
  ends_on: (() => { const d = new Date(); d.setDate(d.getDate() + 6); return d.toISOString().split('T')[0] })(),
  target_kcal: null,
  notes: '',
  recipe_ids: [],
  patient_id: null,
})
const patientOptions = ref([])
const patientLoading = ref(false)
const selectedPatient = ref(null)
let patientSearchTimer = null
function searchPatients(val) {
  const query = (val || '').trim()
  if (query.length < 2) { patientOptions.value = selectedPatient.value ? [selectedPatient.value] : []; return }
  if (patientSearchTimer) clearTimeout(patientSearchTimer)
  patientLoading.value = true
  patientSearchTimer = setTimeout(async () => {
    try {
      const res = await window.axios.get('/api/patients/search', { params: { q: query, light: 1, limit: 15 } })
      const list = (res.data || []).map(p => ({ id: p.id, label: p.full_name }))
      if (selectedPatient.value && !list.find(p => p.id === selectedPatient.value.id)) {
        list.unshift(selectedPatient.value)
      }
      patientOptions.value = list
    } catch { patientOptions.value = selectedPatient.value ? [selectedPatient.value] : [] }
    finally { patientLoading.value = false }
  }, 280)
}
async function onPatientSelect(p) {
  selectedPatient.value = p
  planConfig.patient_id = p?.id ?? null
  patientAnthropometry.value = null
  if (p?.id) await loadPatientAnthropometry(p.id)
}
function clearPatient() {
  selectedPatient.value = null
  planConfig.patient_id = null
  patientOptions.value = []
  patientAnthropometry.value = null
}

/* Anthropometry + calorie estimate for the selected patient */
const patientAnthropometry = ref(null) // { measurements, latest, patient: {age,gender}, maintenance_estimate }
const anthropometryLoading = ref(false)
const selectedActivity = ref('moderate')
const selectedGoal = ref('maintain')
const selectedMethod = ref('mifflin')
const customCalc = ref(null) // recomputed estimate when activity/goal change

const methodOptions = [
  { title: 'Mifflin–St Jeor', value: 'mifflin' },
  { title: 'Harris-Benedict (+ETA)', value: 'harris_benedict' },
  { title: tr('Método rápido (peso × 23/24)'), value: 'quick' },
]
const activityOptions = [
  { title: tr('Sedentario (sin ejercicio)'), value: 'sedentary' },
  { title: tr('Actividad ligera (1-3 días/sem)'), value: 'light' },
  { title: tr('Actividad moderada (3-5 días/sem)'), value: 'moderate' },
  { title: tr('Muy activo (6-7 días/sem)'), value: 'very_active' },
  { title: tr('Atleta / trabajo físico pesado'), value: 'extra_active' },
]
const goalOptions = [
  { title: tr('Mantener peso'), value: 'maintain' },
  { title: tr('Bajar suave (-250 kcal)'), value: 'mild_loss' },
  { title: tr('Bajar (-500 kcal)'), value: 'loss' },
  { title: tr('Bajar rápido (-750 kcal)'), value: 'aggressive_loss' },
  { title: tr('Subir suave (+250 kcal)'), value: 'mild_gain' },
  { title: tr('Subir (+500 kcal)'), value: 'gain' },
]

async function loadPatientAnthropometry(patientId) {
  anthropometryLoading.value = true
  try {
    const res = await window.axios.get(`/patients/${patientId}/anthropometrics`)
    patientAnthropometry.value = res.data
    if (res.data?.maintenance_estimate) {
      await recomputeCalc()
    }
  } catch {
    patientAnthropometry.value = null
  } finally {
    anthropometryLoading.value = false
  }
}

async function recomputeCalc() {
  const a = patientAnthropometry.value
  if (!a?.latest || !a.patient?.age || !a.patient?.gender) return
  try {
    const res = await window.axios.post('/nutrition/calculator', {
      weight_kg: a.latest.weight_kg,
      height_cm: a.latest.height_cm,
      age: a.patient.age,
      sex: a.patient.gender,
      activity: selectedActivity.value,
      goal: selectedGoal.value,
      method: selectedMethod.value,
      waist_cm: a.latest.waist_cm || null,
      hip_cm: a.latest.hip_cm || null,
    })
    customCalc.value = res.data
    // Auto-apply to planConfig.target_kcal so the IA receives the recommended value.
    planConfig.target_kcal = res.data.target_kcal
  } catch { customCalc.value = null }
}
const planDaysCount = computed(() => {
  if (!planConfig.starts_on || !planConfig.ends_on) return 0
  const s = new Date(planConfig.starts_on)
  const e = new Date(planConfig.ends_on)
  return Math.max(1, Math.round((e - s) / 86400000) + 1)
})

function openPlanWizard() {
  planWizardStep.value = 1
  planConfig.title = ''
  planConfig.starts_on = new Date().toISOString().split('T')[0]
  const d = new Date(); d.setDate(d.getDate() + 6)
  planConfig.ends_on = d.toISOString().split('T')[0]
  planConfig.target_kcal = null
  planConfig.notes = ''
  planConfig.recipe_ids = []
  planConfig.patient_id = null
  selectedPatient.value = null
  patientOptions.value = []
  patientAnthropometry.value = null
  customCalc.value = null
  selectedActivity.value = 'moderate'
  selectedGoal.value = 'maintain'
  showPlanWizard.value = true
}
const mealTypeOptions = [
  { title: tr('Desayuno'), value: 'desayuno' },
  { title: tr('Colacion AM'), value: 'colacion1' },
  { title: tr('Comida'), value: 'comida' },
  { title: tr('Colacion PM'), value: 'colacion2' },
  { title: tr('Cena'), value: 'cena' },
  { title: tr('Post-entreno'), value: 'post-entreno' },
]

const mealTypeLabels = { desayuno: tr('Desayuno'), colacion1: tr('Colacion AM'), comida: tr('Comida'), colacion2: tr('Colacion PM'), cena: tr('Cena'), 'post-entreno': tr('Post-entreno') }
const mealTypeColors = { desayuno: 'amber', colacion1: 'lime', comida: 'info', colacion2: 'purple', cena: 'indigo', 'post-entreno': 'error' }

/* Save as Template */
const savingTemplate = ref(false)
const showTemplateNameDialog = ref(false)
const templateName = ref('')

/* Recipe Selector for Swap */
const showRecipeSelector = ref(false)
const swapTarget = reactive({ mealId: null, mealCode: null })
const swappingRecipe = ref(false)

function resetItem() { return { food: null, portion_id: null, quantity: 1, unit: '', grams: null, notes: '', portionsOptions: [] } }
function resetRecipeForm() { return { id: null, name: '', meal_type: '', tagsText: '', portions: 1, instructions: '', items: [resetItem()] } }

const tagsArray = computed(() => {
  const parts = (recipeForm.tagsText || '').split(',').map((s) => s.trim()).filter(Boolean)
  return parts.length ? parts : []
})

const filteredRecipes = computed(() => {
  if (!searchQuery.value.trim()) return recipes.value
  const query = searchQuery.value.toLowerCase().trim()
  return recipes.value.filter((r) => {
    const name = (r.name || '').toLowerCase()
    const mt = (r.meal_type || '').toLowerCase()
    const tags = Array.isArray(r.tags) ? r.tags.join(' ').toLowerCase() : ''
    return name.includes(query) || mt.includes(query) || tags.includes(query)
  })
})

async function fetchRecipes(page = 1) {
  loading.value = true
  try {
    const res = await window.axios.get('/nutrition/recipes', { params: { page, per_page: 50 } })
    recipes.value = res.data.data || []
    paginator.page = res.data.current_page
    paginator.last_page = res.data.last_page
    paginator.total = res.data.total
  } catch { snackbar.showError(tr('No se pudieron cargar recetas.')) }
  finally { loading.value = false }
}

async function searchFoods(val) {
  const query = (val || '').trim()
  const selected = recipeForm.items.map((it) => it.food).filter(Boolean)
  foodsLoading.value = true
  try {
    const params = { per_page: 25 }
    if (query) params.q = query
    const res = await window.axios.get('/nutrition/foods', { params })
    const results = res.data.data || []
    const selectedIds = new Set(selected.map((f) => f.id))
    foodsCache.value = [...selected, ...results.filter((f) => !selectedIds.has(f.id))]
  } catch { foodsCache.value = selected }
  finally { foodsLoading.value = false }
}

async function loadPortionsForItem(item) {
  item.portionsOptions = []; item.portion_id = null
  if (!item.food || !item.food.id) return
  try {
    if (Array.isArray(item.food.portions) && item.food.portions.length) { item.portionsOptions = item.food.portions; return }
    const res = await window.axios.get('/nutrition/foods/' + item.food.id + '/portions')
    item.portionsOptions = res.data || []
  } catch { item.portionsOptions = [] }
}

function openCreateRecipe() {
  Object.assign(recipeForm, resetRecipeForm())
  showRecipeDialog.value = true
  searchFoods('')
}

function openEditRecipe(row) {
  Object.assign(recipeForm, resetRecipeForm())
  recipeForm.id = row.id; recipeForm.name = row.name || ''; recipeForm.meal_type = row.meal_type || ''
  recipeForm.tagsText = Array.isArray(row.tags) ? row.tags.join(', ') : ''
  recipeForm.portions = Number(row.portions ?? 1); recipeForm.instructions = row.instructions || ''
  const items = (row.items || []).map((it) => {
    const item = resetItem()
    item.food = it.food || { id: it.food_id, name: it.food?.name }
    item.portion_id = it.portion_id ?? null; item.quantity = Number(it.quantity ?? 1)
    item.unit = it.unit || ''; item.grams = it.grams ?? null; item.notes = it.notes || ''
    item.portionsOptions = Array.isArray(it.food?.portions) ? it.food.portions : []
    return item
  })
  recipeForm.items = items.length ? items : [resetItem()]
  foodsCache.value = recipeForm.items.map((it) => it.food).filter(Boolean)
  showRecipeDialog.value = true
  recipeForm.items.forEach((it) => loadPortionsForItem(it))
  searchFoods('')
}

function addItem() { recipeForm.items.push(resetItem()) }
function removeItem(idx) { if (recipeForm.items.length <= 1) return; recipeForm.items.splice(idx, 1) }

async function saveRecipe() {
  savingRecipe.value = true
  try {
    const payload = { name: recipeForm.name, meal_type: recipeForm.meal_type || null, tags: tagsArray.value.length ? tagsArray.value : null, instructions: recipeForm.instructions || null, portions: Number(recipeForm.portions ?? 1), items: recipeForm.items.map((it) => ({ food_id: it.food ? it.food.id : null, portion_id: it.portion_id || null, quantity: Number(it.quantity ?? 1), unit: it.unit || null, grams: it.grams != null && it.grams !== '' ? Number(it.grams) : null, notes: it.notes || null })) }
    if (recipeForm.id) {
      await window.axios.put('/nutrition/recipes/' + recipeForm.id, payload)
      snackbar.showSuccess(tr('Receta actualizada.'))
    } else {
      await window.axios.post('/nutrition/recipes', payload)
      snackbar.showSuccess(tr('Receta creada.'))
    }
    showRecipeDialog.value = false
    await fetchRecipes(paginator.page)
  } catch { snackbar.showError(tr('No se pudo guardar la receta.')) }
  finally { savingRecipe.value = false }
}

async function deactivateRecipe(row) {
  const ok = await confirm.open(tr('Desactivar receta'), tr`Desactivar "${row.name}"?`)
  if (!ok) return
  try {
    await window.axios.delete('/nutrition/recipes/' + row.id)
    snackbar.showSuccess(tr('Receta desactivada.'))
    await fetchRecipes(paginator.page)
  } catch { snackbar.showError(tr('No se pudo desactivar.')) }
}

async function generateAiRecipe() {
  aiLoading.value = true
  try {
    await window.axios.post('/nutrition/recipes/ai-generate')
    snackbar.showSuccess(tr('Receta generada con IA.'))
    await fetchRecipes(1)
  } catch (e) { snackbar.showError(e.response?.data?.message || 'No se pudo generar la receta.') }
  finally { aiLoading.value = false }
}

/* Weekly Plan Kanban */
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
const kanbanDays = computed(() => {
  if (!weeklyPlanResult.value?.days) return []
  return weeklyPlanResult.value.days.map((day, idx) => {
    const meals = (day.meals || []).map((meal) => {
      const item = meal.items?.[0]; const recipe = item?.recipe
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

async function generateWeeklyPlan() {
  aiLoading.value = true
  try {
    const payload = {}
    if (planConfig.title) payload.title = planConfig.title
    if (planConfig.starts_on) payload.starts_on = planConfig.starts_on
    if (planConfig.ends_on) payload.ends_on = planConfig.ends_on
    if (planConfig.target_kcal) payload.target_kcal = planConfig.target_kcal
    if (planConfig.notes) payload.notes = planConfig.notes
    if (planConfig.recipe_ids.length) payload.recipe_ids = planConfig.recipe_ids
    if (planConfig.patient_id) payload.patient_id = planConfig.patient_id

    // Async path: dispatch to queue + open dedicated tab for progress.
    const res = await window.axios.post('/nutrition/plans/ai-generate-async', payload)
    const viewUrl = res.data?.view_url
    if (viewUrl) window.open(viewUrl, '_blank')
    showPlanWizard.value = false
    snackbar.showSuccess(tr('Generación en proceso. Te abrimos una pestaña con el progreso.'))
  } catch (e) {
    snackbar.showError(e.response?.data?.message || 'No se pudo iniciar la generación.')
  } finally {
    aiLoading.value = false
  }
}

function viewPlanPdf() {
  if (!weeklyPlanResult.value?.id) return
  window.open(`/nutrition/plans/${weeklyPlanResult.value.id}/pdf`, '_blank')
}

/* Save as Template */
function openSaveAsTemplate() {
  templateName.value = weeklyPlanResult.value?.title || ''
  showTemplateNameDialog.value = true
}

async function saveAsTemplate() {
  if (!weeklyPlanResult.value?.id) return
  savingTemplate.value = true
  try {
    await window.axios.post(`/nutrition/plans/${weeklyPlanResult.value.id}/save-as-template`, {
      name: templateName.value || null,
      is_public: false,
    })
    snackbar.showSuccess(tr('Plantilla guardada exitosamente.'))
    showTemplateNameDialog.value = false
  } catch { snackbar.showError(tr('No se pudo guardar la plantilla.')) }
  finally { savingTemplate.value = false }
}

/* Swap Recipe */
function openRecipeSelector(meal) {
  swapTarget.mealId = meal.id
  swapTarget.mealCode = meal.meal_code
  showRecipeSelector.value = true
}

async function handleRecipeSwap(recipe) {
  if (!weeklyPlanResult.value?.id || !swapTarget.mealId) return
  swappingRecipe.value = true
  try {
    const res = await window.axios.put(
      `/nutrition/plans/${weeklyPlanResult.value.id}/meals/${swapTarget.mealId}/swap-recipe`,
      { recipe_id: recipe.id },
    )
    weeklyPlanResult.value = res.data
    snackbar.showSuccess(tr('Receta intercambiada.'))
  } catch { snackbar.showError(tr('No se pudo intercambiar la receta.')) }
  finally { swappingRecipe.value = false }
}

watch(() => recipeForm.items.map((it) => (it.food ? it.food.id : null)), () => {
  recipeForm.items.forEach((it) => loadPortionsForItem(it))
})
/* AI Instructions */
const generatingInstructions = ref(false)

async function generateAiInstructions() {
  if (!recipeForm.name || recipeForm.items.length === 0) return
  generatingInstructions.value = true
  try {
    const ingredientNames = recipeForm.items
      .map(it => it.food?.name || it.food?.title || '')
      .filter(Boolean)
    if (!ingredientNames.length) { snackbar.showError(tr('Agrega ingredientes primero.')); return }
    const res = await window.axios.post('/nutrition/recipes/ai-instructions', {
      recipe_name: recipeForm.name,
      ingredients: ingredientNames,
    })
    recipeForm.instructions = res.data.instructions
    snackbar.showSuccess(tr('Instrucciones generadas con IA.'))
  } catch (e) { snackbar.showError(e.response?.data?.message || 'No se pudieron generar las instrucciones.') }
  finally { generatingInstructions.value = false }
}

onMounted(() => fetchRecipes(1))
</script>

<template>
  <Head title="Recetas" v-contexto:nutricion />
  <LayoutV2 v-contexto:nutricion>
    <template #title>Dietas - Recetas</template>

    <!-- Header -->
    <div class="d-flex justify-space-between align-center mb-4">
      <div>
        <h1 class="text-h5 font-weight-bold">Recetas</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">Platillos con ingredientes y porciones.</p>
      </div>
      <div class="d-flex ga-2">
        <v-btn variant="outlined" prepend-icon="mdi-arrow-left" @click="router.visit(route('v2.settings.diets'))">Volver</v-btn>
        <v-btn color="secondary" variant="flat" prepend-icon="mdi-creation" :loading="aiLoading" @click="generateAiRecipe">Receta IA</v-btn>
        <v-btn color="warning" variant="flat" prepend-icon="mdi-calendar" :loading="aiLoading" @click="openPlanWizard">Dieta IA</v-btn>
        <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openCreateRecipe">Nueva</v-btn>
      </div>
    </div>

    <!-- Search -->
    <v-text-field v-model="searchQuery" placeholder="Buscar por nombre, tipo de comida o tags..." variant="outlined" density="compact" hide-details prepend-inner-icon="mdi-magnify" clearable class="mb-3" />
    <div v-if="searchQuery" class="text-caption text-medium-emphasis mb-2">Mostrando {{ filteredRecipes.length }} de {{ recipes.length }} recetas</div>

    <!-- Table -->
    <v-card rounded="xl" elevation="0" border>
      <v-table hover density="compact" :loading="loading">
        <thead><tr><th>Nombre</th><th style="width: 120px">Tipo</th><th style="width: 60px">Items</th><th style="width: 70px">kcal</th><th style="width: 100px"></th></tr></thead>
        <tbody>
          <tr v-for="recipe in filteredRecipes" :key="recipe.id">
            <td class="font-weight-medium">{{ recipe.name }}</td>
            <td>
              <v-chip v-if="recipe.meal_type" size="x-small" :color="mealTypeColors[recipe.meal_type] || 'default'" variant="tonal">{{ mealTypeLabels[recipe.meal_type] || recipe.meal_type }}</v-chip>
              <span v-else class="text-caption text-medium-emphasis">-</span>
            </td>
            <td class="text-caption text-medium-emphasis">{{ (recipe.items || []).length }}</td>
            <td class="text-body-2">{{ recipe.calculated_totals?.total?.kcal ?? '-' }}</td>
            <td>
              <div class="d-flex justify-end align-center ga-1">
                <template v-if="isMine(recipe)">
                  <v-btn size="x-small" variant="text" icon="mdi-pencil" @click="openEditRecipe(recipe)" />
                  <v-btn size="x-small" variant="text" icon="mdi-delete" color="error" @click="deactivateRecipe(recipe)" />
                </template>
                <v-chip v-else-if="recipe.creator?.name" size="x-small" color="info" variant="tonal" prepend-icon="mdi-account">{{ recipe.creator.name }}</v-chip>
              </div>
            </td>
          </tr>
        </tbody>
      </v-table>
      <EmptyState v-if="!loading && filteredRecipes.length === 0" icon="mdi-book-open-variant" title="No hay recetas" />
      <div class="d-flex align-center justify-space-between pa-3 border-t">
        <v-btn size="small" variant="text" :disabled="paginator.page <= 1" @click="fetchRecipes(paginator.page - 1)">Anterior</v-btn>
        <span class="text-caption text-medium-emphasis">{{ paginator.page }} / {{ paginator.last_page }} ({{ paginator.total }})</span>
        <v-btn size="small" variant="text" :disabled="paginator.page >= paginator.last_page" @click="fetchRecipes(paginator.page + 1)">Siguiente</v-btn>
      </div>
    </v-card>

    <!-- Recipe Dialog -->
    <v-dialog v-model="showRecipeDialog" max-width="900" persistent scrollable>
      <v-card rounded="xl" class="recipe-editor-dialog">
        <v-card-title class="d-flex align-center ga-3 pa-4">
          <v-avatar color="primary" size="40"><v-icon icon="mdi-book-open-variant" /></v-avatar>
          <div><div class="text-h6 font-weight-bold">{{ recipeForm.id ? 'Editar Receta' : 'Nueva Receta' }}</div><div class="text-caption text-medium-emphasis">Detalles, ingredientes e instrucciones</div></div>
        </v-card-title>
        <v-card-text style="min-height: 320px">
          <v-tabs v-model="recipeTab" class="mb-4">
            <v-tab value="info" prepend-icon="mdi-information-outline">Informacion</v-tab>
            <v-tab value="items" prepend-icon="mdi-cart-outline">Ingredientes <v-badge v-if="recipeForm.items.length" :content="recipeForm.items.length" color="success" inline /></v-tab>
            <v-tab value="instructions" prepend-icon="mdi-format-list-numbered">Instrucciones</v-tab>
          </v-tabs>

          <v-tabs-window v-model="recipeTab">
            <v-tabs-window-item value="info">
              <v-text-field v-model="recipeForm.name" placeholder="Nombre de la receta" variant="outlined" hide-details class="mb-3" />
              <v-row dense>
                <v-col cols="12" sm="4"><v-select v-model="recipeForm.meal_type" :items="mealTypeOptions" item-title="title" item-value="value" label="Tipo de comida" variant="outlined" /></v-col>
                <v-col cols="6" sm="4"><v-text-field v-model.number="recipeForm.portions" label="Porciones" type="number" variant="outlined" /></v-col>
                <v-col cols="6" sm="4"><v-text-field v-model="recipeForm.tagsText" label="Tags" variant="outlined" hint="Separados por coma" persistent-hint /></v-col>
              </v-row>
              <div v-if="tagsArray.length" class="d-flex flex-wrap ga-1 mt-2">
                <v-chip v-for="tag in tagsArray" :key="tag" size="small" color="info" variant="tonal">{{ tag }}</v-chip>
              </div>
            </v-tabs-window-item>

            <v-tabs-window-item value="items">
              <div class="d-flex justify-space-between align-center mb-3">
                <p class="text-body-2 text-medium-emphasis">Agrega los ingredientes con sus cantidades.</p>
                <v-btn size="small" color="success" variant="outlined" prepend-icon="mdi-plus" @click="addItem">Agregar</v-btn>
              </div>
              <div class="d-flex flex-column ga-3" style="max-height: 400px; overflow-y: auto">
                <v-card v-for="(it, idx) in recipeForm.items" :key="idx" rounded="lg" variant="outlined" class="pa-3 ingredient-card" style="flex-shrink: 0">
                  <div class="d-flex align-center ga-2 mb-2">
                    <v-avatar color="primary" size="24" variant="tonal"><span class="text-caption font-weight-bold">{{ idx + 1 }}</span></v-avatar>
                    <v-autocomplete v-model="it.food" :items="foodsCache" item-title="name" item-value="id" :loading="foodsLoading" placeholder="Busca ingrediente..." variant="outlined" density="compact" hide-details return-object class="flex-grow-1" @update:search="searchFoods">
                      <template #selection="{ item }">{{ item.title }}</template>
                    </v-autocomplete>
                    <v-btn size="x-small" variant="text" icon="mdi-close" color="error" @click="removeItem(idx)" />
                  </div>
                  <v-row dense class="ml-8">
                    <v-col cols="4"><v-text-field v-model.number="it.quantity" label="Cantidad" type="number" variant="outlined" density="compact" hide-details /></v-col>
                    <v-col cols="4"><v-text-field v-model="it.unit" label="Unidad" variant="outlined" density="compact" hide-details placeholder="g" /></v-col>
                    <v-col cols="4"><v-select v-model="it.portion_id" :items="it.portionsOptions" item-title="label" item-value="id" label="Porcion" variant="outlined" density="compact" hide-details /></v-col>
                  </v-row>
                </v-card>
              </div>
              <EmptyState v-if="recipeForm.items.length === 0" icon="mdi-food-variant" title="Sin ingredientes" subtitle="Agrega al menos uno." />
            </v-tabs-window-item>

            <v-tabs-window-item value="instructions">
              <div class="d-flex justify-space-between align-center mb-3">
                <p class="text-body-2 text-medium-emphasis">Escribe los pasos de preparacion de forma clara y ordenada.</p>
                <v-btn size="small" color="warning" variant="tonal" prepend-icon="mdi-creation" :loading="generatingInstructions" :disabled="!recipeForm.name || recipeForm.items.length === 0" @click="generateAiInstructions">Generar con IA</v-btn>
              </div>
              <v-textarea v-model="recipeForm.instructions" variant="outlined" rows="10" placeholder="1. Preparar los ingredientes..." />
              <v-alert type="info" variant="tonal" density="compact" rounded="lg" class="mt-3" icon="mdi-information">
                Tip: Numera los pasos para mayor claridad. Incluye tiempos de coccion y temperaturas.
              </v-alert>
            </v-tabs-window-item>
          </v-tabs-window>
        </v-card-text>
        <v-card-actions class="pa-4">
          <span class="text-caption text-medium-emphasis">{{ recipeForm.items.length }} ingrediente{{ recipeForm.items.length !== 1 ? 's' : '' }}</span>
          <v-spacer />
          <v-btn variant="text" @click="showRecipeDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" prepend-icon="mdi-check" :loading="savingRecipe" @click="saveRecipe">Guardar Receta</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Weekly Plan Dialog: Kanban -->
    <v-dialog v-model="showWeeklyPlanDialog" max-width="1200">
      <v-card rounded="xl">
        <v-card-title class="text-h6 font-weight-bold">Plan Semanal IA</v-card-title>
        <v-card-subtitle>{{ weeklyPlanResult?.title }} &mdash; {{ fmtDate(weeklyPlanResult?.starts_on) }} a {{ fmtDate(weeklyPlanResult?.ends_on) }}</v-card-subtitle>
        <v-card-text>
          <div class="d-flex ga-2" style="overflow-x: auto; padding-bottom: 8px">
            <div v-for="day in kanbanDays" :key="day.day_name" style="min-width: 160px; flex-shrink: 0">
              <v-card rounded="lg" variant="tonal" class="pa-2 mb-2 text-center">
                <div class="text-caption font-weight-bold text-uppercase">{{ day.day_name }}</div>
                <div class="text-caption text-medium-emphasis">{{ fmtDate(day.day_date) }}</div>
              </v-card>
              <div class="d-flex flex-column ga-1">
                <v-card
                  v-for="meal in day.meals"
                  :key="meal.id"
                  rounded="lg"
                  variant="outlined"
                  class="pa-2 meal-card"
                  style="cursor: pointer"
                  @click="openRecipeSelector(meal)"
                >
                  <div class="d-flex justify-space-between align-center mb-1">
                    <span class="text-caption text-medium-emphasis">{{ fmtTime(meal.scheduled_time) }}</span>
                    <v-chip size="x-small" :color="mealTypeColors[meal.meal_code] || 'default'" variant="tonal">{{ mealTypeLabels[meal.meal_code] || meal.meal_code }}</v-chip>
                  </div>
                  <div class="d-flex justify-space-between align-center">
                    <div>
                      <div class="text-body-2 font-weight-medium">{{ meal.recipe_name }}</div>
                      <div class="text-caption text-medium-emphasis">{{ meal.kcal }} kcal</div>
                    </div>
                    <v-icon icon="mdi-swap-horizontal" size="16" color="medium-emphasis" />
                  </div>
                </v-card>
                <div v-if="!day.meals.length" class="text-caption text-medium-emphasis text-center pa-4 font-italic">Sin comidas</div>
              </div>
            </div>
          </div>
        </v-card-text>
        <v-card-actions class="pa-4">
          <v-btn
            v-if="weeklyPlanResult?.id"
            color="primary"
            variant="flat"
            prepend-icon="mdi-file-pdf-box"
            @click="viewPlanPdf"
          >Ver / Imprimir PDF</v-btn>
          <v-btn
            v-if="weeklyPlanResult?.id"
            color="secondary"
            variant="flat"
            prepend-icon="mdi-content-save-outline"
            @click="openSaveAsTemplate"
          >Guardar como Plantilla</v-btn>
          <v-spacer />
          <v-btn variant="text" @click="showWeeklyPlanDialog = false">Cerrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Template Name Dialog -->
    <v-dialog v-model="showTemplateNameDialog" max-width="450">
      <v-card rounded="xl">
        <v-card-title class="text-h6 font-weight-bold pa-4">Guardar como Plantilla</v-card-title>
        <v-card-text>
          <v-text-field
            v-model="templateName"
            label="Nombre de la plantilla"
            variant="outlined"
            hide-details
            placeholder="Ej: Plan bajo en carbohidratos"
          />
        </v-card-text>
        <v-card-actions class="pa-4">
          <v-spacer />
          <v-btn variant="text" @click="showTemplateNameDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" prepend-icon="mdi-check" :loading="savingTemplate" @click="saveAsTemplate">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Plan Wizard Dialog -->
    <v-dialog v-model="showPlanWizard" max-width="600" persistent>
      <v-card rounded="xl">
        <v-card-title class="d-flex align-center ga-3 pa-4">
          <v-avatar color="warning" size="40"><v-icon icon="mdi-calendar-star" /></v-avatar>
          <div>
            <div class="text-h6 font-weight-bold">Generar Plan Nutricional con IA</div>
            <div class="text-caption text-medium-emphasis">Paso {{ planWizardStep }} de 2</div>
          </div>
        </v-card-title>
        <v-card-text>
          <!-- Step 1: Configuration -->
          <div v-if="planWizardStep === 1">
            <v-text-field v-model="planConfig.title" label="Nombre del plan" variant="outlined" density="compact" placeholder="Ej: Plan bajo en carbohidratos" class="mb-3" hide-details />
            <v-autocomplete
              :model-value="selectedPatient"
              :items="patientOptions"
              item-title="label"
              item-value="id"
              return-object
              label="Paciente (opcional)"
              placeholder="Busca por nombre (mín. 2 letras)"
              variant="outlined"
              density="compact"
              :loading="patientLoading"
              hide-details
              clearable
              class="mb-3"
              prepend-inner-icon="mdi-account-search"
              no-data-text="Escribe al menos 2 letras..."
              @update:search="searchPatients"
              @update:model-value="onPatientSelect"
              @click:clear="clearPatient"
            >
              <template #append>
                <v-tooltip text="Si no seleccionas paciente, el PDF mostrará N/A." location="left">
                  <template #activator="{ props }">
                    <v-icon v-bind="props" size="small" color="medium-emphasis">mdi-information-outline</v-icon>
                  </template>
                </v-tooltip>
              </template>
            </v-autocomplete>

            <!-- Anthropometry + calorie calculator (auto-populated from patient) -->
            <v-card v-if="selectedPatient && !anthropometryLoading && patientAnthropometry?.latest" rounded="lg" color="primary" variant="tonal" class="pa-3 mb-3">
              <div class="d-flex align-center justify-space-between mb-2">
                <span class="text-caption font-weight-bold text-uppercase">Antropometría reciente</span>
                <v-chip size="x-small" variant="flat" color="primary">
                  {{ patientAnthropometry.latest.weight_kg }} kg · {{ patientAnthropometry.latest.height_cm }} cm · IMC {{ patientAnthropometry.latest.bmi }}
                </v-chip>
              </div>
              <v-row dense>
                <v-col cols="12" sm="4">
                  <v-select v-model="selectedMethod" :items="methodOptions" item-title="title" item-value="value" label="Fórmula" density="compact" variant="outlined" hide-details @update:model-value="recomputeCalc" />
                </v-col>
                <v-col cols="6" sm="4">
                  <v-select v-model="selectedActivity" :items="activityOptions" item-title="title" item-value="value" label="Actividad física" density="compact" variant="outlined" hide-details @update:model-value="recomputeCalc" />
                </v-col>
                <v-col cols="6" sm="4">
                  <v-select v-model="selectedGoal" :items="goalOptions" item-title="title" item-value="value" label="Objetivo" density="compact" variant="outlined" hide-details @update:model-value="recomputeCalc" />
                </v-col>
              </v-row>
              <v-alert v-if="customCalc" type="success" density="compact" rounded="lg" variant="tonal" class="mt-2" icon="mdi-calculator">
                <div class="text-caption">
                  <strong>Recomendación ({{ customCalc.method_label }}):</strong> {{ customCalc.target_kcal }} kcal/día
                  <span v-if="customCalc.method === 'harris_benedict'" class="text-medium-emphasis">
                    (GEB {{ customCalc.bmr }} + ETA {{ customCalc.eta }} + AF {{ customCalc.af_kcal }}{{ customCalc.goal_delta_kcal !== 0 ? (customCalc.goal_delta_kcal > 0 ? ' +' : ' ') + customCalc.goal_delta_kcal + ' kcal' : '' }})
                  </span>
                  <span v-else class="text-medium-emphasis">
                    ({{ customCalc.method === 'quick' ? 'base' : 'TMB' }} {{ customCalc.bmr }} × {{ customCalc.activity_factor }}{{ customCalc.goal_delta_kcal !== 0 ? (customCalc.goal_delta_kcal > 0 ? ' +' : ' ') + customCalc.goal_delta_kcal + ' kcal' : '' }})
                  </span>
                  <br>Se aplicará automáticamente al objetivo calórico abajo.
                </div>
                <div v-if="customCalc.weight" class="d-flex flex-wrap ga-1 mt-2">
                  <v-chip v-if="customCalc.weight.ideal_weight_kg" size="x-small" variant="outlined">Peso ideal {{ customCalc.weight.ideal_weight_kg }} kg</v-chip>
                  <v-chip v-if="customCalc.weight.adjusted_weight_kg" size="x-small" variant="outlined">Peso ajustado {{ customCalc.weight.adjusted_weight_kg }} kg</v-chip>
                  <v-chip v-if="customCalc.weight.bmi" size="x-small" variant="outlined">IMC {{ customCalc.weight.bmi }}</v-chip>
                  <v-chip v-if="customCalc.weight.whr" size="x-small" variant="outlined">ICC {{ customCalc.weight.whr }}</v-chip>
                </div>
              </v-alert>
            </v-card>
            <v-alert v-else-if="selectedPatient && !anthropometryLoading && !patientAnthropometry?.latest" type="warning" variant="tonal" density="compact" rounded="lg" class="mb-3" icon="mdi-scale-bathroom">
              <div class="text-caption">
                Este paciente aún no tiene mediciones antropométricas registradas.
                Sin ellas, la IA usará el objetivo calórico que ingreses manualmente.
              </div>
            </v-alert>
            <div v-else-if="anthropometryLoading" class="text-center pa-2">
              <v-progress-circular indeterminate size="20" color="primary" />
              <span class="text-caption text-medium-emphasis ml-2">Cargando antropometría...</span>
            </div>
            <v-row dense class="mb-3">
              <v-col cols="6">
                <v-text-field v-model="planConfig.starts_on" label="Fecha inicio" type="date" variant="outlined" density="compact" hide-details />
              </v-col>
              <v-col cols="6">
                <v-text-field v-model="planConfig.ends_on" label="Fecha fin" type="date" variant="outlined" density="compact" hide-details />
              </v-col>
            </v-row>
            <v-chip v-if="planDaysCount > 0" color="info" variant="tonal" size="small" class="mb-3">Plan de {{ planDaysCount }} dia{{ planDaysCount !== 1 ? 's' : '' }}</v-chip>
            <v-text-field v-model.number="planConfig.target_kcal" label="Objetivo calorico diario (opcional)" type="number" variant="outlined" density="compact" hide-details suffix="kcal" class="mb-3" />
            <v-textarea v-model="planConfig.notes" label="Notas/restricciones para la IA (opcional)" variant="outlined" rows="3" density="compact" hide-details placeholder="Ej: Sin gluten, bajo en sodio, paciente diabetico..." />
          </div>

          <!-- Step 2: Recipe selection -->
          <div v-if="planWizardStep === 2">
            <p class="text-body-2 text-medium-emphasis mb-3">Selecciona recetas base (opcional). Si no seleccionas ninguna, la IA usara todas las disponibles.</p>
            <div v-if="recipes.length === 0" class="text-center pa-4">
              <v-icon icon="mdi-information-outline" color="info" size="32" class="mb-2" />
              <p class="text-body-2 text-medium-emphasis">No hay recetas. La IA generara nuevas automaticamente.</p>
            </div>
            <div v-else style="max-height: 350px; overflow-y: auto">
              <v-checkbox
                v-for="recipe in recipes"
                :key="recipe.id"
                :model-value="planConfig.recipe_ids.includes(recipe.id)"
                @update:model-value="val => val ? planConfig.recipe_ids.push(recipe.id) : planConfig.recipe_ids.splice(planConfig.recipe_ids.indexOf(recipe.id), 1)"
                :label="`${recipe.name} (${recipe.calculated_totals?.total?.kcal ?? '?'} kcal)`"
                density="compact"
                hide-details
              />
            </div>
            <v-chip v-if="planConfig.recipe_ids.length" color="success" variant="tonal" size="small" class="mt-2">{{ planConfig.recipe_ids.length }} receta{{ planConfig.recipe_ids.length !== 1 ? 's' : '' }} seleccionada{{ planConfig.recipe_ids.length !== 1 ? 's' : '' }}</v-chip>
          </div>
        </v-card-text>
        <v-card-actions class="pa-4">
          <v-btn v-if="planWizardStep > 1" variant="text" @click="planWizardStep--">Anterior</v-btn>
          <v-spacer />
          <v-btn variant="text" @click="showPlanWizard = false">Cancelar</v-btn>
          <v-btn v-if="planWizardStep < 2" color="primary" variant="flat" @click="planWizardStep++">Siguiente</v-btn>
          <v-btn v-else color="warning" variant="flat" prepend-icon="mdi-creation" :loading="aiLoading" @click="generateWeeklyPlan">Generar con IA</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Recipe Selector Dialog -->
    <RecipeSelectorDialog
      v-model="showRecipeSelector"
      :meal-code="swapTarget.mealCode"
      @recipe-selected="handleRecipeSwap"
    />
  </LayoutV2>
</template>

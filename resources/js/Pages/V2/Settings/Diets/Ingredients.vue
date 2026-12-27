<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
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
function isSystemCatalog(row) { return row?.created_by_user_id === null || row?.created_by_user_id === undefined }

const snackbar = useSnackbar()
const confirm = useConfirmDialog()

const loading = ref(false)
const foods = ref([])
const paginator = reactive({ page: 1, last_page: 1, total: 0 })
const q = ref('')
let debounceTimer = null

const showFoodDialog = ref(false)
const savingFood = ref(false)
const foodForm = reactive(resetFoodForm())

const showPortionDialog = ref(false)
const savingPortion = ref(false)
const portionFood = ref(null)
const portionForm = reactive(resetPortionForm())

const expandedRows = ref([])

/* Selection + Recipe from selection */
const selectedFoods = ref([])
const hasSelection = computed(() => selectedFoods.value.length > 0)
const aiLoading = ref(false)
const bulkDeleting = ref(false)

const allFoodsSelected = computed({
  get: () => foods.value.length > 0 && selectedFoods.value.length === foods.value.length,
  set: (val) => { selectedFoods.value = val ? [...foods.value] : [] },
})
const someFoodsSelected = computed(() => selectedFoods.value.length > 0 && selectedFoods.value.length < foods.value.length)

async function bulkDeleteSelected() {
  if (!selectedFoods.value.length) return
  const ownCount = selectedFoods.value.filter(f => Number(f.created_by_user_id) === currentUserId.value).length
  if (ownCount === 0) {
    snackbar.showError(tr('Solo puedes borrar ingredientes que tú creaste.'))
    return
  }
  const note = ownCount < selectedFoods.value.length
    ? tr` (${selectedFoods.value.length - ownCount} no son tuyos y se omitirán)`
    : ''
  const ok = await confirm.open('Borrar ingredientes', `¿Borrar ${ownCount} ingrediente${ownCount !== 1 ? 's' : ''}?${note}`)
  if (!ok) return
  bulkDeleting.value = true
  try {
    const res = await window.axios.post('/nutrition/foods/bulk-deactivate', {
      food_ids: selectedFoods.value.map(f => f.id),
    })
    const n = res.data.deactivated ?? 0
    snackbar.showSuccess(`${n} ingrediente${n !== 1 ? 's borrados' : ' borrado'}.`)
    selectedFoods.value = []
    await fetchFoods(paginator.page)
  } catch (e) {
    snackbar.showError(e.response?.data?.message || tr('No se pudo borrar.'))
  } finally {
    bulkDeleting.value = false
  }
}

/* AI Import */
const showAiImportDialog = ref(false)
const aiImportLoading = ref(false)
const aiImportFile = ref(null)
const aiImportText = ref('')
const aiImportPreview = ref([])
const aiImportStage = ref('input') // 'input' | 'preview'

function openAiImport() {
  aiImportFile.value = null
  aiImportText.value = ''
  aiImportPreview.value = []
  aiImportStage.value = 'input'
  showAiImportDialog.value = true
}

const aiImportSelectedCount = computed(() => aiImportPreview.value.filter(p => p._selected).length)
const aiImportSomeSelected = computed(() => aiImportSelectedCount.value > 0 && aiImportSelectedCount.value < aiImportPreview.value.length)
const aiImportAllSelected = computed({
  get: () => aiImportPreview.value.length > 0 && aiImportSelectedCount.value === aiImportPreview.value.length,
  set: (val) => { const v = !!val; aiImportPreview.value.forEach(p => { p._selected = v }) },
})

async function runAiImportPreview() {
  if (!aiImportFile.value && !aiImportText.value.trim()) {
    snackbar.showError(tr('Sube un archivo o pega texto.'))
    return
  }
  aiImportLoading.value = true
  try {
    const fd = new FormData()
    if (aiImportFile.value) fd.append('file', aiImportFile.value)
    if (aiImportText.value.trim()) fd.append('text', aiImportText.value.trim())
    fd.append('preview_only', '1')
    const res = await window.axios.post('/nutrition/foods/ai-import', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
      timeout: 180000,
    })
    const items = res.data.preview || []
    if (items.length === 0) {
      snackbar.showError(res.data.message || tr('No se detectaron ingredientes.'))
      return
    }
    // Default: all selected.
    aiImportPreview.value = items.map(it => ({ ...it, _selected: true }))
    aiImportStage.value = 'preview'
  } catch (e) {
    snackbar.showError(e.response?.data?.message || 'Error al analizar con IA.')
  } finally {
    aiImportLoading.value = false
  }
}

async function confirmAiImport() {
  const items = aiImportPreview.value
    .filter(p => p._selected)
    .map(({ _selected, ...rest }) => rest)
  if (items.length === 0) {
    snackbar.showError(tr('Selecciona al menos un ingrediente.'))
    return
  }
  aiImportLoading.value = true
  try {
    const res = await window.axios.post('/nutrition/foods/ai-import', { items })
    const count = res.data.count || 0
    snackbar.showSuccess(`${count} ingrediente${count !== 1 ? 's' : ''} importado${count !== 1 ? 's' : ''}.`)
    showAiImportDialog.value = false
    await fetchFoods(1)
  } catch (e) {
    snackbar.showError(e.response?.data?.message || tr('Error al importar.'))
  } finally {
    aiImportLoading.value = false
  }
}

/* Meal type dialog for AI generation */
const showMealTypeDialog = ref(false)
const selectedMealType = ref('comida')
const mealTypeOptions = [
  { title: tr('Desayuno'), value: 'desayuno' },
  { title: tr('Colacion AM'), value: 'colacion1' },
  { title: tr('Comida'), value: 'comida' },
  { title: tr('Colacion PM'), value: 'colacion2' },
  { title: tr('Cena'), value: 'cena' },
  { title: tr('Post-entreno'), value: 'post-entreno' },
]

const showRecipeDialog = ref(false)
const savingRecipe = ref(false)
const recipeForm = reactive(resetRecipeForm())
const recipeTab = ref('info')
const foodsCache = ref([])
const foodsLoading = ref(false)

const familyColorMap = {
  proteina: 'error', proteinas: 'error', proteína: 'error', proteínas: 'error',
  verdura: 'success', verduras: 'success',
  fruta: 'orange', frutas: 'orange',
  cereal: 'amber', cereales: 'amber',
  lacteo: 'info', lacteos: 'info', lácteo: 'info', lácteos: 'info',
  grasa: 'warning', grasas: 'warning',
  leguminosa: 'lime', leguminosas: 'lime',
  condimento: 'purple', condimentos: 'purple',
  bebida: 'cyan', bebidas: 'cyan',
}

function getFamilyColor(family) {
  if (!family) return 'default'
  return familyColorMap[family.toLowerCase().trim()] || 'default'
}

function resetFoodForm() {
  return { id: null, name: '', brand: '', family: '', synonymsText: '', serving_size: 100, serving_unit: 'g', kcal: 0, protein_g: 0, carbs_g: 0, fat_g: 0, fiber_g: 0, sodium_mg: 0 }
}
function resetPortionForm() {
  return { id: null, label: '', qty: 1, unit: '', grams_equivalent: 0, is_default: false, sort_order: 0 }
}
function resetItem() {
  return { food: null, portion_id: null, quantity: 1, unit: '', grams: null, notes: '', portionsOptions: [] }
}
function resetRecipeForm() {
  return { name: '', meal_type: '', tagsText: '', portions: 1, instructions: '', items: [resetItem()] }
}

const synonymsArray = computed(() => {
  const parts = (foodForm.synonymsText || '').split(',').map((s) => s.trim()).filter(Boolean)
  return parts.length ? parts : null
})
const tagsArray = computed(() => {
  const parts = (recipeForm.tagsText || '').split(',').map((s) => s.trim()).filter(Boolean)
  return parts.length ? parts : []
})

/* Ingredients CRUD */
async function fetchFoods(page = 1) {
  loading.value = true
  try {
    const res = await window.axios.get('/nutrition/foods', { params: { page, q: q.value || undefined, per_page: 100 } })
    foods.value = res.data.data || []
    paginator.page = res.data.current_page
    paginator.last_page = res.data.last_page
    paginator.total = res.data.total
  } catch {
    snackbar.showError(tr('No se pudieron cargar ingredientes.'))
  } finally {
    loading.value = false
  }
}

function openCreateFood() {
  Object.assign(foodForm, resetFoodForm())
  showFoodDialog.value = true
}
function openEditFood(row) {
  Object.assign(foodForm, resetFoodForm())
  foodForm.id = row.id; foodForm.name = row.name || ''; foodForm.brand = row.brand || ''
  foodForm.family = row.family || ''; foodForm.synonymsText = Array.isArray(row.synonyms) ? row.synonyms.join(', ') : ''
  foodForm.serving_size = row.serving_size ?? 100; foodForm.serving_unit = row.serving_unit ?? 'g'
  foodForm.kcal = Number(row.kcal ?? 0); foodForm.protein_g = Number(row.protein_g ?? 0)
  foodForm.carbs_g = Number(row.carbs_g ?? 0); foodForm.fat_g = Number(row.fat_g ?? 0)
  foodForm.fiber_g = Number(row.fiber_g ?? 0); foodForm.sodium_mg = Number(row.sodium_mg ?? 0)
  showFoodDialog.value = true
}

async function saveFood() {
  savingFood.value = true
  try {
    const payload = { name: foodForm.name, brand: foodForm.brand || null, family: foodForm.family || null, synonyms: synonymsArray.value, serving_size: foodForm.serving_size ?? 100, serving_unit: foodForm.serving_unit || 'g', kcal: Number(foodForm.kcal ?? 0), protein_g: Number(foodForm.protein_g ?? 0), carbs_g: Number(foodForm.carbs_g ?? 0), fat_g: Number(foodForm.fat_g ?? 0), fiber_g: Number(foodForm.fiber_g ?? 0), sodium_mg: Number(foodForm.sodium_mg ?? 0), is_active: true }
    if (foodForm.id) {
      await window.axios.put('/nutrition/foods/' + foodForm.id, payload)
      snackbar.showSuccess(tr('Ingrediente actualizado.'))
    } else {
      await window.axios.post('/nutrition/foods', payload)
      snackbar.showSuccess(tr('Ingrediente creado.'))
    }
    showFoodDialog.value = false
    await fetchFoods(paginator.page)
  } catch { snackbar.showError(tr('No se pudo guardar el ingrediente.')) }
  finally { savingFood.value = false }
}

async function deactivateFood(row) {
  const ok = await confirm.open(tr('Desactivar ingrediente'), tr`Desactivar "${row.name}"?`)
  if (!ok) return
  try {
    await window.axios.delete('/nutrition/foods/' + row.id)
    snackbar.showSuccess(tr('Ingrediente desactivado.'))
    await fetchFoods(paginator.page)
  } catch { snackbar.showError(tr('No se pudo desactivar.')) }
}

/* Portions */
function openCreatePortion(food) { portionFood.value = food; Object.assign(portionForm, resetPortionForm()); showPortionDialog.value = true }
function openEditPortion(food, portion) {
  portionFood.value = food; Object.assign(portionForm, resetPortionForm())
  portionForm.id = portion.id; portionForm.label = portion.label || ''; portionForm.qty = Number(portion.qty ?? 1)
  portionForm.unit = portion.unit || ''; portionForm.grams_equivalent = Number(portion.grams_equivalent ?? 0)
  portionForm.is_default = !!portion.is_default; portionForm.sort_order = Number(portion.sort_order ?? 0)
  showPortionDialog.value = true
}

async function savePortion() {
  if (!portionFood.value) return
  savingPortion.value = true
  try {
    const payload = { label: portionForm.label, qty: Number(portionForm.qty ?? 1), unit: portionForm.unit || null, grams_equivalent: Number(portionForm.grams_equivalent ?? 0), is_default: !!portionForm.is_default, sort_order: Number(portionForm.sort_order ?? 0) }
    if (portionForm.id) {
      await window.axios.put('/nutrition/foods/' + portionFood.value.id + '/portions/' + portionForm.id, payload)
      snackbar.showSuccess(tr('Porcion actualizada.'))
    } else {
      await window.axios.post('/nutrition/foods/' + portionFood.value.id + '/portions', payload)
      snackbar.showSuccess(tr('Porcion creada.'))
    }
    showPortionDialog.value = false
    await fetchFoods(paginator.page)
  } catch { snackbar.showError(tr('No se pudo guardar la porcion.')) }
  finally { savingPortion.value = false }
}

async function deletePortion(food, portion) {
  const ok = await confirm.open(tr('Eliminar porcion'), tr`Eliminar "${portion.label}"?`)
  if (!ok) return
  try {
    await window.axios.delete('/nutrition/foods/' + food.id + '/portions/' + portion.id)
    snackbar.showSuccess(tr('Porcion eliminada.'))
    await fetchFoods(paginator.page)
  } catch { snackbar.showError(tr('No se pudo eliminar la porcion.')) }
}

/* Recipe from selection */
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

function addItem() { recipeForm.items.push(resetItem()) }
function removeItem(idx) { if (recipeForm.items.length <= 1) return; recipeForm.items.splice(idx, 1) }

function openRecipeFromSelection() {
  Object.assign(recipeForm, resetRecipeForm())
  recipeForm.items = selectedFoods.value.map((food) => {
    const item = resetItem()
    item.food = { id: food.id, name: food.name, portions: food.portions || [] }
    item.portionsOptions = food.portions || []; item.quantity = 1; item.unit = food.serving_unit || 'g'
    return item
  })
  if (recipeForm.items.length === 0) recipeForm.items = [resetItem()]
  foodsCache.value = recipeForm.items.map((it) => it.food).filter(Boolean)
  showRecipeDialog.value = true
  searchFoods('')
}

async function saveRecipe() {
  savingRecipe.value = true
  try {
    const payload = { name: recipeForm.name, meal_type: recipeForm.meal_type || null, tags: tagsArray.value.length ? tagsArray.value : null, instructions: recipeForm.instructions || null, portions: Number(recipeForm.portions ?? 1), items: recipeForm.items.map((it) => ({ food_id: it.food ? it.food.id : null, portion_id: it.portion_id || null, quantity: Number(it.quantity ?? 1), unit: it.unit || null, grams: it.grams != null && it.grams !== '' ? Number(it.grams) : null, notes: it.notes || null })) }
    await window.axios.post('/nutrition/recipes', payload)
    snackbar.showSuccess(tr('Receta creada.'))
    showRecipeDialog.value = false; selectedFoods.value = []
  } catch { snackbar.showError(tr('No se pudo guardar la receta.')) }
  finally { savingRecipe.value = false }
}

function generateAiFromSelection() {
  if (selectedFoods.value.length === 0) return
  selectedMealType.value = 'comida'; showMealTypeDialog.value = true
}

async function confirmAiGeneration() {
  showMealTypeDialog.value = false; aiLoading.value = true
  try {
    const foodIds = selectedFoods.value.map((f) => f.id)
    await window.axios.post('/nutrition/recipes/ai-generate', { food_ids: foodIds, meal_type: selectedMealType.value })
    snackbar.showSuccess(tr('Receta generada con IA a partir de tu seleccion.'))
    selectedFoods.value = []
  } catch (e) { snackbar.showError(e.response?.data?.message || tr('No se pudo generar la receta con IA.')) }
  finally { aiLoading.value = false }
}

function clearSelection() { selectedFoods.value = [] }
function toggleExpand(foodId) {
  const idx = expandedRows.value.indexOf(foodId)
  if (idx >= 0) expandedRows.value.splice(idx, 1)
  else expandedRows.value.push(foodId)
}

watch(() => recipeForm.items.map((it) => (it.food ? it.food.id : null)), () => {
  recipeForm.items.forEach((it) => loadPortionsForItem(it))
})
watch(q, () => { clearTimeout(debounceTimer); debounceTimer = setTimeout(() => fetchFoods(1), 300) })
onMounted(() => fetchFoods(1))
</script>

<template>
  <Head title="Ingredientes" />
  <LayoutV2 v-contexto:nutricion>
    <template #title>Dietas - Ingredientes</template>

    <!-- Header -->
    <div class="d-flex justify-space-between align-center mb-4">
      <div>
        <h1 class="text-h5 font-weight-bold">Ingredientes</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">Libreria de ingredientes con porciones y macros.</p>
      </div>
      <div class="d-flex ga-2">
        <v-btn variant="outlined" prepend-icon="mdi-arrow-left" @click="router.visit(route('v2.settings.diets'))">Volver</v-btn>
        <v-btn color="secondary" variant="flat" prepend-icon="mdi-creation" @click="openAiImport">Importar IA</v-btn>
        <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openCreateFood">Nuevo</v-btn>
      </div>
    </div>

    <!-- Search + Count -->
    <div class="d-flex align-center ga-3 mb-3">
      <v-text-field v-model="q" placeholder="Buscar por nombre..." variant="outlined" density="compact" hide-details prepend-inner-icon="mdi-magnify" style="max-width: 320px" />
      <span class="text-caption text-medium-emphasis">{{ paginator.total }} registros</span>
    </div>

    <!-- Selection Action Bar -->
    <v-slide-y-transition>
      <v-card v-if="hasSelection" rounded="lg" color="primary" variant="tonal" class="mb-3 pa-3">
        <div class="d-flex align-center justify-space-between">
          <span class="text-body-2 font-weight-medium">{{ selectedFoods.length }} seleccionado{{ selectedFoods.length > 1 ? 's' : '' }}</span>
          <div class="d-flex ga-2">
            <v-btn size="small" variant="outlined" prepend-icon="mdi-plus" @click="openRecipeFromSelection">Nueva Receta Manual</v-btn>
            <v-btn size="small" color="secondary" variant="flat" prepend-icon="mdi-creation" :loading="aiLoading" @click="generateAiFromSelection">Generar Receta IA</v-btn>
            <v-btn size="small" color="error" variant="flat" prepend-icon="mdi-delete" :loading="bulkDeleting" @click="bulkDeleteSelected">Borrar ({{ selectedFoods.length }})</v-btn>
            <v-btn size="small" variant="text" icon="mdi-close" @click="clearSelection" />
          </div>
        </div>
      </v-card>
    </v-slide-y-transition>

    <!-- Table -->
    <v-card rounded="xl" elevation="0" border>
      <v-table hover density="compact" :loading="loading">
        <thead>
          <tr>
            <th style="width: 40px">
              <v-checkbox
                v-model="allFoodsSelected"
                :indeterminate="someFoodsSelected"
                hide-details density="compact"
              />
            </th>
            <th style="width: 40px"></th>
            <th>Nombre</th>
            <th style="width: 110px">Familia</th>
            <th style="width: 60px">kcal</th>
            <th style="width: 50px">P</th>
            <th style="width: 50px">C</th>
            <th style="width: 50px">G</th>
            <th style="width: 50px">Porc.</th>
            <th style="width: 120px"></th>
          </tr>
        </thead>
        <tbody>
          <template v-for="food in foods" :key="food.id">
            <tr>
              <td>
                <v-checkbox
                  :model-value="selectedFoods.some(f => f.id === food.id)"
                  hide-details density="compact"
                  @update:model-value="v => v ? selectedFoods.push(food) : selectedFoods.splice(selectedFoods.findIndex(f => f.id === food.id), 1)"
                />
              </td>
              <td>
                <v-btn size="x-small" variant="text" :icon="expandedRows.includes(food.id) ? 'mdi-chevron-up' : 'mdi-chevron-down'" @click="toggleExpand(food.id)" />
              </td>
              <td>
                <span class="font-weight-medium">{{ food.name }}</span>
                <span v-if="food.brand" class="text-caption text-medium-emphasis ml-2">{{ food.brand }}</span>
              </td>
              <td>
                <v-chip v-if="food.family" size="x-small" :color="getFamilyColor(food.family)" variant="tonal">{{ food.family }}</v-chip>
                <span v-else class="text-caption text-medium-emphasis">-</span>
              </td>
              <td class="text-body-2">{{ food.kcal }}</td>
              <td class="text-caption text-medium-emphasis">{{ food.protein_g }}g</td>
              <td class="text-caption text-medium-emphasis">{{ food.carbs_g }}g</td>
              <td class="text-caption text-medium-emphasis">{{ food.fat_g }}g</td>
              <td class="text-caption text-medium-emphasis">{{ (food.portions || []).length }}</td>
              <td>
                <div class="d-flex justify-end ga-1">
                  <v-btn v-if="isMine(food)" size="x-small" variant="text" icon="mdi-plus" @click="openCreatePortion(food)" />
                  <v-btn v-if="isMine(food)" size="x-small" variant="text" icon="mdi-pencil" @click="openEditFood(food)" />
                  <v-btn v-if="isMine(food)" size="x-small" variant="text" icon="mdi-delete" color="error" @click="deactivateFood(food)" />
                  <v-chip v-else-if="isSystemCatalog(food)" size="x-small" color="success" variant="tonal" prepend-icon="mdi-shield-check">Catálogo base</v-chip>
                  <v-chip v-else-if="food.creator?.name" size="x-small" color="info" variant="tonal" prepend-icon="mdi-account">{{ food.creator.name }}</v-chip>
                </div>
              </td>
            </tr>
            <!-- Expanded: Portions -->
            <tr v-if="expandedRows.includes(food.id)">
              <td colspan="10" class="bg-surface-variant pa-4">
                <div class="d-flex align-center justify-space-between mb-2">
                  <span class="text-caption font-weight-bold text-uppercase">Porciones de {{ food.name }}</span>
                  <v-btn v-if="isMine(food)" size="x-small" variant="outlined" prepend-icon="mdi-plus" @click="openCreatePortion(food)">Agregar</v-btn>
                </div>
                <v-row v-if="(food.portions || []).length" dense>
                  <v-col v-for="p in food.portions" :key="p.id" cols="6" sm="4" lg="3">
                    <v-card rounded="lg" variant="outlined" class="pa-3">
                      <div class="d-flex justify-space-between align-center">
                        <div>
                          <div class="text-body-2 font-weight-medium">{{ p.label }}</div>
                          <div class="text-caption text-medium-emphasis">{{ p.qty }} {{ p.unit || '' }} = {{ p.grams_equivalent }}g</div>
                        </div>
                        <div v-if="isMine(food)" class="d-flex ga-0">
                          <v-btn size="x-small" variant="text" icon="mdi-pencil" @click="openEditPortion(food, p)" />
                          <v-btn size="x-small" variant="text" icon="mdi-close" color="error" @click="deletePortion(food, p)" />
                        </div>
                      </div>
                    </v-card>
                  </v-col>
                </v-row>
                <div v-else class="text-caption text-medium-emphasis font-italic">Sin porciones registradas.</div>
              </td>
            </tr>
          </template>
        </tbody>
      </v-table>

      <EmptyState v-if="!loading && foods.length === 0" icon="mdi-food-apple-outline" title="No hay ingredientes registrados" />

      <!-- Paginator -->
      <div class="d-flex align-center justify-space-between pa-3 border-t">
        <v-btn size="small" variant="text" :disabled="paginator.page <= 1" @click="fetchFoods(paginator.page - 1)">Anterior</v-btn>
        <span class="text-caption text-medium-emphasis">{{ paginator.page }} / {{ paginator.last_page }}</span>
        <v-btn size="small" variant="text" :disabled="paginator.page >= paginator.last_page" @click="fetchFoods(paginator.page + 1)">Siguiente</v-btn>
      </div>
    </v-card>

    <!-- Food Dialog -->
    <v-dialog v-model="showFoodDialog" max-width="760" persistent>
      <v-card rounded="xl">
        <v-card-title class="text-h6 font-weight-bold">Ingrediente</v-card-title>
        <v-card-text>
          <v-row dense>
            <v-col cols="12" md="4"><v-text-field v-model="foodForm.name" label="Nombre" variant="outlined" density="compact" /></v-col>
            <v-col cols="6" md="4"><v-text-field v-model="foodForm.brand" label="Marca" variant="outlined" density="compact" /></v-col>
            <v-col cols="6" md="4"><v-text-field v-model="foodForm.family" label="Familia" variant="outlined" density="compact" placeholder="Proteina, Fruta..." /></v-col>
            <v-col cols="12"><v-text-field v-model="foodForm.synonymsText" label="Sinonimos (coma)" variant="outlined" density="compact" placeholder="pollo, pechuga..." /></v-col>
            <v-col cols="4" md="2"><v-text-field v-model.number="foodForm.serving_size" label="Porcion" type="number" variant="outlined" density="compact" /></v-col>
            <v-col cols="4" md="2"><v-text-field v-model="foodForm.serving_unit" label="Unidad" variant="outlined" density="compact" placeholder="g" /></v-col>
            <v-col cols="4" md="2"><v-text-field v-model.number="foodForm.kcal" label="Kcal" type="number" variant="outlined" density="compact" /></v-col>
            <v-col cols="4" md="2"><v-text-field v-model.number="foodForm.protein_g" label="Proteina(g)" type="number" variant="outlined" density="compact" /></v-col>
            <v-col cols="4" md="2"><v-text-field v-model.number="foodForm.carbs_g" label="Carbs(g)" type="number" variant="outlined" density="compact" /></v-col>
            <v-col cols="4" md="2"><v-text-field v-model.number="foodForm.fat_g" label="Grasa(g)" type="number" variant="outlined" density="compact" /></v-col>
            <v-col cols="4" md="2"><v-text-field v-model.number="foodForm.fiber_g" label="Fibra(g)" type="number" variant="outlined" density="compact" /></v-col>
            <v-col cols="4" md="2"><v-text-field v-model.number="foodForm.sodium_mg" label="Sodio(mg)" type="number" variant="outlined" density="compact" /></v-col>
          </v-row>
        </v-card-text>
        <v-card-actions class="pa-4"><v-spacer /><v-btn variant="text" @click="showFoodDialog = false">Cancelar</v-btn><v-btn color="primary" variant="flat" :loading="savingFood" @click="saveFood">Guardar</v-btn></v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Portion Dialog -->
    <v-dialog v-model="showPortionDialog" max-width="480" persistent>
      <v-card rounded="xl">
        <v-card-title class="text-h6 font-weight-bold">Porcion</v-card-title>
        <v-card-text>
          <div class="text-caption text-medium-emphasis mb-3">Ingrediente: <strong>{{ portionFood?.name }}</strong></div>
          <v-text-field v-model="portionForm.label" label="Etiqueta" variant="outlined" density="compact" placeholder="1 taza cocida" class="mb-3" />
          <v-row dense>
            <v-col cols="6"><v-text-field v-model.number="portionForm.qty" label="Cantidad" type="number" variant="outlined" density="compact" /></v-col>
            <v-col cols="6"><v-text-field v-model="portionForm.unit" label="Unidad" variant="outlined" density="compact" placeholder="taza, pieza..." /></v-col>
          </v-row>
          <v-text-field v-model.number="portionForm.grams_equivalent" label="Equivalente en gramos" type="number" variant="outlined" density="compact" />
        </v-card-text>
        <v-card-actions class="pa-4"><v-spacer /><v-btn variant="text" @click="showPortionDialog = false">Cancelar</v-btn><v-btn color="primary" variant="flat" :loading="savingPortion" @click="savePortion">Guardar</v-btn></v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Meal Type Dialog -->
    <v-dialog v-model="showMealTypeDialog" max-width="380">
      <v-card rounded="xl">
        <v-card-title class="text-h6 font-weight-bold">¿Para que comida?</v-card-title>
        <v-card-text>
          <p class="text-body-2 text-medium-emphasis mb-3">Selecciona el tipo de comida para contextualizar la receta.</p>
          <v-select v-model="selectedMealType" :items="mealTypeOptions" item-title="title" item-value="value" variant="outlined" />
        </v-card-text>
        <v-card-actions class="pa-4"><v-spacer /><v-btn variant="text" @click="showMealTypeDialog = false">Cancelar</v-btn><v-btn color="primary" variant="flat" :loading="aiLoading" @click="confirmAiGeneration">Generar</v-btn></v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Recipe Dialog -->
    <v-dialog v-model="showRecipeDialog" max-width="900" persistent scrollable>
      <v-card rounded="xl" class="recipe-editor-dialog">
        <v-card-title class="d-flex align-center ga-3 pa-4">
          <v-avatar color="primary" size="40"><v-icon icon="mdi-book-open-variant" /></v-avatar>
          <div><div class="text-h6 font-weight-bold">Nueva Receta</div><div class="text-caption text-medium-emphasis">Detalles, ingredientes e instrucciones</div></div>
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
              <p class="text-body-2 text-medium-emphasis mb-3">Escribe los pasos de preparacion de forma clara y ordenada.</p>
              <v-textarea v-model="recipeForm.instructions" variant="outlined" rows="10" placeholder="1. Preparar los ingredientes...&#10;2. Calentar el sarten..." />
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

    <!-- AI Import Dialog -->
    <v-dialog v-model="showAiImportDialog" max-width="780" persistent scrollable>
      <v-card rounded="xl">
        <v-card-title class="d-flex align-center ga-3 pa-4">
          <v-avatar color="secondary" size="40"><v-icon icon="mdi-creation" /></v-avatar>
          <div>
            <div class="text-h6 font-weight-bold">Importar Ingredientes con IA</div>
            <div class="text-caption text-medium-emphasis">Sube una foto, PDF o pega texto. La IA identificará ingredientes.</div>
          </div>
        </v-card-title>

        <v-card-text>
          <!-- Stage 1: Input -->
          <div v-if="aiImportStage === 'input'">
            <v-file-input
              v-model="aiImportFile"
              label="Archivo (imagen, PDF, texto)"
              variant="outlined"
              density="compact"
              prepend-icon="mdi-paperclip"
              accept="image/jpeg,image/png,image/webp,image/heic,application/pdf,text/plain"
              hide-details
              class="mb-3"
            />
            <v-alert type="info" variant="tonal" density="compact" rounded="lg" class="mb-3" icon="mdi-information">
              <div class="text-caption">
                <strong>Soportado:</strong> JPG, PNG, WebP, HEIC, PDF, TXT (máx. 20 MB).<br>
                <strong>Word / Excel / PowerPoint:</strong> exporta a PDF primero o pega el texto.
              </div>
            </v-alert>
            <v-textarea
              v-model="aiImportText"
              label="O pega texto / lista de ingredientes"
              variant="outlined"
              rows="6"
              hide-details
              placeholder="Ej:&#10;Pechuga de pollo - 165 kcal, 31g proteína por 100g&#10;Arroz integral - 111 kcal, 23g carbs&#10;..."
            />
          </div>

          <!-- Stage 2: Preview -->
          <div v-if="aiImportStage === 'preview'">
            <v-alert type="success" variant="tonal" density="compact" rounded="lg" class="mb-3" icon="mdi-check-circle">
              La IA detectó <strong>{{ aiImportPreview.length }}</strong> ingrediente{{ aiImportPreview.length !== 1 ? 's' : '' }}.
              <strong>{{ aiImportSelectedCount }}</strong> seleccionado{{ aiImportSelectedCount !== 1 ? 's' : '' }} para importar.
              Desmarca los que no quieras.
            </v-alert>
            <v-table density="compact">
              <thead>
                <tr>
                  <th style="width:40px">
                    <v-checkbox
                      v-model="aiImportAllSelected"
                      :indeterminate="aiImportSomeSelected"
                      hide-details density="compact"
                    />
                  </th>
                  <th>Nombre</th>
                  <th style="width:90px">Familia</th>
                  <th style="width:60px">kcal</th>
                  <th style="width:50px">P</th>
                  <th style="width:50px">C</th>
                  <th style="width:50px">G</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(it, i) in aiImportPreview" :key="i" :class="{ 'text-medium-emphasis': !it._selected }">
                  <td>
                    <v-checkbox v-model="it._selected" hide-details density="compact" />
                  </td>
                  <td class="font-weight-medium">{{ it.name }}<span v-if="it.brand" class="text-caption text-medium-emphasis ml-2">{{ it.brand }}</span></td>
                  <td><v-chip v-if="it.family" size="x-small" variant="tonal">{{ it.family }}</v-chip></td>
                  <td class="text-body-2">{{ Math.round(it.kcal) }}</td>
                  <td class="text-caption text-medium-emphasis">{{ Math.round(it.protein_g) }}g</td>
                  <td class="text-caption text-medium-emphasis">{{ Math.round(it.carbs_g) }}g</td>
                  <td class="text-caption text-medium-emphasis">{{ Math.round(it.fat_g) }}g</td>
                </tr>
              </tbody>
            </v-table>
          </div>
        </v-card-text>

        <v-card-actions class="pa-4">
          <v-btn v-if="aiImportStage === 'preview'" variant="text" prepend-icon="mdi-arrow-left" @click="aiImportStage = 'input'">Volver</v-btn>
          <v-spacer />
          <v-btn variant="text" @click="showAiImportDialog = false" :disabled="aiImportLoading">Cancelar</v-btn>
          <v-btn
            v-if="aiImportStage === 'input'"
            color="secondary"
            variant="flat"
            prepend-icon="mdi-creation"
            :loading="aiImportLoading"
            @click="runAiImportPreview"
          >Analizar con IA</v-btn>
          <v-btn
            v-if="aiImportStage === 'preview'"
            color="primary"
            variant="flat"
            prepend-icon="mdi-check"
            :loading="aiImportLoading"
            :disabled="aiImportSelectedCount === 0"
            @click="confirmAiImport"
          >Importar {{ aiImportSelectedCount }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </LayoutV2>
</template>


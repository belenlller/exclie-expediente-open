<script setup>
import { computed, ref, watch } from 'vue'
import { matchesSearch } from '@/Utils/searchText'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  mealCode: { type: String, default: null },
})

const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['recipe-selected'])

const loading = ref(false)
const recipes = ref([])
const searchQuery = ref('')
const filterMealType = ref(null)

const mealTypeOptions = [
  { title: tr('Todos'), value: null },
  { title: tr('Desayuno'), value: 'desayuno' },
  { title: tr('Colacion AM'), value: 'colacion1' },
  { title: tr('Comida'), value: 'comida' },
  { title: tr('Colacion PM'), value: 'colacion2' },
  { title: tr('Cena'), value: 'cena' },
  { title: tr('Post-entreno'), value: 'post-entreno' },
]

const mealTypeColors = {
  desayuno: 'amber',
  colacion1: 'lime',
  comida: 'info',
  colacion2: 'purple',
  cena: 'indigo',
  'post-entreno': 'error',
}

const filteredRecipes = computed(() => {
  let list = recipes.value
  if (filterMealType.value) {
    list = list.filter((r) => r.meal_type === filterMealType.value)
  }
  if (String(searchQuery.value || '').trim()) {
    list = list.filter((r) => matchesSearch(searchQuery.value, r.name))
  }
  return list
})

async function fetchRecipes() {
  loading.value = true
  try {
    const res = await window.axios.get('/nutrition/recipes', { params: { per_page: 100 } })
    recipes.value = res.data.data || []
  } catch {
    recipes.value = []
  } finally {
    loading.value = false
  }
}

function selectRecipe(recipe) {
  emit('recipe-selected', recipe)
  visible.value = false
}

watch(visible, (val) => {
  if (val) {
    filterMealType.value = props.mealCode || null
    searchQuery.value = ''
    fetchRecipes()
  }
})
</script>

<template>
  <v-dialog v-model="visible" max-width="700" scrollable>
    <v-card rounded="xl">
      <v-card-title class="d-flex align-center ga-3 pa-4">
        <v-avatar color="secondary" size="40">
          <v-icon icon="mdi-swap-horizontal" />
        </v-avatar>
        <div>
          <div class="text-h6 font-weight-bold">Seleccionar Receta</div>
          <div class="text-caption text-medium-emphasis">Elige una receta para esta comida</div>
        </div>
      </v-card-title>

      <v-card-text>
        <div class="d-flex ga-2 mb-3">
          <v-text-field
            v-model="searchQuery"
            placeholder="Buscar por nombre..."
            variant="outlined"
            density="compact"
            hide-details
            prepend-inner-icon="mdi-magnify"
            clearable
            class="flex-grow-1"
          />
          <v-select
            v-model="filterMealType"
            :items="mealTypeOptions"
            item-title="title"
            item-value="value"
            variant="outlined"
            density="compact"
            hide-details
            style="max-width: 180px"
          />
        </div>

        <v-progress-linear v-if="loading" indeterminate color="primary" class="mb-2" />

        <div v-if="!loading && filteredRecipes.length === 0" class="text-center pa-8">
          <v-icon icon="mdi-food-off" size="48" color="medium-emphasis" class="mb-2" />
          <div class="text-body-2 text-medium-emphasis">No se encontraron recetas</div>
        </div>

        <v-list lines="two" class="pa-0" style="max-height: 400px; overflow-y: auto">
          <v-list-item
            v-for="recipe in filteredRecipes"
            :key="recipe.id"
            rounded="lg"
            class="mb-1"
            @click="selectRecipe(recipe)"
          >
            <template #prepend>
              <v-avatar color="primary" variant="tonal" size="40">
                <v-icon icon="mdi-food" />
              </v-avatar>
            </template>
            <v-list-item-title class="font-weight-medium">{{ recipe.name }}</v-list-item-title>
            <v-list-item-subtitle>
              {{ recipe.calculated_totals?.total?.kcal ?? '-' }} kcal
              &middot; {{ (recipe.items || []).length }} ingredientes
            </v-list-item-subtitle>
            <template #append>
              <v-chip
                v-if="recipe.meal_type"
                size="x-small"
                :color="mealTypeColors[recipe.meal_type] || 'default'"
                variant="tonal"
              >
                {{ recipe.meal_type }}
              </v-chip>
            </template>
          </v-list-item>
        </v-list>
      </v-card-text>

      <v-card-actions class="pa-4">
        <span class="text-caption text-medium-emphasis">{{ filteredRecipes.length }} recetas</span>
        <v-spacer />
        <v-btn variant="text" @click="visible = false">Cancelar</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

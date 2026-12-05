<script setup>
import { ref, watch, nextTick } from 'vue'

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  // Catálogo completo del médico: se muestra al abrir el selector sin teclear.
  services: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:modelValue'])

const items = ref([])
const serviceSuggestions = ref(props.services)
const searchingServices = ref(false)
const syncingFromParent = ref(false)

watch(() => props.modelValue, (newVal) => {
  syncingFromParent.value = true
  items.value = Array.isArray(newVal)
    ? newVal.map((item) => ({
        service: item.service ?? null,
        description: item.description ?? '',
        quantity: Number(item.quantity ?? 1),
        unit_price: Number(item.unit_price ?? 0),
        subtotal: Number(item.subtotal ?? 0),
      }))
    : []

  if (items.value.length === 0) {
    items.value.push({ service: null, description: '', quantity: 1, unit_price: 0, subtotal: 0 })
  }

  nextTick(() => { syncingFromParent.value = false })
}, { deep: true, immediate: true })

watch(items, (newVal) => {
  if (syncingFromParent.value) return
  emit('update:modelValue', newVal.map((item) => ({
    service: item.service ?? null,
    description: item.description ?? '',
    quantity: Number(item.quantity ?? 1),
    unit_price: Number(item.unit_price ?? 0),
    subtotal: Number(item.subtotal ?? 0),
  })))
}, { deep: true })

function addItem() {
  items.value.push({ service: null, description: '', quantity: 1, unit_price: 0, subtotal: 0 })
}

function removeItem(index) {
  items.value.splice(index, 1)
}

async function searchServices(query) {
  if (!query || query.length < 2) {
    serviceSuggestions.value = props.services
    return
  }
  searchingServices.value = true
  try {
    const response = await fetch(route('admin.services.search', { q: query }))
    serviceSuggestions.value = await response.json()
  } catch {
    serviceSuggestions.value = []
  } finally {
    searchingServices.value = false
  }
}

function onServiceSelect(item, index) {
  if (item && typeof item === 'object') {
    items.value[index].description = item.name
    items.value[index].unit_price = parseFloat(item.price)
    calculateSubtotal(index)
  }
}

function calculateSubtotal(index) {
  const item = items.value[index]
  item.subtotal = (item.quantity || 0) * (item.unit_price || 0)
}

function formatPrice(value) {
  return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value || 0)
}
</script>

<template>
  <div>
    <div class="d-flex justify-end mb-3">
      <v-btn variant="tonal" size="small" prepend-icon="mdi-plus" @click="addItem">
        Agregar Concepto
      </v-btn>
    </div>

    <v-table density="compact">
      <thead>
        <tr>
          <th style="width: 25%">Servicio</th>
          <th style="width: 25%">Descripcion</th>
          <th style="width: 12%" class="text-center">Cantidad</th>
          <th style="width: 16%" class="text-end">Precio Unit.</th>
          <th style="width: 15%" class="text-end">Importe</th>
          <th style="width: 7%"></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(item, index) in items" :key="index">
          <td class="py-2">
            <v-autocomplete
              v-model="item.service"
              :items="serviceSuggestions"
              item-title="name"
              return-object
              variant="outlined"
              density="compact"
              hide-details
              placeholder="Buscar..."
              :loading="searchingServices"
              @update:search="searchServices"
              @update:model-value="(val) => onServiceSelect(val, index)"
            >
              <template #item="{ props: itemProps, item: suggestion }">
                <v-list-item v-bind="itemProps">
                  <template #append>
                    <span class="text-caption text-medium-emphasis">{{ formatPrice(suggestion.raw.price) }}</span>
                  </template>
                </v-list-item>
              </template>
            </v-autocomplete>
          </td>
          <td class="py-2">
            <v-text-field
              v-model="item.description"
              variant="outlined"
              density="compact"
              hide-details
              placeholder="Descripcion..."
            />
          </td>
          <td class="py-2">
            <v-text-field
              v-model.number="item.quantity"
              type="number"
              :min="1"
              :max="999"
              variant="outlined"
              density="compact"
              hide-details
              class="text-center"
              @update:model-value="calculateSubtotal(index)"
            />
          </td>
          <td class="py-2">
            <v-text-field
              v-model.number="item.unit_price"
              type="number"
              :min="0"
              step="0.01"
              variant="outlined"
              density="compact"
              hide-details
              prefix="$"
              @update:model-value="calculateSubtotal(index)"
            />
          </td>
          <td class="py-2 text-end">
            <span class="font-weight-bold text-success">{{ formatPrice(item.subtotal) }}</span>
          </td>
          <td class="py-2 text-center">
            <v-btn
              icon="mdi-delete-outline"
              variant="text"
              size="small"
              color="error"
              :disabled="items.length === 1"
              @click="removeItem(index)"
            />
          </td>
        </tr>
        <tr v-if="!items.length">
          <td colspan="6" class="text-center text-medium-emphasis py-4">
            No hay conceptos agregados
          </td>
        </tr>
      </tbody>
    </v-table>
  </div>
</template>

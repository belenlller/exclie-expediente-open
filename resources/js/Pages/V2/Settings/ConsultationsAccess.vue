<script setup>
import { ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  users: { type: Object, required: true },
  filters: { type: Object, default: () => ({ search: '' }) },
  permission_name: { type: String, default: 'consultas avanzadas' },
})

const snackbar = useSnackbar()
const search = ref(props.filters?.search || '')
const togglingId = ref(null)
let searchTimeout = null

watch(search, (value) => {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    router.get(
      route('v2.settings.consultations-access'),
      { search: value },
      { preserveState: true, preserveScroll: true, replace: true }
    )
  }, 300)
})

function toggleAccess(user) {
  togglingId.value = user.id
  const newValue = !user.has_advanced_access
  router.patch(
    route('settings.consultations-access.update', { user: user.id }),
    { has_advanced_access: newValue },
    {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => {
        // Optimistic update local
        user.has_advanced_access = newValue
        snackbar.showSuccess(
          newValue
            ? tr`Permiso otorgado a ${user.name}`
            : tr`Permiso revocado de ${user.name}`
        )
      },
      onError: () => {
        snackbar.showError(tr('No se pudo actualizar el permiso'))
      },
      onFinish: () => {
        togglingId.value = null
      },
    }
  )
}

function goToPage(url) {
  if (url) router.visit(url, { preserveScroll: true })
}
</script>

<template>
  <Head title="Consultas Avanzadas" />
  <LayoutV2>
    <template #title>Consultas Avanzadas</template>

    <div class="mb-6">
      <h1 class="text-h5 font-weight-bold">Acceso al módulo Consultas</h1>
      <p class="text-body-2 text-medium-emphasis mt-1">
        Selecciona qué médicos pueden ver el módulo "Consultas" en su sidebar.
        El permiso <code>{{ permission_name }}</code> es individual y solo se otorga aquí.
      </p>
    </div>

    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-text class="pa-4">
        <v-text-field
          v-model="search"
          prepend-inner-icon="mdi-magnify"
          label="Buscar por nombre, email o username..."
          variant="outlined"
          density="compact"
          hide-details
          clearable
        />
      </v-card-text>
    </v-card>

    <v-card rounded="xl" elevation="0" border>
      <v-table density="comfortable">
        <thead>
          <tr>
            <th>Médico</th>
            <th>Email</th>
            <th>Username</th>
            <th>Rol</th>
            <th class="text-end">Consultas Avanzadas</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="users.data.length === 0">
            <td colspan="5" class="text-center py-6 text-medium-emphasis">
              Sin resultados
            </td>
          </tr>
          <tr v-for="user in users.data" :key="user.id">
            <td class="font-weight-medium">{{ user.name }}</td>
            <td class="text-body-2">{{ user.email }}</td>
            <td class="text-body-2 text-medium-emphasis">{{ user.legacy_username || '—' }}</td>
            <td>
              <v-chip
                v-for="role in user.roles"
                :key="role"
                size="x-small"
                variant="tonal"
                class="me-1"
              >
                {{ role }}
              </v-chip>
            </td>
            <td class="text-end">
              <v-switch
                :model-value="user.has_advanced_access"
                color="primary"
                hide-details
                density="compact"
                inset
                :loading="togglingId === user.id"
                :disabled="togglingId === user.id"
                @click.stop="toggleAccess(user)"
              />
            </td>
          </tr>
        </tbody>
      </v-table>

      <div v-if="users.last_page > 1" class="d-flex justify-center align-center pa-3 ga-2">
        <v-btn
          variant="text"
          size="small"
          :disabled="!users.prev_page_url"
          prepend-icon="mdi-chevron-left"
          @click="goToPage(users.prev_page_url)"
        >
          Anterior
        </v-btn>
        <span class="text-caption text-medium-emphasis">
          Página {{ users.current_page }} / {{ users.last_page }} ({{ users.total }} médicos)
        </span>
        <v-btn
          variant="text"
          size="small"
          :disabled="!users.next_page_url"
          append-icon="mdi-chevron-right"
          @click="goToPage(users.next_page_url)"
        >
          Siguiente
        </v-btn>
      </div>
    </v-card>
  </LayoutV2>
</template>

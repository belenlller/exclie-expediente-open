<script setup>
import { ref, computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  routes: { type: Array, default: () => [] },
  roles: { type: Array, default: () => [] },
  permissions: { type: Array, default: () => [] },
  stats: { type: Object, default: () => ({}) },
})

const routeFilter = ref('')
const selectedType = ref('all')
const selectedRole = ref('all')
const activeTab = ref('routes')

const filteredRoutes = computed(() => {
  let filtered = props.routes
  if (routeFilter.value) {
    const search = routeFilter.value.toLowerCase()
    filtered = filtered.filter(
      (r) =>
        r.uri.toLowerCase().includes(search) ||
        (r.name && r.name.toLowerCase().includes(search)) ||
        r.action.toLowerCase().includes(search),
    )
  }
  if (selectedType.value !== 'all') filtered = filtered.filter((r) => r.type === selectedType.value)
  if (selectedRole.value !== 'all') filtered = filtered.filter((r) => r.roles.includes(selectedRole.value))
  return filtered
})

const authRoutes = computed(() => props.routes.filter((r) => r.hasAuth))
const publicRoutes = computed(() => props.routes.filter((r) => !r.hasAuth))

function getMethodColor(method) {
  const colors = { GET: 'success', POST: 'info', PUT: 'warning', PATCH: 'warning', DELETE: 'error' }
  return colors[method] || 'default'
}

const typeOptions = [
  { title: tr('Todos'), value: 'all' },
  { title: 'Web', value: 'web' },
  { title: 'API', value: 'api' },
]

const roleOptions = computed(() => [
  { title: tr('Todos'), value: 'all' },
  ...props.roles.map((r) => ({ title: r.name, value: r.name })),
])

const statCards = computed(() => [
  { label: tr('Total de Rutas'), value: props.stats.totalRoutes, color: 'primary', icon: 'mdi-routes' },
  { label: tr('Rutas Web'), value: props.stats.webRoutes, color: 'success', icon: 'mdi-web' },
  { label: tr('Roles'), value: props.stats.totalRoles, color: 'warning', icon: 'mdi-shield-account' },
  { label: tr('Permisos'), value: props.stats.totalPermissions, color: 'info', icon: 'mdi-key' },
])
</script>

<template>
  <Head title="Debug" />
  <LayoutV2>
    <template #title>Debug</template>

    <div class="mb-6">
      <h1 class="text-h5 font-weight-bold">Panel de Depuracion del Sistema</h1>
      <p class="text-body-2 text-medium-emphasis mt-1">Vista completa de rutas, roles y permisos para diagnostico.</p>
    </div>

    <!-- Stats -->
    <v-row dense class="mb-4">
      <v-col v-for="stat in statCards" :key="stat.label" cols="6" md="3">
        <v-card rounded="xl" elevation="0" border class="text-center pa-4">
          <v-avatar :color="stat.color" size="40" variant="tonal" class="mb-2"><v-icon :icon="stat.icon" /></v-avatar>
          <div class="text-h5 font-weight-bold" :class="`text-${stat.color}`">{{ stat.value }}</div>
          <div class="text-caption text-medium-emphasis">{{ stat.label }}</div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Filters -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-text class="pa-4">
        <v-row dense align="center">
          <v-col cols="12" md="5">
            <v-text-field v-model="routeFilter" placeholder="URI, nombre o controlador..." variant="outlined" density="compact" hide-details prepend-inner-icon="mdi-magnify" />
          </v-col>
          <v-col cols="6" md="3">
            <v-select v-model="selectedType" :items="typeOptions" label="Tipo" variant="outlined" density="compact" hide-details />
          </v-col>
          <v-col cols="6" md="3">
            <v-select v-model="selectedRole" :items="roleOptions" label="Rol" variant="outlined" density="compact" hide-details />
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <!-- Tabs -->
    <v-tabs v-model="activeTab" class="mb-4">
      <v-tab value="routes">Todas las Rutas</v-tab>
      <v-tab value="roles">Roles y Permisos</v-tab>
      <v-tab value="summary">Resumen de Acceso</v-tab>
    </v-tabs>

    <v-tabs-window v-model="activeTab">
      <!-- Routes Tab -->
      <v-tabs-window-item value="routes">
        <v-card rounded="xl" elevation="0" border>
          <v-table hover density="compact">
            <thead>
              <tr>
                <th style="width: 110px">Metodos</th>
                <th style="min-width: 200px">URI</th>
                <th style="min-width: 140px">Nombre</th>
                <th style="width: 70px">Tipo</th>
                <th style="min-width: 180px">Controlador</th>
                <th style="min-width: 140px">Roles</th>
                <th style="min-width: 130px">Permisos</th>
                <th style="width: 80px">Auth</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(r, i) in filteredRoutes" :key="i">
                <td>
                  <div class="d-flex flex-wrap ga-1">
                    <v-chip v-for="m in r.methods" :key="m" size="x-small" :color="getMethodColor(m)" variant="flat">{{ m }}</v-chip>
                  </div>
                </td>
                <td><code class="text-body-2">{{ r.uri }}</code></td>
                <td>
                  <span v-if="r.name" class="text-body-2 text-primary">{{ r.name }}</span>
                  <span v-else class="text-caption text-medium-emphasis">-</span>
                </td>
                <td><v-chip size="x-small" :color="r.type === 'web' ? 'success' : 'info'" variant="tonal">{{ r.type }}</v-chip></td>
                <td class="text-caption">{{ r.action }}</td>
                <td>
                  <div class="d-flex flex-wrap ga-1">
                    <v-chip v-for="role in r.roles" :key="role" size="x-small" variant="tonal">{{ role }}</v-chip>
                    <span v-if="r.roles.length === 0" class="text-caption text-medium-emphasis">-</span>
                  </div>
                </td>
                <td>
                  <div class="d-flex flex-wrap ga-1">
                    <v-chip v-for="perm in r.permissions" :key="perm" size="x-small" color="secondary" variant="tonal">{{ perm }}</v-chip>
                    <span v-if="r.permissions.length === 0" class="text-caption text-medium-emphasis">-</span>
                  </div>
                </td>
                <td>
                  <v-icon v-if="r.hasAuth" icon="mdi-lock" size="small" color="warning" />
                  <v-icon v-if="r.hasVerified" icon="mdi-check-circle" size="small" color="info" class="ml-1" />
                </td>
              </tr>
            </tbody>
          </v-table>
          <div class="text-caption text-medium-emphasis pa-3 text-center">{{ filteredRoutes.length }} rutas</div>
        </v-card>
      </v-tabs-window-item>

      <!-- Roles Tab -->
      <v-tabs-window-item value="roles">
        <v-row>
          <v-col v-for="role in roles" :key="role.id" cols="12" md="6">
            <v-card rounded="xl" elevation="0" border class="pa-4">
              <div class="d-flex justify-space-between align-center mb-3">
                <span class="text-subtitle-1 font-weight-bold">{{ role.name }}</span>
                <v-chip size="small" color="info" variant="tonal">{{ role.permissions.length }} permisos</v-chip>
              </div>
              <div class="d-flex flex-wrap ga-1">
                <v-chip v-for="perm in role.permissions" :key="perm.id" size="x-small" variant="tonal">{{ perm.name }}</v-chip>
              </div>
            </v-card>
          </v-col>
        </v-row>
      </v-tabs-window-item>

      <!-- Summary Tab -->
      <v-tabs-window-item value="summary">
        <v-row class="mb-4">
          <v-col cols="12" md="6">
            <v-card rounded="xl" elevation="0" border class="pa-6 text-center">
              <div class="text-h4 font-weight-bold text-warning">{{ authRoutes.length }}</div>
              <div class="text-body-2 text-medium-emphasis">Rutas Protegidas (Auth)</div>
            </v-card>
          </v-col>
          <v-col cols="12" md="6">
            <v-card rounded="xl" elevation="0" border class="pa-6 text-center">
              <div class="text-h4 font-weight-bold text-success">{{ publicRoutes.length }}</div>
              <div class="text-body-2 text-medium-emphasis">Rutas Publicas</div>
            </v-card>
          </v-col>
        </v-row>

        <v-card rounded="xl" elevation="0" border>
          <v-card-title class="text-subtitle-1 font-weight-bold">Rutas por Rol</v-card-title>
          <v-card-text class="pa-4">
            <div v-for="role in roles" :key="role.id" class="d-flex align-center ga-3 mb-3">
              <span class="font-weight-medium" style="width: 140px">{{ role.name }}</span>
              <v-progress-linear
                :model-value="(routes.filter(r => r.roles.includes(role.name)).length / routes.length) * 100"
                color="primary"
                rounded
                height="16"
                class="flex-grow-1"
              />
              <span class="text-body-2 text-medium-emphasis" style="width: 40px; text-align: right">
                {{ routes.filter(r => r.roles.includes(role.name)).length }}
              </span>
            </div>
          </v-card-text>
        </v-card>
      </v-tabs-window-item>
    </v-tabs-window>
  </LayoutV2>
</template>

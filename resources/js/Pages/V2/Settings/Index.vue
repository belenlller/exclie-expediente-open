<script setup>
import { computed } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'

const props = defineProps({
  organization: { type: Object, required: true },
  doctors: { type: Array, default: () => [] },
  users: { type: Array, default: () => [] },
})

const page = usePage()
const userRoles = computed(() => page.props.auth?.user?.roles || [])
const isPaciente = computed(() => userRoles.value.includes('Paciente'))

const leftSections = computed(() => {
  if (isPaciente.value) {
    return [
      {
        section: 'Mi Cuenta',
        items: [
          { icon: 'mdi-account-edit', color: 'primary', title: 'Mi Perfil', description: 'Actualiza tu informacion personal y datos de contacto.', route: 'v2.profile.edit' },
        ],
      },
    ]
  }

  return [
    {
      section: 'Mi Consultorio',
      items: [
        { icon: 'mdi-account-edit', color: 'primary', title: 'Perfil y Branding', description: 'Gestiona tu Cedula, Universidad, Logo y Firma Digital.', route: 'v2.profile.edit' },
        { icon: 'mdi-palette', color: 'purple', title: 'Documentos y Plantillas', description: 'Disena recetas e informes medicos para aseguradoras.', route: 'v2.admin.templates.index' },
        ...(page.props.abilities?.signedDocuments
          ? [{ icon: 'mdi-draw-pen', color: 'teal', title: 'e.firma', description: 'Firma tus recetas con tu e.firma del SAT y un QR verificable.', route: 'v2.settings.efirma' }]
          : []),
      ],
    },
    {
      section: 'Administracion',
      items: [
        { icon: 'mdi-format-list-bulleted', color: 'success', title: 'Servicios y Productos', description: 'Configura tus precios, codigos de servicio e inventario.', route: 'v2.admin.services.index' },
        { icon: 'mdi-receipt-text', color: 'warning', title: 'Recibos', description: 'Historial de recibos y configuracion fiscal.', route: 'v2.admin.receipts.index' },
      ],
    },
  ]
})

const rightSections = computed(() => {
  if (isPaciente.value) {
    return [
      {
        section: 'Sistema',
        items: [
          { icon: 'mdi-translate', color: 'cyan', title: 'Region e Idioma', description: 'Administra el idioma de la interfaz y define tu region.', route: 'v2.settings.locale' },
        ],
      },
    ]
  }

  return [
    {
      section: 'Sistema',
      items: [
        { icon: 'mdi-translate', color: 'cyan', title: 'Region e Idioma', description: 'Administra el idioma de la interfaz y define tu region.', route: 'v2.settings.locale' },
        { icon: 'mdi-stethoscope', color: 'indigo', title: 'Especialidades', description: 'Activa las especialidades clinicas que deseas usar en Nueva Consulta.', route: 'v2.settings.specialties' },
        { icon: 'mdi-food-apple', color: 'lime', title: 'Dietas', description: 'Activa y administra ingredientes, recetas y plantillas de dieta.', route: 'v2.settings.diets' },
        { icon: 'mdi-stethoscope-check', color: 'teal', title: 'Consultas Avanzadas', description: 'Habilita el modulo Consultas para medicos individuales (solo Super Admin).', route: 'v2.settings.consultations-access' },
        { icon: 'mdi-cog', color: 'grey', title: 'Configuracion Avanzada', description: 'Opciones avanzadas del sistema y organizacion.', route: 'v2.admin.settings.index' },
      ],
    },
  ]
})

function resolveRoute(routeName) {
  try {
    if (typeof route !== 'function') return null
    return route(routeName)
  } catch {
    return null
  }
}

function filterSections(sections) {
  return sections
    .map((section) => ({
      ...section,
      items: section.items
        .map((card) => ({ ...card, href: resolveRoute(card.route) }))
        .filter((card) => Boolean(card.href)),
    }))
    .filter((section) => section.items.length > 0)
}

const left = computed(() => filterSections(leftSections.value))
const right = computed(() => filterSections(rightSections.value))

function navigate(href) {
  router.visit(href)
}
</script>

<template>
  <LayoutV2>
    <Head title="Configuración" />
    <template #title>Configuracion</template>

    <div class="mb-8">
      <h1 class="text-h4 font-weight-bold">Configuracion</h1>
      <p class="text-body-2 text-medium-emphasis mt-1">Centro de configuracion de tu consultorio medico</p>
    </div>

    <div class="settings-layout">
      <!-- Columna izquierda: Mi Consultorio + Administracion -->
      <div>
        <div v-for="(section, sIdx) in left" :key="section.section" :class="{ 'mb-10': sIdx < left.length - 1 }">
          <div class="text-overline text-medium-emphasis font-weight-bold mb-4">{{ section.section }}</div>
          <div class="d-flex flex-column ga-4">
            <v-card
              v-for="card in section.items"
              :key="card.title"
              rounded="xl"
              elevation="0"
              class="settings-card"
              @click="navigate(card.href)"
            >
              <v-card-text class="d-flex align-center ga-4 pa-6">
                <v-avatar :color="card.color" size="44" rounded="lg" variant="tonal">
                  <v-icon :icon="card.icon" size="22" />
                </v-avatar>
                <div class="flex-grow-1">
                  <div class="text-subtitle-2 font-weight-bold">{{ card.title }}</div>
                  <div class="text-caption text-medium-emphasis mt-1">{{ card.description }}</div>
                </div>
                <v-icon icon="mdi-chevron-right" class="settings-card__chevron" />
              </v-card-text>
            </v-card>
          </div>
        </div>
      </div>

      <!-- Columna derecha: Sistema -->
      <div>
        <div v-for="section in right" :key="section.section">
          <div class="text-overline text-medium-emphasis font-weight-bold mb-4">{{ section.section }}</div>
          <div class="d-flex flex-column ga-4">
            <v-card
              v-for="card in section.items"
              :key="card.title"
              rounded="xl"
              elevation="0"
              class="settings-card"
              @click="navigate(card.href)"
            >
              <v-card-text class="d-flex align-center ga-4 pa-6">
                <v-avatar :color="card.color" size="44" rounded="lg" variant="tonal">
                  <v-icon :icon="card.icon" size="22" />
                </v-avatar>
                <div class="flex-grow-1">
                  <div class="text-subtitle-2 font-weight-bold">{{ card.title }}</div>
                  <div class="text-caption text-medium-emphasis mt-1">{{ card.description }}</div>
                </div>
                <v-icon icon="mdi-chevron-right" class="settings-card__chevron" />
              </v-card-text>
            </v-card>
          </div>
        </div>
      </div>
    </div>

    <v-alert type="info" variant="tonal" rounded="xl" class="mt-10">
      <v-alert-title class="text-subtitle-2 font-weight-bold">Necesitas ayuda?</v-alert-title>
      Cada modulo de configuracion esta disenado para ser intuitivo. Si tienes dudas, consulta la documentacion o contacta al soporte.
    </v-alert>
  </LayoutV2>
</template>

<style scoped>
.settings-layout {
  display: grid;
  grid-template-columns: 1fr;
  gap: 40px;
}

@media (min-width: 960px) {
  .settings-layout {
    grid-template-columns: 1fr 1fr;
    gap: 48px;
    align-items: start;
  }
}

.settings-card {
  cursor: pointer;
  border: 1px solid rgba(var(--v-border-color), 0.12);
  transition: box-shadow 0.2s ease, border-color 0.2s ease;
}

.settings-card:hover {
  box-shadow: 0 2px 12px rgba(0, 0, 0, 0.07);
  border-color: rgba(var(--v-theme-primary), 0.25);
}

.v-theme--dark .settings-card:hover {
  box-shadow: 0 2px 12px rgba(0, 0, 0, 0.3);
}

.settings-card__chevron {
  color: rgba(var(--v-theme-on-surface), 0.25);
  transition: transform 0.2s ease, color 0.2s ease;
}

.settings-card:hover .settings-card__chevron {
  transform: translateX(3px);
  color: rgb(var(--v-theme-primary));
}
</style>

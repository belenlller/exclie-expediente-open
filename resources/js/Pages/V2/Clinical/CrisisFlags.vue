<script setup>
// Banderas de crisis del Acompañante — vista del médico. SOLO el hecho:
// nunca el contenido de la plática (promesa del consentimiento).
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineOptions({ layout: LayoutV2 })

defineProps({ flags: { type: Array, default: () => [] } })

const levelMeta = {
  crisis: { label: tr('CRISIS'), color: 'error', icon: 'mdi-alert-octagon' },
  elevated: { label: tr('Elevado'), color: 'warning', icon: 'mdi-alert' },
}

function fmt(dt) {
  if (!dt) return ''
  return new Date(dt).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' })
}

function ack(f) {
  router.patch(route('v2.crisis-flags.ack', f.id), {}, { preserveScroll: true })
}
</script>

<template>
  <Head title="Banderas de crisis" />
  <v-container max-width="900">
    <div class="d-flex align-center ga-2 mb-1">
      <v-icon icon="mdi-flag" color="error" />
      <h1 class="text-h6">Banderas de crisis — Acompañante</h1>
    </div>
    <v-alert type="info" variant="tonal" density="compact" class="mb-4 text-body-2">
      Aviso de que el sistema detectó una posible situación de riesgo en el espacio de acompañamiento
      del paciente (chat o cuestionario). <strong>El contenido de la conversación no es visible</strong> —
      es la promesa del consentimiento. Atender la bandera = contactar al paciente por tus canales clínicos.
    </v-alert>

    <v-card rounded="xl" elevation="0" border>
      <v-list v-if="flags.length" lines="two">
        <v-list-item v-for="f in flags" :key="f.id" :class="{ 'opacity-60': f.acknowledged_at }">
          <template #prepend>
            <v-icon :color="levelMeta[f.level]?.color || 'grey'">{{ levelMeta[f.level]?.icon || 'mdi-flag' }}</v-icon>
          </template>
          <v-list-item-title>
            {{ f.patient_name || ('Paciente #' + f.patient_id) }}
            <v-chip size="x-small" variant="flat" :color="levelMeta[f.level]?.color" class="ml-2">{{ levelMeta[f.level]?.label || f.level }}</v-chip>
            <v-chip size="x-small" variant="tonal" class="ml-1">{{ f.origin }}</v-chip>
          </v-list-item-title>
          <v-list-item-subtitle>
            Detectada: {{ fmt(f.detected_at) }}
            <template v-if="f.acknowledged_at"> · Atendida: {{ fmt(f.acknowledged_at) }}</template>
          </v-list-item-subtitle>
          <template #append>
            <v-btn
              v-if="!f.acknowledged_at"
              size="small" color="primary" variant="tonal"
              prepend-icon="mdi-check"
              @click="ack(f)"
            >Atendida</v-btn>
            <v-icon v-else color="success" size="20">mdi-check-circle</v-icon>
          </template>
        </v-list-item>
      </v-list>
      <v-card-text v-else class="text-medium-emphasis text-body-2">
        Sin banderas de crisis. 💚
      </v-card-text>
    </v-card>
  </v-container>
</template>

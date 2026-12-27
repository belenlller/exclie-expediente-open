<template>
  <v-card elevation="0" v-if="size === 'full'" class="text-center pa-4">
    <v-avatar :size="120" :color="avatarColor" class="mx-auto mb-3">
      <v-img v-if="patient.profile_photo_path" :src="`/storage/${patient.profile_photo_path}`" :alt="fullName" />
      <span v-else class="text-h4 text-white">{{ initials }}</span>
    </v-avatar>

    <h5 class="text-h5 mb-1">{{ fullName }}</h5>
    <p class="text-caption text-grey">ID: {{ patient.id }}</p>
    <p v-if="patient.curp" class="text-caption text-grey mt-1">
      CURP: {{ patient.curp }}<span v-if="curpPorConfirmar(patient.curp)" class="text-warning"> (por confirmar)</span>
    </p>

    <v-list density="compact" class="mt-2">
      <v-list-item prepend-icon="mdi-cake-variant">
        <v-list-item-title>{{ age !== null ? `${age} años` : 'Sin registro' }}</v-list-item-title>
        <v-list-item-subtitle>Edad</v-list-item-subtitle>
      </v-list-item>

      <v-list-item prepend-icon="mdi-gender-male-female">
        <v-list-item-title>{{ sexLabel }}</v-list-item-title>
        <v-list-item-subtitle>Sexo</v-list-item-subtitle>
      </v-list-item>

      <v-list-item prepend-icon="mdi-calendar">
        <v-list-item-title>{{ formattedBirthDate }}</v-list-item-title>
        <v-list-item-subtitle>Fecha de nacimiento</v-list-item-subtitle>
      </v-list-item>

      <v-list-item prepend-icon="mdi-phone">
        <v-list-item-title>
          {{ patient.mobile_phone || 'Sin registro' }}
          <v-btn
            v-if="patient.mobile_phone"
            icon
            variant="text"
            size="x-small"
            color="green"
            @click="openWhatsApp"
          >
            <v-icon>mdi-whatsapp</v-icon>
          </v-btn>
        </v-list-item-title>
        <v-list-item-subtitle>Contacto</v-list-item-subtitle>
      </v-list-item>

      <!-- Ficha de identificación (una médica usuaria, 2026-10-28: "a qué se dedica y quién la recomendó") -->
      <v-list-item v-if="patient.occupation" prepend-icon="mdi-briefcase-outline">
        <v-list-item-title class="text-wrap">{{ patient.occupation }}</v-list-item-title>
        <v-list-item-subtitle>Ocupación</v-list-item-subtitle>
      </v-list-item>

      <v-list-item v-if="patient.referred_by" prepend-icon="mdi-account-heart-outline">
        <v-list-item-title class="text-wrap">{{ patient.referred_by }}</v-list-item-title>
        <v-list-item-subtitle>Recomendado por</v-list-item-subtitle>
      </v-list-item>
    </v-list>
  </v-card>

  <div v-else class="d-flex align-center ga-3">
    <v-avatar :size="48" :color="avatarColor">
      <v-img v-if="patient.profile_photo_path" :src="`/storage/${patient.profile_photo_path}`" :alt="fullName" />
      <span v-else class="text-body-1 text-white">{{ initials }}</span>
    </v-avatar>

    <div class="d-flex align-center ga-2 flex-wrap">
      <span class="text-body-1 font-weight-medium">{{ fullName }}</span>
      <span class="text-body-2 text-grey">{{ age !== null ? `${age} años` : '' }}</span>
      <v-chip size="x-small" :color="patient.sex === 'M' ? 'blue' : 'pink'" variant="tonal">
        {{ sexLabel }}
      </v-chip>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { normalizePhoneForWhatsApp } from '@/Utils/whatsapp'
import { curpPorConfirmar } from '@/Utils/curp'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  patient: {
    type: Object,
    required: true,
  },
  size: {
    type: String,
    default: 'full',
    validator: (v) => ['compact', 'full'].includes(v),
  },
})

const fullName = computed(() => {
  const parts = [props.patient.first_name, props.patient.paternal_last_name, props.patient.maternal_last_name]
  return parts.filter(Boolean).join(' ')
})

const initials = computed(() => {
  const first = props.patient.first_name?.[0] || ''
  const last = props.patient.paternal_last_name?.[0] || ''
  return (first + last).toUpperCase()
})

/**
 * Parsea fechas evitando interpretación UTC:
 * - "YYYY-MM-DD"          → fuerza T00:00:00 local
 * - "YYYY-MM-DDTHH:..Z"   → extrae solo la fecha y la usa como local
 */
function parseLocalDate(val) {
  if (!val) return null
  const s = String(val)
  const datePart = s.includes('T') ? s.slice(0, 10) : (s.length >= 10 ? s.slice(0, 10) : s)
  const d = new Date(datePart + 'T00:00:00')
  return isNaN(d.getTime()) ? null : d
}

const age = computed(() => {
  const birthDate = parseLocalDate(props.patient.birth_date)
  if (!birthDate) return null
  const today = new Date()
  let years = today.getFullYear() - birthDate.getFullYear()
  const monthDiff = today.getMonth() - birthDate.getMonth()
  if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
    years--
  }
  return years >= 0 ? years : null
})

const avatarColor = computed(() => {
  const colors = ['teal', 'cyan', 'indigo', 'deep-purple', 'blue', 'green', 'orange', 'pink']
  const name = fullName.value || ''
  let hash = 0
  for (let i = 0; i < name.length; i++) {
    hash = name.charCodeAt(i) + ((hash << 5) - hash)
  }
  return colors[Math.abs(hash) % colors.length]
})

const sexLabel = computed(() => {
  const map = { M: tr('Masculino'), F: tr('Femenino') }
  return map[props.patient.sex] || props.patient.sex || tr('No especificado')
})

const formattedBirthDate = computed(() => {
  if (!props.patient.birth_date) return tr('Sin registro')
  const date = parseLocalDate(props.patient.birth_date)
  if (!date) return String(props.patient.birth_date)
  return date.toLocaleDateString('es-MX', { day: '2-digit', month: 'long', year: 'numeric' })
})

const openWhatsApp = () => {
  const phone = normalizePhoneForWhatsApp(props.patient.mobile_phone)
  if (phone) {
    window.open(`https://wa.me/${phone}`, '_blank', 'noopener,noreferrer')
  }
}
</script>

<template>
  <div
    class="tl-row d-flex align-center"
    :class="{ 'tl-row--clickable': clickable }"
    @click="clickable && $emit('click')"
  >
    <!-- Icon -->
    <v-icon :color="iconColor" size="18" class="tl-row__icon">{{ resolvedIcon }}</v-icon>

    <!-- Date -->
    <span class="tl-row__date text-caption text-medium-emphasis">{{ date }}</span>

    <!-- Content: one-line with truncation -->
    <div class="tl-row__content">
      <span class="text-body-2 font-weight-medium tl-row__title">{{ title }}</span>

      <!-- Consultation inline extras -->
      <template v-if="type === 'consultation' && consultation">
        <span v-if="reasonText && reasonText !== 'Sin motivo registrado'" class="tl-row__sep">—</span>
        <span v-if="reasonText && reasonText !== 'Sin motivo registrado'" class="text-caption text-medium-emphasis tl-row__reason">{{ reasonText }}</span>

        <v-chip
          v-for="dx in (consultation.diagnoses || []).slice(0, 2)"
          :key="dx.id"
          size="x-small"
          color="primary"
          variant="tonal"
          class="ml-1"
          style="height: 18px; font-size: 10px;"
        >
          {{ dx.code_system === 'custom' ? truncate(dx.description, 20) : dx.code }}
        </v-chip>
        <v-chip
          v-if="(consultation.diagnoses?.length || 0) > 2"
          size="x-small"
          variant="outlined"
          class="ml-1"
          style="height: 18px; font-size: 10px;"
        >+{{ consultation.diagnoses.length - 2 }}</v-chip>

        <!-- Sub-item indicators -->
        <v-icon v-if="consultation.prescriptions?.length" size="14" color="green" class="ml-1" title="Recetas">mdi-pill</v-icon>
        <v-icon v-if="consultation.study_orders?.length || consultation.studyOrders?.length" size="14" color="blue" class="ml-1" title="Orden de estudios">mdi-clipboard-list</v-icon>
        <v-icon v-if="consultation.surgical_note || consultation.surgicalNote" size="14" color="red" class="ml-1" title="Nota quirúrgica">mdi-hospital-box</v-icon>
      </template>

      <!-- Result inline -->
      <template v-if="type === 'result' && result">
        <span v-if="result.result_text" class="tl-row__sep">—</span>
        <span v-if="result.result_text" class="text-caption text-medium-emphasis tl-row__reason">{{ truncate(result.result_text, 50) }}</span>
      </template>

      <!-- Biosignal inline -->
      <template v-if="type === 'biosignal'">
        <span class="tl-row__sep">·</span>
        <span class="text-caption text-medium-emphasis">{{ biosignalFileType }}</span>
        <span v-if="biosignalSpecialty" class="text-caption text-medium-emphasis ml-1">{{ biosignalSpecialty }}</span>
      </template>

      <!-- Radiology inline -->
      <template v-if="type === 'radiology' && radiologyStudyCount">
        <span class="tl-row__sep">·</span>
        <span class="text-caption text-medium-emphasis">{{ radiologyStudyCount }} estudio(s)</span>
      </template>

      <!-- Badge -->
      <v-chip
        v-if="badge"
        size="x-small"
        :color="badgeColor"
        variant="flat"
        class="ml-1"
        style="height: 18px; font-size: 10px;"
      >{{ badgeLabel }}</v-chip>
    </div>

    <!-- Desktop actions -->
    <div class="tl-row__actions d-none d-sm-flex align-center ga-1">
      <slot name="actions" />
    </div>

    <!-- Mobile 3-dot menu -->
    <div class="tl-row__menu d-sm-none">
      <v-menu location="bottom end">
        <template #activator="{ props: menuProps }">
          <v-btn icon="mdi-dots-vertical" variant="text" size="x-small" v-bind="menuProps" @click.stop />
        </template>
        <v-list density="compact">
          <slot name="menu-items" />
        </v-list>
      </v-menu>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  date: { type: String, required: true },
  type: {
    type: String,
    default: 'consultation',
    validator: (v) => ['consultation', 'result', 'study', 'biosignal', 'radiology'].includes(v),
  },
  icon: { type: String, default: null },
  title: { type: String, required: true },
  badge: { type: String, default: null },
  clickable: { type: Boolean, default: true },
  consultation: { type: Object, default: null },
  result: { type: Object, default: null },
  biosignalFileType: { type: String, default: null },
  biosignalSpecialty: { type: String, default: null },
  biosignalSize: { type: String, default: null },
  radiologyStudyCount: { type: Number, default: null },
})

defineEmits(['click'])

const iconDefaults = {
  consultation: 'mdi-stethoscope',
  result: 'mdi-flask',
  study: 'mdi-file-document',
  biosignal: 'mdi-pulse',
  radiology: 'mdi-radiology-box',
}

const colorMap = {
  consultation: 'primary',
  result: 'info',
  study: 'warning',
  biosignal: 'teal',
  radiology: 'orange',
}

const resolvedIcon = computed(() => props.icon || iconDefaults[props.type])
const iconColor = computed(() => colorMap[props.type] || 'primary')

const badgeColor = computed(() => {
  const map = { PRIMERA_VEZ: 'info', SUBSECUENTE: 'primary' }
  return map[props.badge] || 'grey'
})

const badgeLabel = computed(() => {
  const map = { PRIMERA_VEZ: tr('1ra vez'), SUBSECUENTE: tr('Subsec.') }
  return map[props.badge] || props.badge
})

const reasonText = computed(() => {
  const c = props.consultation
  if (!c) return null
  const raw = c.reason || c.subjective || ''
  const text = raw.trim()
  if (!text || text === 'x' || text === 'X' || text === '-' || text === '.') return tr('Sin motivo registrado')
  return text.length > 50 ? text.substring(0, 50) + '...' : text
})

function truncate(str, len) {
  if (!str) return ''
  return str.length > len ? str.substring(0, len) + '...' : str
}
</script>

<style scoped>
.tl-row {
  height: 40px;
  min-height: 40px;
  padding: 0 12px;
  gap: 8px;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  transition: background-color 0.15s ease;
  user-select: none;
}

.tl-row--clickable {
  cursor: pointer;
}

.tl-row--clickable:hover {
  background-color: rgba(var(--v-theme-on-surface), 0.04);
}

.tl-row__icon {
  flex-shrink: 0;
}

.tl-row__date {
  flex-shrink: 0;
  width: 80px;
  min-width: 80px;
  font-family: monospace;
  font-size: 11px !important;
  white-space: nowrap;
}

.tl-row__content {
  flex: 1;
  min-width: 0;
  display: flex;
  align-items: center;
  overflow: hidden;
  white-space: nowrap;
  gap: 2px;
}

.tl-row__title {
  flex-shrink: 0;
  max-width: 180px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.tl-row__sep {
  flex-shrink: 0;
  margin: 0 2px;
  opacity: 0.4;
  font-size: 12px;
}

.tl-row__reason {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.tl-row__actions {
  flex-shrink: 0;
}

.tl-row__menu {
  flex-shrink: 0;
}

/* Compact actions within the slot */
.tl-row__actions :deep(.v-btn) {
  height: 24px !important;
  font-size: 11px !important;
  padding: 0 8px !important;
}
</style>

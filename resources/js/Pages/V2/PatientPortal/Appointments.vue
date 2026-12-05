<script setup>
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { useDisplay, useTheme } from 'vuetify'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import FullCalendar from '@fullcalendar/vue3'
import dayGridPlugin from '@fullcalendar/daygrid'
import timeGridPlugin from '@fullcalendar/timegrid'
import listPlugin from '@fullcalendar/list'
import interactionPlugin from '@fullcalendar/interaction'
import esLocale from '@fullcalendar/core/locales/es'
import frLocale from '@fullcalendar/core/locales/fr'
import jaLocale from '@fullcalendar/core/locales/ja'
import koLocale from '@fullcalendar/core/locales/ko'
import { usePortalFormat, parsePortalDate } from '@/composables/usePortalFormat'
import PortalEmpty from '@/Components/V2/PortalEmpty.vue'

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  appointments: Array,
  patient: Object,
  isDoctor: { type: Boolean, default: false },
})

const { t, lang, fmtTime, dateBlock, fmtDateLong } = usePortalFormat()
const theme = useTheme()
const { smAndDown } = useDisplay()

// FullCalendar trae su propio paquete de idiomas — mismo idioma que el resto
// del portal (locale.language) para que el calendario no quede en español
// cuando el paciente cambia de idioma.
const calendarLocale = computed(() => {
  const map = { es: esLocale, fr: frLocale, ja: jaLocale, ko: koLocale }
  return map[lang.value] // 'en' usa el default de FullCalendar (sin locale)
})

// Colores del tema de Vuetify (cambian solos en modo oscuro).
const statusColorMap = computed(() => {
  const c = theme.current.value.colors
  return { confirmed: c.primary, pending: c.warning, cancelled: c.error }
})

// Próximas citas en lista: lo primero que un paciente quiere saber (cuándo, a qué hora, con quién, dónde).
const upcoming = computed(() => {
  const now = Date.now()
  return (props.appointments || [])
    .filter(a => a.status !== 'cancelled' && (parsePortalDate(a.start)?.getTime() ?? 0) >= now - 3600 * 1000)
    .sort((a, b) => parsePortalDate(a.start) - parsePortalDate(b.start))
    .slice(0, 5)
})

const events = computed(() =>
  (props.appointments || []).map(apt => ({
    id: apt.id,
    title: apt.title || t('appt.default_title'),
    start: apt.start,
    end: apt.end,
    backgroundColor: statusColorMap.value[apt.status] || theme.current.value.colors.primary,
    borderColor: statusColorMap.value[apt.status] || theme.current.value.colors.primary,
    extendedProps: {
      doctor: apt.doctor_name,
      location: apt.location,
      meet_link: apt.meet_link,
      status: apt.status,
    },
  }))
)

const calendarOptions = computed(() => ({
  plugins: [dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin],
  // Móvil: lista compacta es más usable que la cuadrícula mensual angosta.
  initialView: smAndDown.value ? 'listWeek' : 'dayGridMonth',
  locale: calendarLocale.value,
  headerToolbar: smAndDown.value
    ? { left: 'prev,next', center: 'title', right: 'listWeek,dayGridMonth' }
    : { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,listWeek' },
  events: events.value,
  height: 'auto',
  eventClick: (info) => {
    const meetLink = info.event.extendedProps?.meet_link
    if (meetLink) {
      window.open(meetLink, '_blank')
    }
  },
}))
</script>

<template>
  <Head :title="t('appt.title')" />

  <div class="tema-a">
    <div class="pt-head">
      <Link :href="isDoctor && patient ? route('v2.portal.patient.summary', patient.id) : route('v2.portal.index')" class="pt-back" :aria-label="t('common.back')">
        <v-icon icon="mdi-arrow-left" />
      </Link>
      <div class="grow">
        <h1 class="pt-title">{{ t('appt.title') }}</h1>
        <p v-if="patient" class="pt-subtitle">{{ patient.full_name }}</p>
      </div>
    </div>

    <!-- Próximas citas -->
    <div class="card pad">
      <div class="sec-head">
        <span class="sec-ico"><v-icon icon="mdi-calendar-clock" size="18" /></span>
        <span class="sec-title">{{ t('appt.upcoming') }}</span>
      </div>
      <div v-if="upcoming.length" class="clist">
        <component :is="a.meet_link ? 'a' : 'div'" v-for="a in upcoming" :key="a.id" class="citem" :class="{ static: !a.meet_link }" :href="a.meet_link || undefined" :target="a.meet_link ? '_blank' : undefined" :rel="a.meet_link ? 'noopener' : undefined">
          <span class="citem-ico date">
            <span class="d">{{ dateBlock(a.start).day }}</span>
            <span class="m">{{ dateBlock(a.start).month }}</span>
          </span>
          <span class="citem-body">
            <span class="citem-title">{{ fmtDateLong(a.start) }} · {{ fmtTime(a.start) }}</span>
            <span class="citem-sub">
              <span>{{ a.title || t('appt.default_title') }}</span>
              <span v-if="a.doctor_name">· {{ a.doctor_name }}</span>
              <span v-if="a.location">· {{ a.location }}</span>
              <span v-if="a.status === 'pending'" class="badge warn">{{ t('appt.legend_pending') }}</span>
              <span v-else-if="a.status === 'confirmed'" class="badge ok">{{ t('appt.legend_confirmed') }}</span>
            </span>
          </span>
          <span v-if="a.meet_link" class="badge ok"><v-icon icon="mdi-video-outline" size="14" /> {{ t('appt.join') }}</span>
        </component>
      </div>
      <PortalEmpty v-else compact icon="mdi-calendar-blank-outline" :title="t('appt.none_upcoming')" :subtitle="t('appt.none_upcoming_sub')" />
    </div>

    <!-- Calendario -->
    <div class="card pad">
      <div class="cal-legend">
        <div class="leg"><span class="cal-dot ok"></span> {{ t('appt.legend_confirmed') }}</div>
        <div class="leg"><span class="cal-dot warn"></span> {{ t('appt.legend_pending') }}</div>
        <div class="leg"><span class="cal-dot err"></span> {{ t('appt.legend_cancelled') }}</div>
      </div>
      <FullCalendar :options="calendarOptions" />
    </div>
  </div>
</template>

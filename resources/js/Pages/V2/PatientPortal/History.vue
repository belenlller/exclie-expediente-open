<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import PortalEmpty from '@/Components/V2/PortalEmpty.vue'
import { usePortalFormat } from '@/composables/usePortalFormat'

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  consultations: Array,
  pagination: Object,
  patient: Object,
  isDoctor: { type: Boolean, default: false },
})

const { t, ti, fmtDate, fmtTime, dateBlock, humanVisitKind } = usePortalFormat()

function diagnosesOf(item) {
  const list = (item.diagnoses || []).map(d => d?.name || d?.diagnosis_name || d?.description).filter(Boolean)
  if (!list.length) return t('hist.no_diagnosis')
  return list.slice(0, 2).join(' · ') + (list.length > 2 ? ` (+${list.length - 2})` : '')
}

// Evita «Dr. Dr. Fulano»: solo antepone el título si el nombre no lo trae ya.
function doctorOf(item) {
  const name = (item.doctor_name || item.doctor?.user?.name || '').trim()
  if (!name || name === t('hist.doctor_generic')) return ''
  if (/^dr[a]?\.?\s/i.test(name)) return name
  const title = item.doctor_title || item.doctor?.user?.professional_title || ''
  return `${title} ${name}`.trim()
}

function goToPage(page) {
  const routeName = props.isDoctor && props.patient ? 'v2.portal.patient.history' : 'v2.portal.history'
  const params = props.isDoctor && props.patient ? { patient: props.patient.id, page } : { page }
  router.get(route(routeName, params), {}, { preserveState: true, preserveScroll: true })
}
</script>

<template>
  <Head :title="t('hist.title')" />

  <div class="tema-a">
    <div class="pt-head">
      <Link :href="isDoctor && patient ? route('v2.portal.patient.summary', patient.id) : route('v2.portal.index')" class="pt-back" :aria-label="t('common.back')">
        <v-icon icon="mdi-arrow-left" />
      </Link>
      <div class="grow">
        <h1 class="pt-title">{{ t('hist.title') }}</h1>
        <p v-if="patient" class="pt-subtitle">{{ patient.full_name }}</p>
      </div>
    </div>

    <div class="note"><v-icon icon="mdi-shield-check-outline" size="18" /> <span>{{ t('portal.consultas_note') }}</span></div>

    <div class="card pad">
      <div v-if="consultations && consultations.length" class="clist">
        <Link v-for="item in consultations" :key="item.id" :href="route('v2.portal.consultation.show', item.id)" class="citem" :data-consultation-id="item.id">
          <span class="citem-ico date">
            <span class="d">{{ dateBlock(item.consulted_at).day }}</span>
            <span class="m">{{ dateBlock(item.consulted_at).month }}</span>
          </span>
          <span class="citem-body">
            <span class="citem-title">{{ diagnosesOf(item) }}</span>
            <span class="citem-sub">
              <span class="badge ok">{{ humanVisitKind(item.visit_kind) }}</span>
              <span>{{ fmtDate(item.consulted_at) }} · {{ fmtTime(item.consulted_at) }}</span>
              <span v-if="doctorOf(item)">· {{ doctorOf(item) }}</span>
            </span>
          </span>
          <v-icon icon="mdi-chevron-right" size="20" class="chev" />
        </Link>
      </div>
      <PortalEmpty v-else icon="mdi-stethoscope" :title="t('portal.no_consultations')" :subtitle="t('portal.no_consultations_sub')" />

      <!-- Paginación -->
      <div v-if="pagination && pagination.last_page > 1" class="pager" style="margin:16px -20px -20px">
        <span class="row-sub xs">{{ ti('hist.showing', { shown: consultations?.length || 0, total: pagination.total }) }}</span>
        <div style="display:flex;gap:8px">
          <button type="button" class="care-btn-outline sm" :disabled="pagination.current_page <= 1" @click="goToPage(pagination.current_page - 1)">{{ t('hist.prev') }}</button>
          <button type="button" class="care-btn-outline sm" :disabled="pagination.current_page >= pagination.last_page" @click="goToPage(pagination.current_page + 1)">{{ t('hist.next') }}</button>
        </div>
      </div>
    </div>
  </div>
</template>

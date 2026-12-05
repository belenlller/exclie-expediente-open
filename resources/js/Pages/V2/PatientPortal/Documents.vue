<script setup>
import { ref, computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import PortalEmpty from '@/Components/V2/PortalEmpty.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { usePortalFormat } from '@/composables/usePortalFormat'

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  documents: Array,
  patient: Object,
  isDoctor: { type: Boolean, default: false },
  consultations: { type: Array, default: () => [] },
})

const { showSuccess, showError } = useSnackbar()
const { t, fmtDate } = usePortalFormat()

// --- Upload form ---
const showUploadDialog = ref(false)
const form = useForm({
  consultation_id: null,
  category: null,
  description: '',
  document_date: new Date().toISOString().split('T')[0],
  file: null,
})

const categories = computed(() => [
  { title: t('doc.cat_lab'), value: 'resultado_lab' },
  { title: t('doc.cat_imaging'), value: 'estudio_gabinete' },
  { title: t('doc.cat_other'), value: 'otro' },
])

const categoryBadgeMap = {
  resultado_lab: 'ok',
  estudio_gabinete: 'info',
  otro: 'gray',
}

function getCategoryName(code) {
  return categories.value.find(c => c.value === code)?.title || code
}

function onFileChange(e) {
  form.file = e.target.files?.[0] || null
}

function upload() {
  form.post(route('portal.documents.upload'), {
    preserveScroll: true,
    onSuccess: () => {
      showUploadDialog.value = false
      form.reset()
      showSuccess(t('doc.upload_success'))
    },
    onError: () => showError(t('doc.upload_error')),
  })
}

function formatDate(dateStr) {
  return fmtDate(dateStr)
}

function downloadFile(url) {
  window.open(url, '_blank')
}
</script>

<template>
  <Head :title="t('doc.title')" />

  <div class="tema-a">
    <div class="pt-head">
      <Link :href="isDoctor && patient ? route('v2.portal.patient.summary', patient.id) : route('v2.portal.index')" class="pt-back" :aria-label="t('common.back')">
        <v-icon icon="mdi-arrow-left" />
      </Link>
      <div class="grow">
        <h1 class="pt-title">{{ t('doc.title') }}</h1>
        <p v-if="patient" class="pt-subtitle">{{ patient.full_name }}</p>
      </div>
      <button v-if="!isDoctor" type="button" class="care-btn" @click="showUploadDialog = true">
        <v-icon icon="mdi-upload" size="18" /> {{ t('doc.upload_btn') }}
      </button>
    </div>

    <div class="note"><v-icon icon="mdi-information" size="18" /> <span>{{ t('doc.intro') }}</span></div>

    <div class="card pad">
      <template v-if="documents && documents.length">
        <div class="clist">
          <div v-for="item in documents" :key="item.id" class="citem static">
            <span class="citem-ico" :class="item.file_type?.includes('pdf') ? 'doc-pdf' : 'doc-img'">
              <v-icon :icon="item.file_type?.includes('pdf') ? 'mdi-file-pdf-box' : 'mdi-file-image'" size="20" />
            </span>
            <span class="citem-body">
              <span class="citem-title">{{ item.file_name }}</span>
              <span class="citem-sub">
                <span class="badge" :class="categoryBadgeMap[item.category] || 'gray'">{{ getCategoryName(item.category) }}</span>
                <span class="txt">{{ formatDate(item.created_at) }}<template v-if="item.consultation_date"> · {{ t('doc.col_consultation') }}: {{ formatDate(item.consultation_date) }}</template></span>
              </span>
            </span>
            <button v-if="item.url" type="button" class="icon-btn" :title="t('portal.download')" :aria-label="t('portal.download')" @click="downloadFile(item.url)"><v-icon icon="mdi-download" size="20" /></button>
          </div>
        </div>
      </template>
      <PortalEmpty v-else icon="mdi-file-document-outline" :title="t('doc.no_documents_title')" :subtitle="t('doc.no_documents_sub')">
        <button v-if="!isDoctor" type="button" class="care-btn-ghost" @click="showUploadDialog = true"><v-icon icon="mdi-upload" size="18" /> {{ t('doc.upload_btn') }}</button>
      </PortalEmpty>
    </div>

    <!-- Modal de subida (tema A) -->
    <div v-if="showUploadDialog" class="tema-a-modal-bg" @click.self="showUploadDialog = false">
      <div class="tema-a-modal">
        <div class="m-head">
          <div class="m-title">{{ t('doc.dialog_title') }}</div>
          <button type="button" class="m-x" :aria-label="t('common.close')" @click="showUploadDialog = false"><v-icon icon="mdi-close" /></button>
        </div>
        <div class="m-body">
          <div class="field">
            <label class="field-label">{{ t('doc.category_label') }}</label>
            <select v-model="form.category" class="select">
              <option :value="null" disabled>—</option>
              <option v-for="c in categories" :key="c.value" :value="c.value">{{ c.title }}</option>
            </select>
            <div v-if="form.errors.category" class="field-error">{{ form.errors.category }}</div>
          </div>
          <div class="field">
            <label class="field-label">{{ t('doc.description_label') }}</label>
            <textarea v-model="form.description" class="textarea" rows="2" :placeholder="t('doc.description_placeholder')"></textarea>
            <div v-if="form.errors.description" class="field-error">{{ form.errors.description }}</div>
          </div>
          <div class="field">
            <label class="field-label">{{ t('doc.date_label') }}</label>
            <input v-model="form.document_date" type="date" class="input" />
            <div v-if="form.errors.document_date" class="field-error">{{ form.errors.document_date }}</div>
          </div>
          <div class="field">
            <label class="field-label">{{ t('doc.file_label') }}</label>
            <input type="file" accept=".pdf,.jpg,.jpeg,.png" class="file" @change="onFileChange" />
            <div v-if="form.errors.file" class="field-error">{{ form.errors.file }}</div>
          </div>
        </div>
        <div class="m-foot">
          <button class="care-btn-ghost" @click="showUploadDialog = false">{{ t('common.cancel') }}</button>
          <button class="care-btn" :disabled="!form.file || form.processing" @click="upload">
            <v-icon icon="mdi-upload" size="16" /> {{ t('doc.upload_action') }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.doc-pdf { background: var(--pt-err-soft); color: var(--pt-err); }
.doc-img { background: var(--pt-info-soft); color: var(--pt-info); }
</style>

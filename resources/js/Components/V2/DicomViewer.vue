<script setup>
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import axios from 'axios';
import wadoLoaderBundleUrl from 'cornerstone-wado-image-loader/dist/cornerstoneWADOImageLoaderNoWebWorkers.bundle.min.js?url';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
  study: { type: Object, required: true },
  visible: { type: Boolean, default: false },
});

const emit = defineEmits(['update:visible']);

const viewportEl = ref(null);
const loading = ref(false);
const error = ref('');
const info = ref('');
const imageIds = ref([]);
const currentImageIndex = ref(0);
const totalImages = computed(() => imageIds.value.length);
const currentSeriesUid = ref('');
const initialized = ref(false);
const MAX_LOCAL_IMAGES = 800;
const MIN_BINARY_CANDIDATE_BYTES = 1024;
const isLocalStudy = computed(() => {
  const source = String(props.study?.source || '').toLowerCase();
  const uid = String(props.study?.study_instance_uid || '').toUpperCase();
  return source === 'local' || uid.startsWith('LOCAL-') || uid.startsWith('LEGACY-');
});

let cornerstoneReady = false;
let cornerstone = null;
let cornerstoneWADOImageLoader = null;
let dicomParser = null;
let JSZip = null;
let wadoLoaderScriptPromise = null;

function loadWadoLoaderScript() {
  if (cornerstoneWADOImageLoader) return Promise.resolve(cornerstoneWADOImageLoader);
  if (typeof window !== 'undefined' && window.cornerstoneWADOImageLoader) {
    cornerstoneWADOImageLoader = window.cornerstoneWADOImageLoader;
    return Promise.resolve(cornerstoneWADOImageLoader);
  }
  if (wadoLoaderScriptPromise) return wadoLoaderScriptPromise;

  wadoLoaderScriptPromise = new Promise((resolve, reject) => {
    const existing = document.querySelector('script[data-cornerstone-wado-loader="1"]');
    if (existing) {
      existing.addEventListener('load', () => {
        cornerstoneWADOImageLoader = window.cornerstoneWADOImageLoader;
        if (!cornerstoneWADOImageLoader) { reject(new Error(tr('No se pudo inicializar cornerstoneWADOImageLoader.'))); return; }
        resolve(cornerstoneWADOImageLoader);
      }, { once: true });
      existing.addEventListener('error', () => reject(new Error(tr('No se pudo cargar el bundle DICOM del visor.'))), { once: true });
      return;
    }

    const script = document.createElement('script');
    script.src = wadoLoaderBundleUrl;
    script.async = true;
    script.dataset.cornerstoneWadoLoader = '1';
    script.onload = () => {
      cornerstoneWADOImageLoader = window.cornerstoneWADOImageLoader;
      if (!cornerstoneWADOImageLoader) { reject(new Error(tr('No se pudo inicializar cornerstoneWADOImageLoader.'))); return; }
      resolve(cornerstoneWADOImageLoader);
    };
    script.onerror = () => reject(new Error(tr('No se pudo cargar el bundle DICOM del visor.')));
    document.head.appendChild(script);
  });

  return wadoLoaderScriptPromise;
}

async function setupCornerstone() {
  if (cornerstoneReady) return;
  const [coreModule, parserModule] = await Promise.all([import('cornerstone-core'), import('dicom-parser')]);
  await loadWadoLoaderScript();
  cornerstone = coreModule.default ?? coreModule;
  dicomParser = parserModule.default ?? parserModule;
  cornerstoneWADOImageLoader.external.cornerstone = cornerstone;
  cornerstoneWADOImageLoader.external.dicomParser = dicomParser;
  cornerstoneReady = true;
}

async function setupZipSupport() {
  if (JSZip) return;
  const zipModule = await import('jszip');
  JSZip = zipModule.default ?? zipModule;
}

function hasDicomPreamble(bytes) {
  if (!bytes || bytes.length < 132) return false;
  return bytes[128] === 0x44 && bytes[129] === 0x49 && bytes[130] === 0x43 && bytes[131] === 0x4d;
}

function isDicomByParsing(bytes) {
  try { dicomParser.parseDicom(bytes); return true; } catch (_e) { return false; }
}

function isLikelyDicomName(name) {
  const lower = String(name || '').toLowerCase();
  return lower.endsWith('.dcm') || lower.endsWith('.dicom') || lower.endsWith('.ima');
}

function isLikelyZipStudy(contentType) {
  const lowerName = String(props.study?.description || '').toLowerCase();
  const lowerType = String(contentType || '').toLowerCase();
  return lowerName.endsWith('.zip') || lowerType.includes('zip');
}

function getSafeDicomFilename(entryName, index) {
  const original = String(entryName || '').trim();
  const filename = original.split('/').pop() || original.split('\\').pop() || '';
  const safeBase = filename || `dicom-${index + 1}.dcm`;
  const lower = safeBase.toLowerCase();
  if (lower.endsWith('.dcm') || lower.endsWith('.dicom') || lower.endsWith('.ima')) return safeBase;
  return `${safeBase}.dcm`;
}

async function loadLocalStudy() {
  await setupCornerstone();
  const localUrl = props.study?.file_url;
  if (!localUrl) throw new Error(tr('No se encontr\u00f3 URL del archivo DICOM local.'));

  const response = await axios.get(localUrl, { responseType: 'arraybuffer' });
  const contentType = response?.headers?.['content-type'];
  const bytes = response?.data;
  if (!bytes) throw new Error(tr('No se pudo descargar el archivo DICOM.'));

  imageIds.value = [];
  info.value = '';

  if (isLikelyZipStudy(contentType)) {
    await setupZipSupport();
    const zip = await JSZip.loadAsync(bytes);
    const entries = Object.values(zip.files).filter((entry) => !entry.dir);
    if (entries.length === 0) throw new Error(tr('El ZIP no contiene archivos para procesar.'));

    const likelyByName = entries.filter((entry) => isLikelyDicomName(entry.name));
    const fallbackBinary = entries.filter((entry) => !isLikelyDicomName(entry.name));
    const candidates = likelyByName.length > 0 ? [...likelyByName, ...fallbackBinary] : entries;
    const limited = candidates.slice(0, MAX_LOCAL_IMAGES);
    if (candidates.length > MAX_LOCAL_IMAGES) info.value = tr`Se cargaron ${MAX_LOCAL_IMAGES} im\u00e1genes para mantener rendimiento.`;

    let detectedDicomCount = 0;
    for (let i = 0; i < limited.length; i += 1) {
      const entry = limited[i];
      const fileBuffer = await entry.async('arraybuffer');
      const fileBytes = new Uint8Array(fileBuffer);
      const isPlausibleBinary = fileBytes.length >= MIN_BINARY_CANDIDATE_BYTES;
      const isDicom = isLikelyDicomName(entry.name) || hasDicomPreamble(fileBytes) || isDicomByParsing(fileBytes) || (likelyByName.length === 0 && isPlausibleBinary);
      if (!isDicom) continue;
      detectedDicomCount += 1;
      const dicomFile = new File([fileBuffer], getSafeDicomFilename(entry.name, i), { type: 'application/dicom' });
      const imageId = cornerstoneWADOImageLoader.wadouri.fileManager.add(dicomFile);
      imageIds.value.push(imageId);
    }
    if (detectedDicomCount > 0) info.value = tr`${detectedDicomCount} im\u00e1genes DICOM detectadas en el ZIP (${entries.length} archivos analizados).`;
  } else {
    const typed = new Uint8Array(bytes);
    if (!hasDicomPreamble(typed) && !isLikelyDicomName(props.study?.description) && !isDicomByParsing(typed)) throw new Error(tr('El archivo no parece ser un DICOM v\u00e1lido.'));
    const dicomFile = new File([typed], props.study?.description || 'image.dcm', { type: 'application/dicom' });
    const imageId = cornerstoneWADOImageLoader.wadouri.fileManager.add(dicomFile);
    imageIds.value = [imageId];
  }

  if (imageIds.value.length === 0) throw new Error(tr('No se encontraron im\u00e1genes DICOM dentro del archivo ZIP.'));
}

async function loadStudy() {
  loading.value = true;
  error.value = '';
  info.value = '';
  imageIds.value = [];
  currentImageIndex.value = 0;
  currentSeriesUid.value = '';

  try {
    if (isLocalStudy.value) {
      await loadLocalStudy();
    } else {
      if (!props.study?.study_instance_uid || !props.study?.patient_id) { error.value = tr('El estudio no tiene identificadores v\u00e1lidos para visor DICOM.'); return; }
      await setupCornerstone();
      const seriesResp = await axios.get(route('imaging.series', props.study.study_instance_uid), { params: { patient_id: props.study.patient_id } });
      const series = Array.isArray(seriesResp.data?.series) ? seriesResp.data.series : [];
      if (series.length === 0 || !series[0]?.series_instance_uid) throw new Error(tr('El estudio no contiene series disponibles.'));
      currentSeriesUid.value = series[0].series_instance_uid;
      const instancesResp = await axios.get(route('imaging.instances', { studyUid: props.study.study_instance_uid, seriesUid: currentSeriesUid.value }), { params: { patient_id: props.study.patient_id } });
      const instances = Array.isArray(instancesResp.data?.instances) ? instancesResp.data.instances : [];
      if (instances.length === 0) throw new Error(tr('No se encontraron instancias DICOM para esta serie.'));
      imageIds.value = instances.map((instance) => instance?.sop_instance_uid).filter(Boolean).map((sopUid) => `wadouri:${route('imaging.proxy-dicom', { study_uid: props.study.study_instance_uid, series_uid: currentSeriesUid.value, instance_uid: sopUid, patient_id: props.study.patient_id })}`);
    }
    loading.value = false;
    await nextTick();
    await ensureViewportEnabled();
    await renderFirstAvailableImage();
  } catch (err) {
    error.value = err?.response?.data?.error || err?.message || tr('No se pudo cargar el estudio DICOM.');
  } finally {
    loading.value = false;
  }
}

async function ensureViewportEnabled() {
  if (!viewportEl.value || initialized.value) return;
  cornerstone.enable(viewportEl.value);
  initialized.value = true;
}

async function renderCurrentImage() {
  if (!viewportEl.value || imageIds.value.length === 0) return;
  const imageId = imageIds.value[currentImageIndex.value];
  const image = await cornerstone.loadAndCacheImage(imageId);
  cornerstone.displayImage(viewportEl.value, image);
}

async function renderFirstAvailableImage() {
  let lastError = null;
  for (let i = 0; i < imageIds.value.length; i += 1) {
    try {
      const image = await cornerstone.loadAndCacheImage(imageIds.value[i]);
      currentImageIndex.value = i;
      cornerstone.displayImage(viewportEl.value, image);
      return;
    } catch (err) { lastError = err; }
  }
  throw new Error(tr`No se pudo decodificar ninguna imagen DICOM del estudio.${lastError?.message ? tr` Detalle: ${lastError.message}` : ''}`);
}

function nextImage() { if (currentImageIndex.value >= imageIds.value.length - 1) return; currentImageIndex.value += 1; renderCurrentImage().catch(() => {}); }
function prevImage() { if (currentImageIndex.value <= 0) return; currentImageIndex.value -= 1; renderCurrentImage().catch(() => {}); }
function closeViewer() { emit('update:visible', false); }

function cleanupViewport() {
  if (viewportEl.value && initialized.value && cornerstone) cornerstone.disable(viewportEl.value);
  if (cornerstoneWADOImageLoader?.wadouri?.fileManager?.purge) cornerstoneWADOImageLoader.wadouri.fileManager.purge();
  initialized.value = false;
  imageIds.value = [];
  currentImageIndex.value = 0;
  info.value = '';
}

watch(() => props.visible, (visible) => { if (visible) loadStudy().catch(() => {}); else cleanupViewport(); }, { immediate: true });
watch(() => props.study?.study_instance_uid, () => { if (props.visible) loadStudy().catch(() => {}); });
onUnmounted(() => { cleanupViewport(); });
</script>

<template>
  <Teleport to="body">
    <div v-if="visible" style="position: fixed; inset: 0; z-index: 9999; background: rgba(0,0,0,0.95); display: flex; flex-direction: column;">
      <div style="display: flex; align-items: center; justify-content: space-between; padding: 12px 16px; border-bottom: 1px solid rgba(255,255,255,0.1);">
        <div style="color: white;">
          <div style="font-weight: 600;">{{ study.description || 'Visor DICOM' }}</div>
          <div style="font-size: 12px; color: rgba(255,255,255,0.7);">UID: {{ study.study_instance_uid }}</div>
        </div>
        <v-btn icon="mdi-close" variant="text" color="white" @click="closeViewer" />
      </div>

      <div style="display: flex; align-items: center; justify-content: center; gap: 8px; padding: 8px 16px; border-bottom: 1px solid rgba(255,255,255,0.1);">
        <v-btn icon="mdi-chevron-left" variant="text" color="white" size="small" :disabled="currentImageIndex === 0" @click="prevImage" />
        <span style="color: white; font-size: 14px;">{{ totalImages ? (currentImageIndex + 1) : 0 }} / {{ totalImages || 0 }}</span>
        <v-btn icon="mdi-chevron-right" variant="text" color="white" size="small" :disabled="currentImageIndex >= totalImages - 1" @click="nextImage" />
      </div>

      <div v-if="info" style="padding: 8px 16px; font-size: 12px; color: #fcd34d; border-bottom: 1px solid rgba(255,255,255,0.1);">
        {{ info }}
      </div>

      <div style="flex: 1; display: flex; align-items: center; justify-content: center; padding: 16px;">
        <div v-if="loading" style="color: rgba(255,255,255,0.8);">Cargando visor DICOM...</div>
        <div v-else-if="error" style="color: #fca5a5;">{{ error }}</div>
        <div v-else ref="viewportEl" style="width: 100%; height: 100%; border-radius: 8px; background: black; border: 1px solid rgba(255,255,255,0.1);"></div>
      </div>
    </div>
  </Teleport>
</template>

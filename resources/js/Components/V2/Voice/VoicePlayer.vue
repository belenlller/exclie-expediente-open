<script setup lang="ts">
import { ref, computed, onUnmounted } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

interface Props {
  maxDurationSeconds?: number;
}

const props = withDefaults(defineProps<Props>(), {
  maxDurationSeconds: 600,
});

const emit = defineEmits<{
  (e: 'recording-complete', audioBlob: Blob): void;
  (e: 'recording-started'): void;
  (e: 'recording-stopped'): void;
}>();

const isRecording = ref(false);
const isPaused = ref(false);
const elapsedSeconds = ref(0);
const audioBlob = ref<Blob | null>(null);
const audioUrl = ref<string | null>(null);

const mediaRecorder = ref<MediaRecorder | null>(null);
const audioChunks = ref<Blob[]>([]);
const timerInterval = ref<number | null>(null);
const audioStream = ref<MediaStream | null>(null);

const progress = computed(() => (elapsedSeconds.value / props.maxDurationSeconds) * 100);

const elapsedFormatted = computed(() => {
  const min = Math.floor(elapsedSeconds.value / 60);
  const sec = elapsedSeconds.value % 60;
  return `${min}:${sec.toString().padStart(2, '0')}`;
});

const maxFormatted = computed(() => {
  const min = Math.floor(props.maxDurationSeconds / 60);
  return `${min}:00`;
});

async function startRecording() {
  try {
    audioStream.value = await navigator.mediaDevices.getUserMedia({ audio: true });
    mediaRecorder.value = new MediaRecorder(audioStream.value, {
      mimeType: 'audio/webm;codecs=opus',
    });

    audioChunks.value = [];

    mediaRecorder.value.ondataavailable = (event) => {
      if (event.data.size > 0) {
        audioChunks.value.push(event.data);
      }
    };

    mediaRecorder.value.onstop = () => {
      audioBlob.value = new Blob(audioChunks.value, { type: 'audio/webm' });
      audioUrl.value = URL.createObjectURL(audioBlob.value);
      emit('recording-complete', audioBlob.value);
    };

    mediaRecorder.value.start();
    isRecording.value = true;
    elapsedSeconds.value = 0;
    emit('recording-started');

    timerInterval.value = window.setInterval(() => {
      if (!isPaused.value) {
        elapsedSeconds.value++;
        if (elapsedSeconds.value >= props.maxDurationSeconds) {
          stopRecording();
        }
      }
    }, 1000);
  } catch (error) {
    console.error('Error starting recording:', error);
    alert(tr('No se pudo iniciar la grabación. Revisa los permisos del micrófono.'));
  }
}

function pauseRecording() {
  if (mediaRecorder.value?.state === 'recording') {
    mediaRecorder.value.pause();
    isPaused.value = true;
  }
}

function resumeRecording() {
  if (mediaRecorder.value?.state === 'paused') {
    mediaRecorder.value.resume();
    isPaused.value = false;
  }
}

function stopRecording() {
  if (mediaRecorder.value && mediaRecorder.value.state !== 'inactive') {
    mediaRecorder.value.stop();
  }
  if (audioStream.value) {
    audioStream.value.getTracks().forEach((track) => track.stop());
  }
  if (timerInterval.value) {
    clearInterval(timerInterval.value);
    timerInterval.value = null;
  }
  isRecording.value = false;
  isPaused.value = false;
  emit('recording-stopped');
}

function reset() {
  audioBlob.value = null;
  if (audioUrl.value) {
    URL.revokeObjectURL(audioUrl.value);
    audioUrl.value = null;
  }
  elapsedSeconds.value = 0;
}

onUnmounted(() => {
  if (timerInterval.value) clearInterval(timerInterval.value);
  if (audioStream.value) {
    audioStream.value.getTracks().forEach((track) => track.stop());
  }
  if (audioUrl.value) URL.revokeObjectURL(audioUrl.value);
});

defineExpose({ reset });
</script>

<template>
  <v-card class="voice-player" elevation="2">
    <v-card-text class="pa-4">
      <div v-if="isRecording && !isPaused" class="wave-animation mb-3">
        <div v-for="i in 5" :key="i" class="wave-bar"></div>
      </div>

      <div class="d-flex align-center mb-2">
        <span class="text-h6 font-weight-bold text-primary">{{ elapsedFormatted }}</span>
        <span class="text-caption ml-2 text-medium-emphasis">/ {{ maxFormatted }}</span>
      </div>

      <v-progress-linear
        :model-value="progress"
        color="error"
        height="6"
        rounded
        class="mb-3"
      />

      <div class="d-flex align-center justify-space-between">
        <div class="d-flex align-center">
          <v-btn
            v-if="!isRecording && !audioBlob"
            color="error"
            size="large"
            icon="mdi-record-circle"
            @click="startRecording"
          />
          <v-btn
            v-if="isRecording && !isPaused"
            color="warning"
            size="large"
            icon="mdi-pause"
            @click="pauseRecording"
          />
          <v-btn
            v-if="isRecording && isPaused"
            color="success"
            size="large"
            icon="mdi-play"
            @click="resumeRecording"
          />
          <v-btn
            v-if="isRecording"
            color="grey"
            size="large"
            icon="mdi-stop"
            class="ml-2"
            @click="stopRecording"
          />
        </div>

        <audio
          v-if="audioBlob && audioUrl"
          :src="audioUrl"
          controls
          class="ml-4"
          style="max-width: 250px;"
        />
      </div>

      <v-chip v-if="isRecording" :color="isPaused ? 'warning' : 'error'" size="small" class="mt-3">
        <v-icon start>mdi-microphone</v-icon>
        {{ isPaused ? 'Pausado' : 'Grabando' }}
      </v-chip>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.wave-animation {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  height: 40px;
}

.wave-bar {
  width: 4px;
  background: rgb(var(--v-theme-primary));
  border-radius: 2px;
  animation: wave 1.2s ease-in-out infinite;
}

.wave-bar:nth-child(1) { animation-delay: 0.0s; height: 40%; }
.wave-bar:nth-child(2) { animation-delay: 0.1s; height: 60%; }
.wave-bar:nth-child(3) { animation-delay: 0.2s; height: 80%; }
.wave-bar:nth-child(4) { animation-delay: 0.3s; height: 60%; }
.wave-bar:nth-child(5) { animation-delay: 0.4s; height: 40%; }

@keyframes wave {
  0%, 100% { transform: scaleY(0.4); }
  50% { transform: scaleY(1); }
}
</style>

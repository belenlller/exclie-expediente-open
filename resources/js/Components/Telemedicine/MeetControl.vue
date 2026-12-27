<script setup>
import { ref, onMounted, computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
  appointmentId: {
    type: [Number, String],
    default: null
  },
  consultationId: {
    type: [Number, String],
    default: null
  },
  existingLink: {
    type: String,
    default: null
  },
  existingEventId: {
    type: String,
    default: null
  },
  isTelemedicine: {
    type: Boolean,
    default: false
  },
  canDelete: {
    type: Boolean,
    default: true
  }
});

const emit = defineEmits(['meet-created', 'meet-deleted', 'error']);

const page = usePage();

const isConnected = ref(false);
const isChecking = ref(true);
const isCreating = ref(false);
const isDeleting = ref(false);
const meetLink = ref(props.existingLink);
const eventId = ref(props.existingEventId);
const error = ref(null);
const copied = ref(false);

const hasMeet = computed(() => !!meetLink.value);
const entityType = computed(() => props.appointmentId ? 'appointments' : 'consultations');
const entityId = computed(() => props.appointmentId || props.consultationId);

const checkConnection = async () => {
  isChecking.value = true;
  error.value = null;
  try {
    const response = await axios.get(route('telemedicine.connection-status'));
    isConnected.value = response.data.connected;
  } catch (err) {
    console.error('Error checking Google connection:', err);
    isConnected.value = false;
  } finally {
    isChecking.value = false;
  }
};

const createMeet = async () => {
  if (!isConnected.value) {
    error.value = tr('Debes conectar tu cuenta de Google Calendar primero');
    emit('error', error.value);
    return;
  }
  isCreating.value = true;
  error.value = null;
  try {
    const response = await axios.post(
      route(`telemedicine.${entityType.value}.create-meet`, entityId.value)
    );
    if (response.data.success) {
      meetLink.value = response.data.data.meet_link;
      eventId.value = response.data.data.event_id;
      emit('meet-created', response.data.data);
    } else {
      error.value = response.data.message || tr('Error al crear la videollamada');
      emit('error', error.value);
    }
  } catch (err) {
    console.error('Error creating meet:', err);
    error.value = err.response?.data?.message || tr('Error al crear la videollamada');
    if (err.response?.data?.action_required === 'connect_google') {
      isConnected.value = false;
    }
    emit('error', error.value);
  } finally {
    isCreating.value = false;
  }
};

const deleteMeet = async () => {
  if (!confirm(tr('¿Estás seguro de eliminar esta videollamada? Se eliminará también de Google Calendar.'))) {
    return;
  }
  isDeleting.value = true;
  error.value = null;
  try {
    const response = await axios.delete(
      route(`telemedicine.${entityType.value}.delete-meet`, entityId.value)
    );
    if (response.data.success) {
      meetLink.value = null;
      eventId.value = null;
      emit('meet-deleted');
    } else {
      error.value = response.data.message || tr('Error al eliminar la videollamada');
      emit('error', error.value);
    }
  } catch (err) {
    console.error('Error deleting meet:', err);
    error.value = err.response?.data?.message || tr('Error al eliminar la videollamada');
    emit('error', error.value);
  } finally {
    isDeleting.value = false;
  }
};

const copyLink = async () => {
  if (!meetLink.value) return;
  try {
    await navigator.clipboard.writeText(meetLink.value);
    copied.value = true;
    setTimeout(() => copied.value = false, 2000);
  } catch (err) {
    console.error('Error copying link:', err);
  }
};

const joinMeet = () => {
  if (meetLink.value) {
    window.open(meetLink.value, '_blank', 'noopener,noreferrer');
  }
};

onMounted(() => {
  checkConnection();
});
</script>

<template>
  <v-card variant="outlined" rounded="lg" class="pa-4">
    <!-- Header -->
    <div class="d-flex align-center ga-2 mb-3">
      <v-icon size="20" color="primary">mdi-video</v-icon>
      <span class="text-subtitle-2 font-weight-medium">Videollamada (Google Meet)</span>
    </div>

    <!-- Loading -->
    <div v-if="isChecking" class="d-flex align-center ga-2 text-medium-emphasis">
      <v-progress-circular indeterminate size="16" width="2" color="primary" />
      <span class="text-body-2">Verificando conexión...</span>
    </div>

    <!-- No conectado a Google -->
    <v-alert
      v-else-if="!isConnected"
      type="warning"
      variant="tonal"
      density="compact"
      rounded="lg"
    >
      <div>
        <p class="text-body-2 font-weight-medium">Google Calendar no conectado</p>
        <p class="text-body-2 mt-1">
          Debes conectar tu cuenta de Google Calendar para generar videollamadas.
        </p>
        <v-btn
          :href="route('v2.profile.edit')"
          size="small"
          variant="text"
          color="primary"
          class="mt-2 px-0"
          append-icon="mdi-open-in-new"
        >
          Conectar Google Calendar
        </v-btn>
      </div>
    </v-alert>

    <!-- Conectado pero sin link -->
    <div v-else-if="!hasMeet" class="text-center py-2">
      <p class="text-body-2 text-medium-emphasis mb-3">
        Genera un enlace de Google Meet para esta consulta.
      </p>
      <v-btn
        color="primary"
        variant="flat"
        :loading="isCreating"
        prepend-icon="mdi-video-plus"
        @click="createMeet"
      >
        Generar Videollamada
      </v-btn>
    </div>

    <!-- Con link existente -->
    <div v-else>
      <label class="text-body-2 font-weight-medium d-block mb-1">Enlace de Google Meet</label>
      <div class="d-flex ga-2 mb-3">
        <v-text-field
          :model-value="meetLink"
          readonly
          variant="outlined"
          density="compact"
          hide-details
          bg-color="grey-lighten-4"
        />
        <v-btn
          variant="tonal"
          :color="copied ? 'success' : 'default'"
          density="comfortable"
          :icon="copied ? 'mdi-check-circle' : 'mdi-link'"
          @click="copyLink"
        />
      </div>
      <p v-if="copied" class="text-caption text-success mb-2">
        Enlace copiado al portapapeles
      </p>
      <div class="d-flex ga-2">
        <v-btn
          color="success"
          variant="flat"
          prepend-icon="mdi-open-in-new"
          class="flex-grow-1"
          @click="joinMeet"
        >
          Unirse
        </v-btn>
        <v-btn
          v-if="canDelete"
          variant="tonal"
          color="error"
          :loading="isDeleting"
          icon="mdi-delete"
          @click="deleteMeet"
        />
      </div>
    </div>

    <!-- Error -->
    <v-alert
      v-if="error"
      type="error"
      variant="tonal"
      density="compact"
      rounded="lg"
      class="mt-3"
    >
      {{ error }}
    </v-alert>
  </v-card>
</template>

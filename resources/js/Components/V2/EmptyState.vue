<template>
  <div class="d-flex flex-column align-center justify-center py-8">
    <v-icon size="64" color="grey-lighten-1">{{ icon }}</v-icon>

    <p class="text-subtitle-1 text-grey-darken-2 mt-4">{{ title }}</p>

    <p v-if="subtitle" class="text-body-2 text-grey mt-1">{{ subtitle }}</p>

    <v-btn
      v-if="actionText"
      :color="actionColor"
      :prepend-icon="actionIcon"
      class="mt-4"
      @click="$emit('action')"
    >
      {{ actionText }}
    </v-btn>
  </div>
</template>

<script setup>
defineProps({
  icon: {
    type: String,
    default: 'mdi-folder-open-outline',
  },
  title: {
    type: String,
    required: true,
  },
  subtitle: {
    type: String,
    default: null,
  },
  actionText: {
    type: String,
    default: null,
  },
  actionIcon: {
    type: String,
    default: null,
  },
  actionColor: {
    type: String,
    default: 'primary',
  },
})

defineEmits(['action'])
</script>

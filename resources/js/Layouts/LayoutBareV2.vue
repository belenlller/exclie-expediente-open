<script setup>
import { useTheme } from 'vuetify'
import { computed, onMounted } from 'vue'
import { usePage } from '@inertiajs/vue3'

const theme = useTheme()
const page = usePage()
const isDark = computed(() => theme.global.current.value.dark)

onMounted(() => {
  // Honor user theme preference if set.
  const stored = page.props.auth?.user?.theme_preference
  if (stored === 'dark') theme.global.name.value = 'dark'
  else if (stored === 'light') theme.global.name.value = 'light'
})
</script>

<template>
  <v-app>
    <v-main>
      <div class="bare-shell">
        <header class="bare-header">
          <div class="d-flex align-center ga-3">
            <v-avatar color="primary" size="36">
              <span class="text-h6 font-weight-bold">E</span>
            </v-avatar>
            <div>
              <div class="text-subtitle-1 font-weight-bold">Exclie</div>
              <div class="text-caption text-medium-emphasis">Proceso en segundo plano</div>
            </div>
          </div>
        </header>
        <div class="bare-body">
          <slot />
        </div>
      </div>
    </v-main>
  </v-app>
</template>

<style scoped>
.bare-shell {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  align-items: stretch;
}
.bare-header {
  padding: 16px 24px;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.bare-body {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 32px 16px;
}
</style>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { usePage, router } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import axios from 'axios';

// Novedades del personal (config/novedades.php). Se abre sola una vez por publicación
// y se reabre desde el menú de usuario con el evento 'exclie:abrir-novedades'.
const page = usePage();
const { smAndDown } = useDisplay();

const novedades = computed(() => page.props.novedades);
const diapositivas = computed(() => novedades.value?.diapositivas ?? []);
const abierto = ref(false);
const paso = ref(0);
const esUltima = computed(() => paso.value >= diapositivas.value.length - 1);
let marcada = false;

const abrir = () => {
  if (!diapositivas.value.length) return;
  paso.value = 0;
  abierto.value = true;
};

const marcarVista = () => {
  if (marcada || !novedades.value?.pendiente) return;
  marcada = true;
  axios.post(route('v2.novedades.vista', novedades.value.clave)).catch(() => { marcada = false; });
};

const cerrar = () => {
  abierto.value = false;
};

const irAccion = (url) => {
  cerrar();
  router.visit(url);
};

watch(abierto, (v) => { if (!v) marcarVista(); });

onMounted(() => {
  window.addEventListener('exclie:abrir-novedades', abrir);
  if (novedades.value?.pendiente) abrir();
});
onBeforeUnmount(() => window.removeEventListener('exclie:abrir-novedades', abrir));
</script>

<template>
  <v-dialog
    v-model="abierto"
    :max-width="640"
    :fullscreen="smAndDown"
    transition="dialog-bottom-transition"
    scrollable
  >
    <v-card v-if="novedades" rounded="xl" class="novedades-card" data-test="novedades-dialog">
      <div class="d-flex align-center px-6 pt-5">
        <div>
          <div class="text-overline text-primary novedades-eyebrow">Novedades</div>
          <div class="text-h6 font-weight-bold">{{ novedades.titulo }}</div>
        </div>
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" aria-label="Cerrar" @click="cerrar" />
      </div>

      <v-card-text class="px-6 pt-4 pb-2">
        <v-window v-model="paso" :touch="true">
          <v-window-item v-for="(d, i) in diapositivas" :key="i" :value="i">
            <div class="d-flex flex-column ga-4 py-2">
              <v-avatar color="primary-container" size="64" rounded="lg">
                <v-icon :icon="d.icono" size="34" color="on-primary-container" />
              </v-avatar>
              <div class="text-h5 font-weight-bold">{{ d.titulo }}</div>
              <div class="text-body-1 text-medium-emphasis">{{ d.texto }}</div>
              <v-list v-if="d.puntos?.length" density="comfortable" class="bg-transparent pa-0">
                <v-list-item v-for="(p, j) in d.puntos" :key="j" class="px-0" min-height="0">
                  <template #prepend>
                    <v-icon icon="mdi-check-circle" color="primary" size="20" class="me-3" />
                  </template>
                  <div class="text-body-1 py-1">{{ p }}</div>
                </v-list-item>
              </v-list>
              <div v-if="d.accion">
                <v-btn color="primary" variant="tonal" prepend-icon="mdi-arrow-right" @click="irAccion(d.accion.url)">
                  {{ d.accion.texto }}
                </v-btn>
              </div>
            </div>
          </v-window-item>
        </v-window>
      </v-card-text>

      <v-card-actions class="px-6 pb-5 pt-2">
        <div class="d-flex ga-2" role="tablist" aria-label="Diapositivas">
          <button
            v-for="(d, i) in diapositivas"
            :key="i"
            type="button"
            class="novedades-dot"
            :class="{ 'novedades-dot--on': i === paso }"
            :aria-label="`Ir a ${i + 1}`"
            :aria-selected="i === paso"
            role="tab"
            @click="paso = i"
          />
        </div>
        <v-spacer />
        <v-btn v-if="paso > 0" variant="text" @click="paso--">Anterior</v-btn>
        <v-btn v-if="!esUltima" color="primary" variant="flat" @click="paso++">Siguiente</v-btn>
        <v-btn v-else color="primary" variant="flat" data-test="novedades-entendido" @click="cerrar">Entendido</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.novedades-eyebrow {
  letter-spacing: 0.12em;
  line-height: 1.4;
}
.novedades-dot {
  width: 8px;
  height: 8px;
  border-radius: 999px;
  border: 0;
  padding: 0;
  cursor: pointer;
  background: rgba(var(--v-theme-on-surface), 0.24);
  transition: width 200ms ease, background-color 200ms ease;
}
.novedades-dot--on {
  width: 24px;
  background: rgb(var(--v-theme-primary));
}
</style>

<script setup>
// Registro de vulneraciones de seguridad (LFPDPPP art. 19). Solo Super Admin.
import { ref, computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import IncidentForm from '@/Components/V2/Privacy/IncidentForm.vue'
import { STATUS_COLOR, SIGNIFICANCE_COLOR, fmtDate } from '@/Components/V2/Privacy/incidentes'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  incidents: { type: Array, default: () => [] },
  options: { type: Object, required: true },
})

const tab = ref('open')
const open = computed(() => props.incidents.filter(i => i.status !== 'closed'))
const closed = computed(() => props.incidents.filter(i => i.status === 'closed'))
const list = computed(() => tab.value === 'open' ? open.value : closed.value)

const dialog = ref(false)
const blank = () => ({
  title: '', type: null, detected_at: props.options.now_local, occurred_at: null, description: '',
  data_categories: [], establishments: [], affected_staff_count: null, counts_are_estimates: true,
  containment_measures: '', holder_summary: '', holder_recommendations: '', post_review: '',
})
const form = useForm(blank())
function openCreate() {
  form.defaults(blank())
  form.reset()
  form.clearErrors()
  dialog.value = true
}
function submit() {
  form.post(route('c26.incidents.store'), { preserveScroll: true, onSuccess: () => { dialog.value = false } })
}

const firstSteps = [
  tr('Contén: corta el acceso, cambia contraseñas o llaves, aísla el equipo. No borres nada.'),
  tr('Preserva la evidencia: registros, capturas y la hora de cada cosa.'),
  tr('Mide el alcance: qué datos, de cuántas personas y de qué establecimientos.'),
  tr('Registra aquí la vulneración y anota en la bitácora cada paso.'),
  tr('Decide si afecta de forma significativa; si sí, avisa de inmediato a los titulares.'),
]
</script>

<template>
  <Head title="Vulneraciones" />

  <v-container class="py-4 py-md-8" style="max-width: 1000px">
    <div class="d-flex flex-wrap align-center ga-3 mb-1">
      <h1 class="text-h5 font-weight-bold flex-grow-1">Vulneraciones de seguridad</h1>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openCreate">Registrar vulneración</v-btn>
    </div>
    <p class="text-body-2 text-medium-emphasis mb-4">
      Registro interno de Exclie. Si una vulneración afecta de forma significativa los derechos patrimoniales o morales
      de las personas, la ley pide informárselo de forma inmediata (artículo 19 de la Ley Federal de Protección de Datos
      Personales en Posesión de los Particulares). Aquí se registra, se decide y se preparan los avisos; el envío lo hace
      una persona. Solo Super Admin ve esta página.
    </p>

    <v-card rounded="lg" variant="flat" class="border mb-4">
      <v-card-text>
        <p class="text-subtitle-2 mb-2">Primeras 24 horas</p>
        <ol class="text-body-2 pl-5">
          <li v-for="s in firstSteps" :key="s" class="mb-1">{{ s }}</li>
        </ol>
        <p class="text-caption text-medium-emphasis mt-2 mb-0">
          El procedimiento completo y su lista de verificación los define cada instalación con su asesor legal.
        </p>
      </v-card-text>
    </v-card>

    <v-tabs v-model="tab" color="primary" class="mb-2">
      <v-tab value="open">En curso ({{ open.length }})</v-tab>
      <v-tab value="closed">Cerradas ({{ closed.length }})</v-tab>
    </v-tabs>

    <v-card rounded="lg" variant="flat" class="border">
      <EmptyState v-if="!list.length" icon="mdi-shield-check-outline"
        :title="tab === 'open' ? 'Sin vulneraciones en curso' : 'Sin vulneraciones cerradas'" />
      <v-list v-else lines="two" bg-color="transparent">
        <template v-for="(i, n) in list" :key="i.uuid">
          <v-divider v-if="n" />
          <Link :href="route('c26.incidents.show', i.uuid)" class="text-decoration-none" style="color: inherit">
            <v-list-item>
              <v-list-item-title class="d-flex flex-wrap align-center ga-2">
                <span class="font-weight-bold">{{ i.folio }}</span>
                <span class="text-wrap">{{ i.title }}</span>
                <v-chip size="x-small" :color="STATUS_COLOR[i.status]" variant="tonal">{{ i.status_label }}</v-chip>
                <v-chip size="x-small" :color="SIGNIFICANCE_COLOR[i.significance]" variant="outlined">{{ i.significance_label }}</v-chip>
                <v-chip v-if="i.notices_pending" size="x-small" color="warning" variant="tonal">
                  {{ i.notices_pending }} {{ i.notices_pending === 1 ? 'aviso por enviar' : 'avisos por enviar' }}
                </v-chip>
              </v-list-item-title>
              <v-list-item-subtitle class="text-wrap">
                {{ i.type_label }} · detectada {{ fmtDate(i.detected_at) }}
                <template v-if="i.affected_patients_total !== null">
                  · {{ i.counts_are_estimates ? 'aprox. ' : '' }}{{ i.affected_patients_total.toLocaleString('es-MX') }} pacientes
                </template>
                <template v-if="i.establishments_count"> · {{ i.establishments_count }} {{ i.establishments_count === 1 ? 'establecimiento' : 'establecimientos' }}</template>
              </v-list-item-subtitle>
            </v-list-item>
          </Link>
        </template>
      </v-list>
    </v-card>

    <v-dialog v-model="dialog" max-width="720" scrollable :fullscreen="$vuetify.display.xs">
      <v-card rounded="lg">
        <v-card-title class="text-h6">Registrar vulneración</v-card-title>
        <v-card-text>
          <IncidentForm :form="form" :options="options" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="dialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="form.processing" @click="submit">Registrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-container>
</template>

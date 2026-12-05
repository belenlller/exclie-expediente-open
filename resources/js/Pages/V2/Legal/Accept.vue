<script setup>
import { Head, useForm, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import AvisoSimplificado from '@/Components/V2/Privacy/AvisoSimplificado.vue'

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  documents: { type: Array, required: true },
  first_time: { type: Boolean, default: false },
  simplified_html: { type: String, required: true },
})

const form = useForm({ documents: props.documents.map(d => d.id), accept: false })

function submit() {
  form.post(route('c26.legal.accept.store'))
}
</script>

<template>
  <Head title="Aviso de privacidad" />

  <v-container class="py-6 py-md-10" style="max-width: 680px">
    <div class="d-flex align-center ga-3 mb-4">
      <v-avatar color="primary-container" size="48">
        <v-icon icon="mdi-shield-account-outline" color="on-primary-container" />
      </v-avatar>
      <div>
        <h1 class="text-h5 font-weight-bold">{{ first_time ? 'Antes de empezar' : 'Actualizamos nuestro aviso de privacidad' }}</h1>
        <p class="text-body-2 text-medium-emphasis mb-0">
          {{ first_time
            ? 'Revisa cómo se cuidan tus datos de salud en tu portal.'
            : 'Hay una versión nueva. Revísala para seguir usando tu portal.' }}
        </p>
      </div>
    </div>

    <AvisoSimplificado :html="simplified_html" expanded class="mb-4" />

    <v-card rounded="lg" variant="flat" class="border mb-4">
      <v-list lines="two" bg-color="transparent">
        <v-list-item v-for="d in documents" :key="d.id" :href="d.url" target="_blank" rel="noopener">
          <template #prepend><v-icon icon="mdi-file-document-outline" color="primary" /></template>
          <v-list-item-title class="font-weight-medium">{{ d.title }}</v-list-item-title>
          <v-list-item-subtitle>Versión {{ d.version }} · leer completo</v-list-item-subtitle>
          <template #append><v-icon icon="mdi-open-in-new" size="18" /></template>
        </v-list-item>
      </v-list>
    </v-card>

    <v-checkbox v-model="form.accept" color="primary" hide-details="auto" :error-messages="form.errors.accept">
      <template #label>
        <span class="text-body-2">He leído y acepto el aviso de privacidad y las condiciones del servicio.</span>
      </template>
    </v-checkbox>
    <p class="text-caption text-medium-emphasis mt-1 mb-4">
      Guardamos la fecha y la versión que aceptas. Tus consentimientos (datos de salud, inteligencia artificial,
      telemedicina y compartir con otros médicos) los decides tú en <strong>Mi privacidad</strong> y puedes cambiarlos cuando quieras.
    </p>

    <v-btn color="primary" size="large" block rounded="lg" :loading="form.processing" :disabled="!form.accept" @click="submit">
      Aceptar y continuar
    </v-btn>
    <v-btn variant="text" block class="mt-2" @click="router.post(route('logout'))">
      Salir sin aceptar
    </v-btn>
  </v-container>
</template>

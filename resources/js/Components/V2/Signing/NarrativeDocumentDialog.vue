<script setup>
/**
 * Redactar y firmar con e.firma un informe médico, una referencia/contrarreferencia o una constancia desde la consulta.
 * El texto lo escribe el médico; lo firmado queda inmutable (si hay un error se cancela y se emite otro).
 */
import { computed, reactive, ref, watch } from 'vue'
import SignDocumentButton from './SignDocumentButton.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  consultationId: { type: [Number, String], required: true },
  type: { type: String, required: true }, // informe | referencia | constancia
  defaults: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['update:modelValue', 'issued'])

const CONFIG = {
  informe: { title: tr('Informe médico'), result: tr('Informe firmado') },
  referencia: { title: tr('Referencia / contrarreferencia'), result: tr('Referencia firmada') },
  constancia: { title: tr('Constancia médica'), result: tr('Constancia firmada') },
}
const config = computed(() => CONFIG[props.type])

const blank = () => ({
  titulo: '', destinatario: '', cuerpo: '', diagnostico: '',
  modalidad: 'referencia', establecimiento_envia: '', establecimiento_destino: '', servicio_destino: '', motivo: '',
  resumen_clinico: '', impresion_diagnostica: '', terapeutica_empleada: '',
  reposo_desde: '', reposo_hasta: '',
})
const form = reactive(blank())
const errors = ref({})

watch(() => props.modelValue, (open) => {
  if (open) {
    Object.assign(form, blank(), props.defaults)
    errors.value = {}
  }
})

const FIELDS = {
  informe: ['titulo', 'destinatario', 'cuerpo', 'diagnostico'],
  referencia: ['modalidad', 'establecimiento_envia', 'establecimiento_destino', 'servicio_destino', 'motivo', 'resumen_clinico', 'impresion_diagnostica', 'terapeutica_empleada'],
  constancia: ['destinatario', 'cuerpo', 'reposo_desde', 'reposo_hasta'],
}
const payload = () => Object.fromEntries(FIELDS[props.type].map((k) => [k, form[k] || null]))

const canSign = computed(() => {
  if (props.type === 'referencia') return form.establecimiento_destino && form.motivo && form.resumen_clinico
  return form.cuerpo.trim().length >= 10
})

function close() {
  emit('update:modelValue', false)
}

function onIssued(docs) {
  emit('issued', docs)
  close()
}

const err = (k) => errors.value[k]?.[0]
</script>

<template>
  <v-dialog :model-value="modelValue" max-width="720" scrollable @update:model-value="emit('update:modelValue', $event)">
    <v-card rounded="lg">
      <v-card-title class="d-flex align-center ga-2">
        <v-icon color="primary">mdi-file-sign</v-icon>
        <span class="text-h6">{{ config.title }}</span>
      </v-card-title>
      <v-card-subtitle class="text-wrap">
        Se firma con tu e.firma y lleva código QR para verificarlo. Una vez firmado no se edita: si hay un error se cancela y se emite otro.
      </v-card-subtitle>
      <v-card-text class="pt-4">
        <template v-if="type === 'informe'">
          <v-text-field v-model="form.titulo" label="Título (opcional)" placeholder="Informe médico" variant="outlined" density="comfortable" :error-messages="err('titulo')" />
          <v-text-field v-model="form.destinatario" label="Dirigido a (opcional)" placeholder="A quien corresponda" variant="outlined" density="comfortable" :error-messages="err('destinatario')" />
          <v-textarea v-model="form.cuerpo" label="Texto del informe" variant="outlined" rows="8" auto-grow counter :error-messages="err('cuerpo')" />
          <v-textarea v-model="form.diagnostico" label="Diagnóstico (opcional)" variant="outlined" rows="2" auto-grow :error-messages="err('diagnostico')" />
        </template>

        <template v-else-if="type === 'referencia'">
          <v-btn-toggle v-model="form.modalidad" mandatory color="primary" variant="outlined" density="comfortable" class="mb-4" v-contexto:envio>
            <v-btn value="referencia">Referencia</v-btn>
            <v-btn value="contrarreferencia">Contrarreferencia</v-btn>
          </v-btn-toggle>
          <v-row dense>
            <v-col cols="12" md="6">
              <v-text-field v-model="form.establecimiento_envia" label="Establecimiento que envía (opcional)" hint="Si lo dejas vacío se usa tu consultorio" persistent-hint variant="outlined" density="comfortable" :error-messages="err('establecimiento_envia')" />
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field v-model="form.establecimiento_destino" label="Establecimiento que recibe" variant="outlined" density="comfortable" :error-messages="err('establecimiento_destino')" />
            </v-col>
          </v-row>
          <v-text-field v-model="form.servicio_destino" label="Servicio o especialidad (opcional)" variant="outlined" density="comfortable" class="mt-2" :error-messages="err('servicio_destino')" />
          <v-textarea v-model="form.motivo" label="Motivo de envío" variant="outlined" rows="2" auto-grow :error-messages="err('motivo')" />
          <v-textarea v-model="form.resumen_clinico" label="Resumen clínico" variant="outlined" rows="6" auto-grow counter :error-messages="err('resumen_clinico')" />
          <v-textarea v-model="form.impresion_diagnostica" label="Impresión diagnóstica (opcional)" variant="outlined" rows="2" auto-grow :error-messages="err('impresion_diagnostica')" />
          <v-textarea v-model="form.terapeutica_empleada" label="Terapéutica empleada (opcional)" variant="outlined" rows="2" auto-grow :error-messages="err('terapeutica_empleada')" />
        </template>

        <template v-else>
          <v-text-field v-model="form.destinatario" label="Dirigido a (opcional)" placeholder="A quien corresponda" variant="outlined" density="comfortable" :error-messages="err('destinatario')" />
          <v-textarea v-model="form.cuerpo" label="Texto de la constancia" placeholder="Se hace constar que…" variant="outlined" rows="6" auto-grow counter :error-messages="err('cuerpo')" />
          <v-row dense>
            <v-col cols="12" sm="6">
              <v-text-field v-model="form.reposo_desde" type="date" label="Reposo desde (opcional)" variant="outlined" density="comfortable" :error-messages="err('reposo_desde')" />
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field v-model="form.reposo_hasta" type="date" label="Reposo hasta (opcional)" variant="outlined" density="comfortable" :error-messages="err('reposo_hasta')" />
            </v-col>
          </v-row>
          <p class="text-caption text-medium-emphasis">La constancia no sustituye la incapacidad oficial del IMSS o el ISSSTE. Quien la verifique por QR solo ve tu nombre, el folio y el periodo de reposo.</p>
        </template>
      </v-card-text>
      <v-card-actions class="justify-end">
        <v-btn variant="text" @click="close">Cancelar</v-btn>
        <SignDocumentButton
          :url="route('issued-documents.narrative', [consultationId, type])"
          :payload="payload"
          :disabled="!canSign"
          size="default"
          label="Firmar y emitir"
          :result-title="config.result"
          @issued="onIssued"
          @failed="errors = $event"
        />
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

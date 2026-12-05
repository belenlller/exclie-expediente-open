<script setup>
// Campos de una vulneración (alta y edición). Solo cuentas y categorías: nunca nombres ni datos de una persona.
import { computed } from 'vue'

const props = defineProps({
  form: { type: Object, required: true },
  options: { type: Object, required: true },
  editing: { type: Boolean, default: false },
})

const usedOrgs = computed(() => props.form.establishments.map(e => e.organization_id).filter(Boolean))
const orgItems = (current) => props.options.organizations.filter(o => o.value === current || !usedOrgs.value.includes(o.value))

function addEstablishment() {
  props.form.establishments.push({ organization_id: null, affected_patients_count: null })
}
function removeEstablishment(i) {
  props.form.establishments.splice(i, 1)
}
const err = (key) => props.form.errors[key]
const rowErr = (i, key) => props.form.errors[`establishments.${i}.${key}`]
</script>

<template>
  <div>
    <v-alert type="info" variant="tonal" density="compact" rounded="lg" class="mb-4" icon="mdi-shield-account-outline">
      Escribe cuentas y categorías, nunca nombres, CURP, teléfonos ni datos clínicos de una persona.
    </v-alert>

    <v-text-field v-model="form.title" label="Título corto" variant="outlined" density="comfortable" counter="160"
      :error-messages="err('title')" />

    <v-select v-model="form.type" :items="options.types" label="Tipo de vulneración" variant="outlined" density="comfortable"
      :error-messages="err('type')" />

    <v-row dense>
      <v-col cols="12" sm="6">
        <v-text-field v-model="form.detected_at" type="datetime-local" label="Cuándo se detectó" variant="outlined"
          density="comfortable" :max="options.now_local" :error-messages="err('detected_at')" />
      </v-col>
      <v-col cols="12" sm="6">
        <v-text-field v-model="form.occurred_at" type="datetime-local" label="Cuándo ocurrió (si se sabe)" variant="outlined"
          density="comfortable" :max="form.detected_at || options.now_local" clearable
          hint="Déjalo vacío si todavía no se sabe" persistent-hint :error-messages="err('occurred_at')" />
      </v-col>
    </v-row>

    <v-textarea v-model="form.description" label="Qué pasó (uso interno)" variant="outlined" rows="3" auto-grow class="mt-2"
      hint="Cómo se detectó, qué sistema o equipo, qué se sabe hasta ahora" persistent-hint :error-messages="err('description')" />

    <p class="text-subtitle-2 mt-4 mb-1">Categorías de datos afectados</p>
    <v-chip-group v-model="form.data_categories" multiple column filter selected-class="text-primary">
      <v-chip v-for="c in options.categories" :key="c.value" :value="c.value" variant="outlined" size="small">
        {{ c.title }}<span v-if="c.sensitive">&nbsp;· sensible</span>
      </v-chip>
    </v-chip-group>
    <p v-if="err('data_categories')" class="text-caption text-error">{{ err('data_categories') }}</p>

    <p class="text-subtitle-2 mt-4 mb-1">Establecimientos y pacientes afectados</p>
    <p class="text-caption text-medium-emphasis mb-2">Solo cuántos pacientes de cada uno; la lista de personas no se guarda aquí.</p>
    <div v-for="(row, i) in form.establishments" :key="i" class="d-flex flex-wrap align-start ga-2 mb-1">
      <v-autocomplete v-model="row.organization_id" :items="orgItems(row.organization_id)" label="Establecimiento"
        variant="outlined" density="compact" class="flex-grow-1" style="min-width: 220px"
        :error-messages="rowErr(i, 'organization_id')" />
      <v-text-field v-model.number="row.affected_patients_count" type="number" min="0" label="Pacientes" variant="outlined"
        density="compact" style="max-width: 140px" :error-messages="rowErr(i, 'affected_patients_count')" />
      <v-btn icon="mdi-close" variant="text" size="small" aria-label="Quitar establecimiento" @click="removeEstablishment(i)" />
    </div>
    <v-btn variant="text" color="primary" prepend-icon="mdi-plus" size="small" @click="addEstablishment">Agregar establecimiento</v-btn>

    <v-row dense class="mt-2">
      <v-col cols="12" sm="6">
        <v-text-field v-model.number="form.affected_staff_count" type="number" min="0" label="Cuentas del personal afectadas"
          variant="outlined" density="comfortable" :error-messages="err('affected_staff_count')" />
      </v-col>
      <v-col cols="12" sm="6">
        <v-switch v-model="form.counts_are_estimates" color="primary" inset label="Las cifras son estimadas" hide-details />
      </v-col>
    </v-row>

    <v-textarea v-model="form.containment_measures" label="Medidas tomadas" variant="outlined" rows="2" auto-grow class="mt-2"
      hint="Qué se hizo para contener y qué sigue" persistent-hint :error-messages="err('containment_measures')" />

    <p class="text-subtitle-2 mt-4 mb-1">Para el aviso a los titulares</p>
    <v-textarea v-model="form.holder_summary" label="Qué pasó, en palabras sencillas" variant="outlined" rows="2" auto-grow
      hint="Lo lee la persona afectada: sin tecnicismos y sin culpar a nadie" persistent-hint :error-messages="err('holder_summary')" />
    <v-textarea v-model="form.holder_recommendations" label="Qué le recomendamos hacer" variant="outlined" rows="2" auto-grow class="mt-2"
      hint="Por ejemplo: cambiar su contraseña, desconfiar de llamadas que pidan datos" persistent-hint
      :error-messages="err('holder_recommendations')" />

    <v-textarea v-if="editing" v-model="form.post_review" label="Revisión posterior" variant="outlined" rows="3" auto-grow class="mt-4"
      hint="Causa, qué se cambió para que no se repita y cómo se comprobó. Se pide para cerrar." persistent-hint
      :error-messages="err('post_review')" />
  </div>
</template>

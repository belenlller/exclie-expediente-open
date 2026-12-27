<script setup>
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()
// Especialidad: el mismo selector, formulario y módulo visual de la pestaña «Especialidad» de hoy, o el selector
// de tipo gineco-obstétrico y la nota «especialidad primero» cuando el médico los tiene configurados.
// Los formularios de Modules/Specialties se usan tal cual.
const props = defineProps({
    form: { type: Object, required: true },
    esp: { type: Object, required: true }, // useEspecialidad()
    paciente: { type: Object, default: null },
    lastObstetricFum: { type: String, default: null },
    gynObPrefill: { type: Object, default: null },
});
</script>

<template>
    <div class="d-flex flex-column ga-4 pt-2">
        <div v-if="esp.showTypeSelector.value" class="d-flex align-center flex-wrap ga-3">
            <span class="text-body-2 font-weight-medium">Tipo de consulta</span>
            <v-btn-toggle
                v-model="form.specialty_code"
                color="primary"
                variant="outlined"
                density="comfortable"
                rounded="lg"
                divided
                mandatory
            >
                <v-btn v-for="opt in esp.typeOptions.value" :key="opt.code" :value="opt.code" :prepend-icon="opt.icon">
                    {{ opt.label }}
                </v-btn>
            </v-btn-toggle>
        </div>
        <v-autocomplete
            v-else-if="!esp.isSpecialtyFirst.value"
            v-model="form.specialty_code"
            :items="esp.allowedSpecialties.value"
            item-title="label"
            item-value="code"
            label="Especialidad clínica"
            variant="outlined"
            density="compact"
            clearable
            persistent-hint
            hint="Los campos de especialidad son opcionales y complementan la nota."
            :error-messages="form.errors?.specialty_code"
        />

        <component
            :is="esp.specialtyFormComponent.value"
            v-if="esp.specialtyFormComponent.value"
            v-model="form.specialty_data"
            :patient="paciente"
            :last-obstetric-fum="lastObstetricFum"
            :consulted-at="form.consulted_at"
            :history-summary="esp.inlineSpecialty.value ? (gynObPrefill?.resumen || null) : undefined"
        />

        <div v-if="esp.specialtyVisualComponent.value && form.specialty_code" class="cd-visual">
            <div class="cd-visual__t">Módulo visual · {{ esp.inlineSpecialty.value ? esp.inlineSpecialtyTitle.value : tr(esp.specialtyEntry.value?.label) }}</div>
            <component
                :is="esp.specialtyVisualComponent.value"
                v-model="form.specialty_visual_data"
                :patient="paciente"
                :specialty-data="form.specialty_data"
            />
        </div>

        <p v-if="!form.specialty_code" class="cd-vacio">Elige una especialidad para cargar sus campos y módulos visuales.</p>
    </div>
</template>

<style scoped>
.cd-visual { border-top: 1px dashed var(--cd-linea); padding-top: 12px; }
.cd-visual__t { font-size: 12.5px; font-weight: 600; color: var(--cd-suave); margin-bottom: 8px; }
.cd-vacio { margin: 0; font-size: 13.5px; color: var(--cd-suave); }
</style>

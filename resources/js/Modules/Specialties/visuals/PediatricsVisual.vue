<script setup>
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr, trEn } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    patient: { type: Object, default: null },
    specialtyData: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);

const vdata = computed({
    get: () => props.modelValue ?? {},
    set: (v) => emit('update:modelValue', v),
});

// Cartilla de vacunaci&oacute;n
const vaccineSchedule = [
    { vacuna: 'BCG', dosis: '\u00danica', edad: 'Nacimiento' },
    { vacuna: 'Hepatitis B', dosis: '1ra', edad: 'Nacimiento' },
    { vacuna: 'Hepatitis B', dosis: '2da', edad: '2 meses' },
    { vacuna: 'Hepatitis B', dosis: '3ra', edad: '6 meses' },
    { vacuna: 'Pentavalente', dosis: '1ra', edad: '2 meses' },
    { vacuna: 'Pentavalente', dosis: '2da', edad: '4 meses' },
    { vacuna: 'Pentavalente', dosis: '3ra', edad: '6 meses' },
    { vacuna: 'Pentavalente', dosis: '4ta', edad: '18 meses' },
    { vacuna: 'Rotavirus', dosis: '1ra', edad: '2 meses' },
    { vacuna: 'Rotavirus', dosis: '2da', edad: '4 meses' },
    { vacuna: 'Rotavirus', dosis: '3ra', edad: '6 meses' },
    { vacuna: 'Neumococo', dosis: '1ra', edad: '2 meses' },
    { vacuna: 'Neumococo', dosis: '2da', edad: '4 meses' },
    { vacuna: 'Neumococo', dosis: 'Refuerzo', edad: '12 meses' },
    { vacuna: 'Influenza', dosis: '1ra', edad: '6 meses' },
    { vacuna: 'Influenza', dosis: '2da', edad: '7 meses' },
    { vacuna: 'SRP', dosis: '1ra', edad: '12 meses' },
    { vacuna: 'SRP', dosis: '2da', edad: '6 a\u00f1os' },
];

const cartilla = computed(() => {
    return vdata.value?.cartilla_vacunacion ?? vaccineSchedule.map(v => ({
        vacuna: v.vacuna,
        dosis: v.dosis,
        fecha: null,
        lote: null,
        aplicada: false,
    }));
});

function updateVaccine(index, field, value) {
    const updated = [...cartilla.value];
    updated[index] = { ...updated[index], [field]: value };
    vdata.value = { ...vdata.value, cartilla_vacunacion: updated };
}

const vaccineHeaders = [
    { title: tr('Vacuna'), key: 'vacuna', sortable: false },
    { title: trEn('vacuna')('Dosis'), key: 'dosis', sortable: false },
    { title: tr('Edad recom.'), key: 'edad', sortable: false },
    { title: tr('Aplicada'), key: 'aplicada', sortable: false, align: 'center' },
    { title: tr('Fecha'), key: 'fecha', sortable: false },
    { title: tr('Lote'), key: 'lote', sortable: false },
];
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Cartilla de Vacunaci&oacute;n -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="teal">mdi-needle</v-icon>
                Cartilla de Vacunaci&oacute;n
            </div>

            <v-data-table
                :headers="vaccineHeaders"
                :items="cartilla"
                density="compact"
                hide-default-footer
                disable-sort
                items-per-page="-1"
            >
                <template v-slot:item.edad="{ index }">
                    <span class="text-caption text-medium-emphasis">{{ vaccineSchedule[index]?.edad ?? '' }}</span>
                </template>
                <template v-slot:item.aplicada="{ item, index }">
                    <v-checkbox-btn
                        :model-value="item.aplicada"
                        @update:model-value="updateVaccine(index, 'aplicada', $event)"
                        color="success"
                        density="compact"
                    />
                </template>
                <template v-slot:item.fecha="{ item, index }">
                    <v-text-field
                        :model-value="item.fecha ?? ''"
                        @update:model-value="updateVaccine(index, 'fecha', $event)"
                        type="date"
                        variant="plain"
                        density="compact"
                        hide-details
                        style="max-width: 150px;"
                    />
                </template>
                <template v-slot:item.lote="{ item, index }">
                    <v-text-field
                        :model-value="item.lote ?? ''"
                        @update:model-value="updateVaccine(index, 'lote', $event)"
                        placeholder="Lote"
                        variant="plain"
                        density="compact"
                        hide-details
                        style="max-width: 120px;"
                    />
                </template>
            </v-data-table>
        </div>

        <v-divider />

        <!-- Curvas de Crecimiento -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-2">
                <v-icon size="small" class="mr-1" color="blue">mdi-chart-line</v-icon>
                Curvas de Crecimiento
            </div>
            <v-alert type="info" variant="tonal" density="compact">
                Las gr&aacute;ficas de curvas de crecimiento OMS/CDC se implementar&aacute;n en una fase posterior.
                Los datos de somatometr&iacute;a se guardan en cada consulta para la generaci&oacute;n futura de las curvas.
            </v-alert>
        </div>
    </div>
</template>

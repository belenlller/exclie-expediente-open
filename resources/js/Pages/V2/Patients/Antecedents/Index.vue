<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AntecedentsManager from '@/Components/V2/AntecedentsManager.vue'

const props = defineProps({
    patient: { type: Object, required: true },
    antecedents: { type: Array, default: () => [] },
})

function onUpdated() {
    router.reload({ only: ['antecedents'], preserveScroll: true, preserveState: true })
}
</script>

<template>
    <Head title="Antecedentes" />

    <LayoutV2 title="Antecedentes">
        <template #breadcrumbs>
            <Link :href="route('v2.patients.index')" style="text-decoration: none; color: inherit;">Pacientes</Link>
            <span style="margin: 0 6px; opacity: 0.5;">/</span>
            <Link :href="route('v2.patients.show', patient.id)" style="text-decoration: none; color: inherit;">{{ patient.first_name }} {{ patient.paternal_last_name }}</Link>
            <span style="margin: 0 6px; opacity: 0.5;">/</span>
            <span style="font-weight: 500;">Antecedentes</span>
        </template>

        <div style="max-width: 1200px; margin: 0 auto;">
            <div class="d-flex align-center justify-space-between mb-4 flex-wrap ga-2">
                <div>
                    <p class="text-body-2 text-medium-emphasis">
                        {{ patient.first_name }} {{ patient.paternal_last_name }} {{ patient.maternal_last_name || '' }}
                    </p>
                </div>
                <v-btn variant="text" size="small" @click="router.visit(route('v2.patients.show', patient.id))">Volver al Expediente</v-btn>
            </div>

            <AntecedentsManager
                :patient="patient"
                :antecedents="antecedents"
                @updated="onUpdated"
            />
        </div>
    </LayoutV2>
</template>

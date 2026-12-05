<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { Head } from '@inertiajs/vue3'
import EmptyState from '@/Components/V2/EmptyState.vue'
</script>

<template>
    <Head title="Widgets" />

    <LayoutV2 title="Widgets">
        <template #breadcrumbs>
            <span style="font-weight: 500;">Widgets del Dashboard</span>
        </template>

        <div style="max-width: 800px; margin: 0 auto;">
            <v-card rounded="xl" elevation="0" border class="pa-6">
                <EmptyState
                    icon="mdi-widgets-outline"
                    title="Proximamente"
                    subtitle="La administracion de widgets del dashboard estara disponible en una proxima actualizacion."
                />
            </v-card>
        </div>
    </LayoutV2>
</template>

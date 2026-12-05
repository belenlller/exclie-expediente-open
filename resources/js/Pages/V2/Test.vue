<script setup>
import { ref, computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { useTheme } from 'vuetify';

const theme = useTheme();

const isDark = computed(() => theme.global.current.value.dark);

function toggleDarkMode() {
    theme.change(theme.global.current.value.dark ? 'exclieLight' : 'exclieDark');
}

// Fecha actual
const currentDate = new Date().toLocaleDateString('es-MX', {
    weekday: 'long',
    year: 'numeric',
    month: 'long',
    day: 'numeric'
});

// Stats cards data
const statsCards = [
    {
        title: 'Pacientes',
        value: '1,247',
        icon: 'mdi-account-group',
        color: 'primary',
        trend: '+12% este mes'
    },
    {
        title: 'Consultas Hoy',
        value: '32',
        icon: 'mdi-stethoscope',
        color: 'secondary',
        trend: '8 pendientes'
    },
    {
        title: 'Resultados',
        value: '156',
        icon: 'mdi-file-document',
        color: 'tertiary',
        trend: '23 sin revisar'
    },
];

// Data table headers and items
const headers = [
    { title: 'Nombre', key: 'name', sortable: true },
    { title: 'Edad', key: 'age', sortable: true },
    { title: 'Última Consulta', key: 'lastConsultation', sortable: true },
    { title: 'Estado', key: 'status', sortable: false },
];

const patients = [
    { name: 'María Guadalupe López', age: 45, lastConsultation: '2026-02-18', status: 'Activo' },
    { name: 'José Antonio Hernández', age: 62, lastConsultation: '2026-02-15', status: 'Activo' },
    { name: 'Ana Sofía Rodríguez', age: 28, lastConsultation: '2026-02-10', status: 'Activo' },
    { name: 'Carlos Eduardo Martínez', age: 51, lastConsultation: '2026-01-28', status: 'Inactivo' },
    { name: 'Laura Patricia Gómez', age: 39, lastConsultation: '2026-02-17', status: 'Activo' },
];

// Chips data
const conditions = [
    { name: 'Diabetes', type: 'filter', icon: 'mdi-check' },
    { name: 'Hipertensión', type: 'filter', icon: 'mdi-check' },
    { name: 'Alergia Penicilina', type: 'assist', icon: 'mdi-alert' },
];
</script>

<template>
    <Head title="Exclie V2 — Material Design 3" />

    <LayoutV2>
        <template #title>
            Exclie V2 — Material Design 3
        </template>

        <!-- Header Section -->
        <v-row class="mb-6">
            <v-col cols="12">
                <div class="text-h4 font-weight-bold text-primary mb-2">
                    Exclie V2 — Material Design 3
                </div>
                <div class="text-subtitle-1 text-on-surface-variant">
                    {{ currentDate }} • Theme: Teal/Cyan
                </div>
            </v-col>
        </v-row>

        <!-- Stats Cards Section — 3 cards en grid responsive -->
        <v-row class="mb-6">
            <v-col
                v-for="card in statsCards"
                :key="card.title"
                cols="12"
                md="4"
            >
                <v-card
                    :color="`${card.color}-container`"
                    elevation="1"
                    class="stats-card"
                    hover
                >
                    <v-card-text>
                        <div class="d-flex align-center justify-space-between mb-4">
                            <div>
                                <div class="text-overline text-on-surface-variant mb-1">
                                    {{ card.title }}
                                </div>
                                <div :class="`text-h3 font-weight-bold text-${card.color}`">
                                    {{ card.value }}
                                </div>
                            </div>
                            <v-avatar :color="card.color" size="64">
                                <v-icon size="32" color="white">{{ card.icon }}</v-icon>
                            </v-avatar>
                        </div>
                        <div class="text-caption text-on-surface-variant">
                            <v-icon size="16" class="mr-1">mdi-trending-up</v-icon>
                            {{ card.trend }}
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <!-- Buttons Section -->
        <v-row class="mb-6">
            <v-col cols="12" md="6">
                <v-card elevation="1">
                    <v-card-title class="font-weight-bold">
                        Variantes de Botones MD3
                    </v-card-title>
                    <v-card-text>
                        <div class="d-flex flex-column ga-3">
                            <v-btn variant="flat" color="primary" size="large">
                                <v-icon start>mdi-plus</v-icon>
                                Flat Button (Principal)
                            </v-btn>
                            <v-btn variant="outlined" color="primary" size="large">
                                <v-icon start>mdi-pencil</v-icon>
                                Outlined Button
                            </v-btn>
                            <v-btn variant="tonal" color="secondary" size="large">
                                <v-icon start>mdi-content-save</v-icon>
                                Tonal Button
                            </v-btn>
                            <v-btn variant="elevated" color="primary" size="large">
                                <v-icon start>mdi-upload</v-icon>
                                Elevated Button
                            </v-btn>
                            <v-btn variant="text" color="primary" size="large">
                                <v-icon start>mdi-close</v-icon>
                                Text Button
                            </v-btn>
                            <v-btn
                                color="primary"
                                size="x-large"
                                class="mt-2"
                            >
                                <v-icon start size="24">mdi-stethoscope</v-icon>
                                FAB Extendido — Nueva Consulta
                            </v-btn>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>

            <!-- Form Section -->
            <v-col cols="12" md="6">
                <v-card elevation="1">
                    <v-card-title class="font-weight-bold">
                        Formularios MD3
                    </v-card-title>
                    <v-card-text>
                        <v-text-field
                            label="Buscar paciente"
                            variant="outlined"
                            density="comfortable"
                            prepend-inner-icon="mdi-magnify"
                            placeholder="Nombre, CURP, o NSS..."
                            class="mb-4"
                        ></v-text-field>

                        <v-select
                            label="Tipo de consulta"
                            :items="['Primera vez', 'Subsecuente', 'Urgencia', 'Control']"
                            variant="outlined"
                            density="comfortable"
                            prepend-inner-icon="mdi-clipboard-text"
                            class="mb-4"
                        ></v-select>

                        <v-textarea
                            label="Notas del paciente"
                            variant="outlined"
                            density="comfortable"
                            prepend-inner-icon="mdi-text"
                            placeholder="Motivo de consulta, síntomas..."
                            rows="3"
                        ></v-textarea>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <!-- Data Table Section -->
        <v-row class="mb-6">
            <v-col cols="12">
                <v-card elevation="1">
                    <v-card-title class="font-weight-bold">
                        Pacientes Recientes
                    </v-card-title>
                    <v-data-table
                        :headers="headers"
                        :items="patients"
                        :items-per-page="5"
                        class="elevation-0"
                        hover
                    >
                        <template v-slot:item.name="{ item }">
                            <div class="d-flex align-center py-2">
                                <v-avatar color="primary" size="40" class="mr-3">
                                    <span class="text-white font-weight-medium">
                                        {{ item.name.split(' ').slice(0, 2).map(n => n[0]).join('') }}
                                    </span>
                                </v-avatar>
                                <span class="font-weight-medium">{{ item.name }}</span>
                            </div>
                        </template>
                        <template v-slot:item.age="{ item }">
                            <span class="text-body-2">{{ item.age }} años</span>
                        </template>
                        <template v-slot:item.status="{ item }">
                            <v-chip
                                :color="item.status === 'Activo' ? 'success' : 'error'"
                                variant="tonal"
                                size="small"
                            >
                                {{ item.status }}
                            </v-chip>
                        </template>
                    </v-data-table>
                </v-card>
            </v-col>
        </v-row>

        <!-- Chips Section -->
        <v-row class="mb-6">
            <v-col cols="12">
                <v-card elevation="1">
                    <v-card-title class="font-weight-bold">
                        Chips MD3 — Condiciones Médicas
                    </v-card-title>
                    <v-card-text>
                        <div class="d-flex flex-wrap ga-2">
                            <v-chip
                                v-for="condition in conditions"
                                :key="condition.name"
                                :variant="condition.type === 'filter' ? 'elevated' : 'tonal'"
                                :color="condition.type === 'filter' ? 'primary' : 'warning'"
                                :prepend-icon="condition.icon"
                                size="large"
                            >
                                {{ condition.name }}
                            </v-chip>
                            <v-chip variant="outlined" size="large">
                                Asma
                            </v-chip>
                            <v-chip variant="tonal" color="info" size="large">
                                Revisión Anual
                            </v-chip>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <!-- Dark Mode Toggle Section -->
        <v-row>
            <v-col cols="12">
                <v-card
                    :color="isDark ? 'surface-variant' : 'primary-container'"
                    elevation="2"
                >
                    <v-card-text class="d-flex align-center justify-space-between pa-6">
                        <div>
                            <div class="text-h5 font-weight-bold mb-2">
                                {{ isDark ? '🌙 Modo Oscuro Activo' : '☀️ Modo Claro Activo' }}
                            </div>
                            <div class="text-body-1 text-on-surface-variant">
                                Cambia entre tema claro y oscuro de Material Design 3.
                                El sistema responde de forma fluida a los cambios de tema.
                            </div>
                        </div>
                        <v-btn
                            :icon="isDark ? 'mdi-weather-sunny' : 'mdi-weather-night'"
                            size="x-large"
                            color="primary"
                            elevation="4"
                            @click="toggleDarkMode"
                        ></v-btn>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>
    </LayoutV2>
</template>

<style scoped>
.stats-card {
    transition: all 0.3s cubic-bezier(0.2, 0, 0, 1);
}

.stats-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 16px rgba(0, 0, 0, 0.12) !important;
}
</style>

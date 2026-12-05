<script setup>
import { computed } from 'vue';

const props = defineProps({
    plan: { type: Object, required: true },
    generating: { type: Boolean, default: false },
    readonly: { type: Boolean, default: false },
});

const emit = defineEmits(['generate-pdf', 'view-pdf', 'delete']);

const dateRange = computed(() => {
    if (!props.plan.starts_on || !props.plan.ends_on) return '';
    const start = new Date(props.plan.starts_on);
    const end = new Date(props.plan.ends_on);
    return `${start.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })} - ${end.toLocaleDateString('es-MX', { day: 'numeric', month: 'short', year: 'numeric' })}`;
});

const totalDays = computed(() => {
    if (!props.plan.days || !Array.isArray(props.plan.days)) return 0;
    return props.plan.days.length;
});

const totalMeals = computed(() => {
    if (!props.plan.days || !Array.isArray(props.plan.days)) return 0;
    return props.plan.days.reduce((sum, day) => {
        return sum + (Array.isArray(day.meals) ? day.meals.length : 0);
    }, 0);
});
</script>

<template>
    <v-card variant="outlined" rounded="xl">
        <v-card-text class="d-flex align-start justify-space-between ga-4">
            <!-- Left: Plan Info -->
            <div class="flex-grow-1">
                <div class="d-flex align-center ga-2 mb-1">
                    <span class="text-subtitle-1 font-weight-bold">
                        {{ plan.title || 'Plan Nutricional' }}
                    </span>
                    <v-chip
                        v-if="plan.target_kcal_daily"
                        size="small"
                        color="info"
                        variant="tonal"
                    >{{ plan.target_kcal_daily }} kcal/dia</v-chip>
                </div>

                <div class="d-flex flex-wrap ga-4 text-body-2 text-medium-emphasis">
                    <span class="d-flex align-center ga-1">
                        <v-icon size="small">mdi-calendar-range</v-icon>
                        {{ dateRange }}
                    </span>
                    <span class="d-flex align-center ga-1">
                        <v-icon size="small">mdi-calendar-check</v-icon>
                        {{ totalDays }} dias
                    </span>
                    <span class="d-flex align-center ga-1">
                        <v-icon size="small">mdi-clock-outline</v-icon>
                        {{ totalMeals }} comidas
                    </span>
                </div>

                <!-- Macros Preview -->
                <div v-if="plan.target_macros" class="d-flex ga-3 mt-2">
                    <v-chip v-if="plan.target_macros.protein_g" size="x-small" color="blue" variant="tonal">
                        Proteina: {{ plan.target_macros.protein_g }}g
                    </v-chip>
                    <v-chip v-if="plan.target_macros.carbs_g" size="x-small" color="amber" variant="tonal">
                        Carbos: {{ plan.target_macros.carbs_g }}g
                    </v-chip>
                    <v-chip v-if="plan.target_macros.fat_g" size="x-small" color="pink" variant="tonal">
                        Grasas: {{ plan.target_macros.fat_g }}g
                    </v-chip>
                </div>

                <!-- Notes -->
                <v-card v-if="plan.notes" variant="flat" color="surface-variant" rounded="lg" class="mt-2 pa-2">
                    <p class="text-body-2 text-medium-emphasis ma-0">
                        <v-icon size="x-small" class="mr-1">mdi-information-outline</v-icon>
                        {{ plan.notes.length > 150 ? plan.notes.substring(0, 150) + '...' : plan.notes }}
                    </p>
                </v-card>
            </div>

            <!-- Right: Actions -->
            <div v-if="!readonly" class="d-flex ga-2 flex-shrink-0">
                <v-btn
                    v-if="!plan.pdf_path"
                    size="small"
                    variant="flat"
                    color="success"
                    prepend-icon="mdi-creation"
                    :loading="generating"
                    @click="emit('generate-pdf', plan.id)"
                >Generar PDF IA</v-btn>
                <v-btn
                    v-else
                    size="small"
                    variant="outlined"
                    prepend-icon="mdi-file-pdf-box"
                    @click="emit('view-pdf', plan.id)"
                >Ver PDF</v-btn>
                <v-btn
                    size="small"
                    variant="outlined"
                    color="error"
                    icon="mdi-delete-outline"
                    @click="emit('delete', plan.id)"
                />
            </div>

            <!-- Readonly: only view PDF -->
            <div v-else-if="plan.pdf_path" class="flex-shrink-0">
                <v-btn
                    size="small"
                    variant="outlined"
                    prepend-icon="mdi-file-pdf-box"
                    @click="emit('view-pdf', plan.id)"
                >Ver PDF</v-btn>
            </div>
        </v-card-text>
    </v-card>
</template>

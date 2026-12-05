<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';

/**
 * Página final del magic link: agradecimiento (enviado) o aviso de enlace cerrado.
 * Frontera de licencia: nunca muestra puntajes ni datos clínicos.
 */
const props = defineProps({
    variant: { type: String, default: 'submitted' }, // submitted | closed
    reason: { type: String, default: null },          // submitted | revoked | expired | exhausted
});

const isSubmitted = computed(() => props.variant === 'submitted');

const text = computed(() => {
    if (isSubmitted.value) {
        return {
            icon: 'mdi-check-circle-outline',
            color: 'success',
            title: '¡Gracias! Respuestas enviadas',
            body: 'Tus respuestas se enviaron correctamente. El profesional las revisará. Ya puedes cerrar esta ventana.',
        };
    }
    const reasons = {
        revoked: 'Este enlace fue cancelado por el profesional.',
        expired: 'Este enlace caducó.',
        exhausted: 'Se alcanzó el número máximo de entradas a este enlace.',
    };
    return {
        icon: 'mdi-link-off',
        color: 'warning',
        title: 'Enlace no disponible',
        body: (reasons[props.reason] ?? 'Este enlace ya no está disponible.') +
            ' Si necesitas continuar, solicita al profesional un enlace nuevo.',
    };
});
</script>

<template>
    <Head title="Cuestionario" />
    <v-app>
        <v-main class="bg-surface">
            <v-container style="max-width: 560px" class="py-12">
                <v-card variant="outlined" class="text-center pa-6">
                    <v-icon :color="text.color" size="64" class="mb-3">{{ text.icon }}</v-icon>
                    <h1 class="text-h6 mb-2">{{ text.title }}</h1>
                    <p class="text-body-2 text-medium-emphasis">{{ text.body }}</p>
                </v-card>
            </v-container>
        </v-main>
    </v-app>
</template>

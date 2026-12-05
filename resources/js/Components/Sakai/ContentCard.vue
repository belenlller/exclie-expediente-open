<script setup>
import { useRandomEntry } from '@/composables/useRandomEntry';

// ContentCard - Componente maestro para contenedores de contenido
// Usa la clase .card definida en CSS global para manejar temas automáticamente
// Selecciona una animación aleatoria al montar

const animation = useRandomEntry();

// Agregar delay a la animación para efecto cascada
const animationWithDelay = {
    initial: animation.initial,
    enter: {
        ...animation.enter,
        transition: {
            ...animation.enter.transition,
            delay: 100 // 100ms delay para efecto staggered
        }
    }
};
</script>

<template>
    <div
        v-motion
        :initial="animationWithDelay.initial"
        :enter="animationWithDelay.enter"
        class="card"
    >
        <slot />
    </div>
</template>

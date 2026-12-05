/**
 * Composable para seleccionar aleatoriamente una animación de entrada usando VueUse Motion
 *
 * Proporciona 3 estilos de animación:
 * - Executive: Blur + Slide Up (elegante y profesional)
 * - Kinetic: Scale + Spring (dinámico y energético)
 * - Lateral: Slide X (suave y direccional)
 */

const ENTRY_ANIMATIONS = [
    // Executive: Blur + Slide Up
    {
        initial: { opacity: 0, y: 10, filter: 'blur(4px)' },
        enter: {
            opacity: 1,
            y: 0,
            filter: 'blur(0px)',
            transition: {
                duration: 600,
                type: 'keyframes',
                ease: [0.23, 1, 0.32, 1]
            }
        }
    },
    // Kinetic: Scale + Spring
    {
        initial: { opacity: 0, scale: 0.95 },
        enter: {
            opacity: 1,
            scale: 1,
            transition: {
                duration: 500,
                type: 'spring',
                stiffness: 100,
                damping: 15
            }
        }
    },
    // Lateral: Slide X
    {
        initial: { opacity: 0, x: -20 },
        enter: {
            opacity: 1,
            x: 0,
            transition: {
                duration: 400,
                type: 'keyframes',
                ease: [0.25, 0.46, 0.45, 0.94]
            }
        }
    }
];

/**
 * Retorna una configuración de animación v-motion aleatoria
 * @returns {Object} Configuración de v-motion con initial y enter
 */
export function useRandomEntry() {
    const randomIndex = Math.floor(Math.random() * ENTRY_ANIMATIONS.length);
    return ENTRY_ANIMATIONS[randomIndex];
}

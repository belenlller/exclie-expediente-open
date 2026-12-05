import { computed } from 'vue';

/**
 * Composable compartido por los bloques del formulario de nutrición y bariatría (nutrition_bariatric).
 * Recibe props.modelValue (slice de la sección) y emite update:modelValue
 * preservando el shape original de specialty_data.
 */
export function useBlockModel(props, emit) {
    const data = computed({
        get: () => props.modelValue ?? {},
        set: (v) => emit('update:modelValue', v),
    });

    function get(key, fallback = null) {
        return data.value?.[key] ?? fallback;
    }

    function set(key, value) {
        data.value = { ...(data.value ?? {}), [key]: value };
    }

    /**
     * Aplica varias llaves en UN solo update. Necesario cuando se setean
     * múltiples campos a la vez (p.ej. autollenado de un cálculo): llamar a
     * set() en serie pisaría los anteriores porque cada uno lee el modelValue
     * viejo dentro del mismo tick.
     */
    function setMany(patch) {
        data.value = { ...(data.value ?? {}), ...patch };
    }

    function getDeep(sub, key, fallback = null) {
        return data.value?.[sub]?.[key] ?? fallback;
    }

    function setDeep(sub, key, value) {
        const current = { ...(data.value ?? {}) };
        current[sub] = { ...(current[sub] ?? {}), [key]: value };
        data.value = current;
    }

    function toNumber(raw) {
        if (raw === '' || raw === null || raw === undefined) return null;
        const n = Number(raw);
        return Number.isFinite(n) ? n : null;
    }

    return { data, get, set, setMany, getDeep, setDeep, toNumber };
}

import { ref, watch, onMounted, readonly } from 'vue';

const STORAGE_KEY = 'exclie-md3-dark-mode';

/**
 * Reactive dark mode composable for MD3 V2 layout.
 *
 * - Detects system preference (prefers-color-scheme: dark)
 * - Manual toggle persisted in localStorage
 * - Applies class "dark" on <html>
 * - Default: light
 */

const isDark = ref(false);
let initialized = false;

function applyTheme(dark) {
    const root = document.documentElement;
    root.classList.toggle('dark', dark);
    root.classList.toggle('md3-dark', dark);
}

function getSystemPreference() {
    if (typeof window === 'undefined') return false;
    return window.matchMedia('(prefers-color-scheme: dark)').matches;
}

function init() {
    if (initialized) return;
    initialized = true;

    const stored = localStorage.getItem(STORAGE_KEY);

    if (stored !== null) {
        isDark.value = stored === 'true';
    } else {
        isDark.value = getSystemPreference();
    }

    applyTheme(isDark.value);

    // Listen for system preference changes (only applies if no manual override)
    window.matchMedia('(prefers-color-scheme: dark)')
        .addEventListener('change', (e) => {
            if (localStorage.getItem(STORAGE_KEY) === null) {
                isDark.value = e.matches;
            }
        });
}

watch(isDark, (value) => {
    applyTheme(value);
});

export function useDarkMode() {
    onMounted(() => init());

    function toggle() {
        isDark.value = !isDark.value;
        localStorage.setItem(STORAGE_KEY, String(isDark.value));
    }

    function setMode(dark) {
        isDark.value = dark;
        localStorage.setItem(STORAGE_KEY, String(dark));
    }

    function resetToSystem() {
        localStorage.removeItem(STORAGE_KEY);
        isDark.value = getSystemPreference();
    }

    return {
        isDark: readonly(isDark),
        toggle,
        setMode,
        resetToSystem,
    };
}

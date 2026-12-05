import { reactive, toRefs } from 'vue';

const primaryColors = {
    blue: {
        name: 'Blue',
        palette: {
            50: '#eff6ff',
            100: '#dbeafe',
            200: '#bfdbfe',
            300: '#93c5fd',
            400: '#60a5fa',
            500: '#3b82f6',
            600: '#2563eb',
            700: '#1d4ed8',
            800: '#1e40af',
            900: '#1e3a8a',
            950: '#172554'
        }
    },
    green: {
        name: 'Green',
        palette: {
            50: '#f0fdf4',
            100: '#dcfce7',
            200: '#bbf7d0',
            300: '#86efac',
            400: '#4ade80',
            500: '#22c55e',
            600: '#16a34a',
            700: '#15803d',
            800: '#166534',
            900: '#14532d',
            950: '#052e16'
        }
    },
    orange: {
        name: 'Orange',
        palette: {
            50: '#fff7ed',
            100: '#ffedd5',
            200: '#fed7aa',
            300: '#fdba74',
            400: '#fb923c',
            500: '#f97316',
            600: '#ea580c',
            700: '#c2410c',
            800: '#9a3412',
            900: '#7c2d12',
            950: '#431407'
        }
    },
    purple: {
        name: 'Purple',
        palette: {
            50: '#faf5ff',
            100: '#f3e8ff',
            200: '#e9d5ff',
            300: '#d8b4fe',
            400: '#c084fc',
            500: '#a855f7',
            600: '#9333ea',
            700: '#7e22ce',
            800: '#6b21a8',
            900: '#581c87',
            950: '#3b0764'
        }
    }
};

const surfaceColors = {
    slate: {
        name: 'Slate',
        palette: {
            0: '#ffffff',
            50: '#f8fafc',
            100: '#f1f5f9',
            200: '#e2e8f0',
            300: '#cbd5e1',
            400: '#94a3b8',
            500: '#64748b',
            600: '#475569',
            700: '#334155',
            800: '#1e293b',
            900: '#0f172a',
            950: '#020617'
        }
    },
    gray: {
        name: 'Gray',
        palette: {
            0: '#ffffff',
            50: '#f9fafb',
            100: '#f3f4f6',
            200: '#e5e7eb',
            300: '#d1d5db',
            400: '#9ca3af',
            500: '#6b7280',
            600: '#4b5563',
            700: '#374151',
            800: '#1f2937',
            900: '#111827',
            950: '#030712'
        }
    },
    zinc: {
        name: 'Zinc',
        palette: {
            0: '#ffffff',
            50: '#fafafa',
            100: '#f4f4f5',
            200: '#e4e4e7',
            300: '#d4d4d8',
            400: '#a1a1aa',
            500: '#71717a',
            600: '#52525b',
            700: '#3f3f46',
            800: '#27272a',
            900: '#18181b',
            950: '#09090b'
        }
    }
};

const layoutConfig = reactive({
    darkTheme: false,
    primary: 'blue',
    surface: 'slate'
});

function clearInjectedThemeVars(root) {
    // Theme preferences inject CSS variables inline on <html>. UI v2 relies on CSS tokens
    // in `:root.ui-v2{...}` instead, so we clear any injected palette to avoid overrides.
    for (let i = root.style.length - 1; i >= 0; i--) {
        const prop = root.style[i];
        if (
            prop.startsWith('--primary-') ||
            prop.startsWith('--surface-') ||
            prop.startsWith('--color-') ||
            prop === '--primary-color' ||
            prop === '--primary-color-text' ||
            prop === '--text-color' ||
            prop === '--text-color-secondary'
        ) {
            root.style.removeProperty(prop);
        }
    }
}

function updatePrimaryColor(color) {
    const palette = primaryColors[color].palette;
    const root = document.documentElement;

    for (const [shade, value] of Object.entries(palette)) {
        root.style.setProperty(`--primary-${shade}`, value);
    }

    root.style.setProperty('--primary-color', palette[500]);
    root.style.setProperty('--primary-color-text', '#ffffff');
}

function updateSurfaceColor(color) {
    const palette = surfaceColors[color].palette;
    const root = document.documentElement;

    for (const [shade, value] of Object.entries(palette)) {
        root.style.setProperty(`--surface-${shade}`, value);
    }
}

function toggleDarkMode() {
    // Dark mode is temporarily disabled. Force light mode to avoid broken layouts.
    layoutConfig.darkTheme = false;
    const root = document.documentElement;
    root.classList.remove('app-dark');
    root.classList.remove('dark');
    localStorage.removeItem('exclie-dark-mode');
}

function changePrimaryColor(color) {
    layoutConfig.primary = color;
    updatePrimaryColor(color);
    localStorage.setItem('exclie-primary-color', color);
}

function changeSurfaceColor(color) {
    layoutConfig.surface = color;
    updateSurfaceColor(color);
    localStorage.setItem('exclie-surface-color', color);
}

function loadSavedPreferences(opts = {}) {
    const root = document.documentElement;

    // Dark mode is temporarily disabled. Ignore any stored preference and force light mode.
    layoutConfig.darkTheme = false;
    root.classList.remove('app-dark');
    root.classList.remove('dark');
    localStorage.removeItem('exclie-dark-mode');

    // When UI v2 is active, do not inject palette vars. v2 uses its own CSS tokens.
    if (opts.skipPalette || root.classList.contains('ui-v2')) {
        clearInjectedThemeVars(root);
        return;
    }

    // Cargar color primario
    const savedPrimary = localStorage.getItem('exclie-primary-color');
    if (savedPrimary && primaryColors[savedPrimary]) {
        layoutConfig.primary = savedPrimary;
        updatePrimaryColor(savedPrimary);
    } else {
        updatePrimaryColor(layoutConfig.primary);
    }

    // Cargar color de superficie
    const savedSurface = localStorage.getItem('exclie-surface-color');
    if (savedSurface && surfaceColors[savedSurface]) {
        layoutConfig.surface = savedSurface;
        updateSurfaceColor(savedSurface);
    } else {
        updateSurfaceColor(layoutConfig.surface);
    }
}

export function useLayout() {
    return {
        ...toRefs(layoutConfig),
        layoutConfig,
        primaryColors,
        surfaceColors,
        toggleDarkMode,
        changePrimaryColor,
        changeSurfaceColor,
        loadSavedPreferences,
        updatePrimaryColor,
        updateSurfaceColor
    };
}

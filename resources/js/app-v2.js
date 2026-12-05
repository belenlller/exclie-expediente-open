import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

// i18n — sincroniza idioma del usuario al cargar la app
import { setCurrentLanguage } from '@/i18n/config';
import { VUETIFY_DEFAULT_LOCALE, applyVuetifyLocale, languageFromPage } from '@/i18n/vuetifyLocale';

// Vuetify
import { createVuetify } from 'vuetify';
import * as components from 'vuetify/components';
import * as directives from 'vuetify/directives';
import { en, es, fr, ja, ko } from 'vuetify/locale';
import 'vuetify/styles';
import '@mdi/font/css/materialdesignicons.css';

// Portal del paciente — Tema A "Calma" (hoja namespaced bajo .tema-a; sin impacto global)
import '../css/portal-tema-a.css';

// Velora-inspired modular theme system
import theme from '@/plugins/vuetify/theme';
import defaults from '@/plugins/vuetify/defaults';

// Motion Plugin (used by shared components like ContentCard)
import { MotionPlugin } from '@vueuse/motion';

// Quill Editor (used by MedicalOrderManager)
import { QuillEditor } from '@vueup/vue-quill';
import '@vueup/vue-quill/dist/vue-quill.snow.css';

const appName = 'Exclie';

// Create Vuetify instance with modular config
const vuetify = createVuetify({
    components,
    directives,
    theme: {
        defaultTheme: localStorage.getItem('exclie-theme') || 'light',
        themes: theme.themes,
    },
    defaults,
    // Vuetify 3: `locale` y `fallback` (las llaves `defaultLocale`/`fallbackLocale` eran de Vuetify 2
    // y lo dejaban en inglés). Español por omisión; abajo se pone el idioma del usuario.
    locale: {
        locale: VUETIFY_DEFAULT_LOCALE,
        fallback: VUETIFY_DEFAULT_LOCALE,
        messages: { es, en, fr, ja, ko },
    },
});

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => {
        return resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        );
    },
    setup({ el, App, props, plugin }) {
        // Sync user language from Inertia shared props
        const userLang = languageFromPage(props.initialPage);
        if (userLang) {
            setCurrentLanguage(userLang);
        }
        applyVuetifyLocale(vuetify.locale, userLang);

        // Si el idioma del usuario cambia sin recargar la página, Vuetify lo sigue.
        router.on('navigate', (event) => {
            const lang = languageFromPage(event.detail?.page);
            if (lang) {
                setCurrentLanguage(lang);
            }
            applyVuetifyLocale(vuetify.locale, lang);
        });

        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(vuetify)
            .use(MotionPlugin)
            .component('QuillEditor', QuillEditor)
            .mount(el);
    },
    progress: {
        color: 'rgb(var(--v-theme-primary))',
    },
});

import './bootstrap';

import axios from 'axios';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

// i18n — sincroniza idioma del usuario al cargar la app
import { setCurrentLanguage } from '@/i18n/config';
import { VUETIFY_DEFAULT_LOCALE, applyVuetifyLocale, languageFromPage } from '@/i18n/vuetifyLocale';
// Textos de las pantallas del médico en otro idioma (tools/i18n/MECANISMO.md). En español no descarga nada y no espera.
import { conTextos, fijarIdioma } from '@/i18n/interfaz/index.js';
import '@/i18n/interfaz/cargadores.js';
import { seguirIdiomaEnNavegaciones } from '@/i18n/idiomaPorNavegacion';
import { IDIOMAS_DE_ACCESO, ajustarIdiomaDeLaPagina, entornoDelNavegador, esPantallaDeAcceso } from '@/i18n/idiomaDeAcceso';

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
        // En español es la misma promesa de siempre; en otro idioma espera además los diccionarios de la página.
        return conTextos(resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ));
    },
    setup({ el, App, props, plugin }) {
        // Pantallas de acceso (sin sesión): su idioma sale del navegador o del último uso (i18n/idiomaDeAcceso.js) y
        // el servidor lo recibe en X-Idioma-Acceso para sus mensajes (ApplyUserLocale). Con sesión se recuerda el idioma.
        const entorno = entornoDelNavegador();
        const idiomaDeAcceso = (pagina) => {
            ajustarIdiomaDeLaPagina(pagina, entorno);
            const lang = languageFromPage(pagina);
            if (esPantallaDeAcceso(pagina) && IDIOMAS_DE_ACCESO.includes(lang)) {
                axios.defaults.headers.common['X-Idioma-Acceso'] = lang;
            } else {
                delete axios.defaults.headers.common['X-Idioma-Acceso'];
            }
        };
        idiomaDeAcceso(props.initialPage);

        // Sync user language from Inertia shared props
        const userLang = languageFromPage(props.initialPage);
        if (userLang) {
            setCurrentLanguage(userLang);
        }
        applyVuetifyLocale(vuetify.locale, userLang);

        // Si el idioma del usuario cambia sin recargar la página (al entrar, al cambiar de cuenta o de idioma), la interfaz
        // y Vuetify lo toman antes de resolver la página nueva (i18n/idiomaPorNavegacion.js).
        seguirIdiomaEnNavegaciones(router, (pagina) => {
            idiomaDeAcceso(pagina);
            const lang = languageFromPage(pagina);
            if (lang) {
                setCurrentLanguage(lang);
                fijarIdioma(lang);
            }
            applyVuetifyLocale(vuetify.locale, lang);
        });

        const montar = () => createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(vuetify)
            .use(MotionPlugin)
            .component('QuillEditor', QuillEditor)
            .mount(el);

        // En español fijarIdioma devuelve null y se monta en este mismo instante. En otro idioma se monta cuando llegan
        // los diccionarios de la primera página (o a los 4 s, en español si no llegaron).
        const espera = fijarIdioma(userLang);
        return espera ? espera.then(montar) : montar();
    },
    progress: {
        color: 'rgb(var(--v-theme-primary))',
    },
});

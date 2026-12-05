import { resolveLanguage } from './config.js';

// Idioma de los textos propios de Vuetify (pies de tabla, «sin datos», paginación…).
// Vuetify 3 lee `locale.locale` y `locale.fallback` (no `defaultLocale`/`fallbackLocale`,
// que eran de Vuetify 2): con esas llaves viejas corría en inglés.
// El idioma del usuario llega como `page.props.locale.language` (HandleInertiaRequests).
export const VUETIFY_DEFAULT_LOCALE = 'es';

export function vuetifyLocaleFor(language, available = [VUETIFY_DEFAULT_LOCALE]) {
    const lang = resolveLanguage(language);
    return available.includes(lang) ? lang : VUETIFY_DEFAULT_LOCALE;
}

export function languageFromPage(page) {
    return page?.props?.locale?.language;
}

// Aplica el idioma a la instancia de Vuetify (createVuetify(...).locale).
export function applyVuetifyLocale(localeInstance, language) {
    if (!localeInstance?.current) return VUETIFY_DEFAULT_LOCALE;
    const available = Object.keys(localeInstance.messages?.value || {});
    const lang = vuetifyLocaleFor(language, available);
    if (localeInstance.current.value !== lang) {
        localeInstance.current.value = lang;
    }
    return lang;
}

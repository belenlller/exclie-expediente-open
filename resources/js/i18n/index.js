import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import es from './portal/es'
import en from './portal/en'
import fr from './portal/fr'
import ja from './portal/ja'
import ko from './portal/ko'

// Capa i18n ligera del portal (F0 PLAN_ASIA): sin dependencias nuevas.
// El idioma viene del share de Inertia (locale.language = preferred_language
// del usuario). Fallback: es (idioma fuente). Llave inexistente → la llave
// misma (visible en QA, nunca rompe la UI).
const dictionaries = { es, en, fr, ja, ko }

// t() atado a un idioma fijo (páginas públicas sin usuario: el idioma
// viene del recurso, p. ej. instrument.language del cuestionario).
export function tFor(lang) {
  return function t(key) {
    const dict = dictionaries[lang] || dictionaries.es
    return dict[key] ?? dictionaries.es[key] ?? key
  }
}

export function useT() {
  const page = usePage()
  const lang = computed(() => page.props.locale?.language || 'es')

  function t(key) {
    const dict = dictionaries[lang.value] || dictionaries.es
    return dict[key] ?? dictionaries.es[key] ?? key
  }

  return { t, lang }
}

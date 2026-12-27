import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { resolveLanguage, resolveRegion, setCurrentLanguage, t as translateByKey } from '@/i18n/config';
import { trIdioma, trIdiomaEn, trPluralIdioma } from '@/i18n/interfaz/index.js';

export function useLocale() {
    const page = usePage();

    const language = computed(() => resolveLanguage(page.props.locale?.language));
    const region = computed(() => resolveRegion(page.props.locale?.region));
    const regionsEnabled = computed(() => Boolean(page.props.locale?.regionsEnabled));

    const t = (key, fallback = '') => translateByKey(key, language.value, fallback);
    // tr('Guardar'), tr`${n} resultados` o tr('Paciente {0} de {1}', [i, n]) (tools/i18n/MECANISMO.md).
    const tr = (text, ...resto) => trIdioma(text, language.value, ...resto);
    // Con contexto, para una palabra con dos sentidos: trEn('dietas')('Recetas'), trEn('duracion')`${n} años`.
    const porContexto = new Map();
    const trEn = (contexto) => {
        let f = porContexto.get(contexto);
        if (!f) {
            f = (text, ...resto) => trIdiomaEn(contexto, text, language.value, ...resto);
            porContexto.set(contexto, f);
        }
        return f;
    };
    // Plural por frase completa: trPlural(n, '{0} archivo', '{0} archivos') (tools/i18n/MECANISMO.md, «Plurales»).
    const trPlural = (n, uno, varios, opciones) => trPluralIdioma(language.value, n, uno, varios, opciones);

    const syncLanguage = () => {
        setCurrentLanguage(language.value);
    };

    return {
        language,
        region,
        regionsEnabled,
        t,
        tr,
        trEn,
        trPlural,
        syncLanguage,
    };
}

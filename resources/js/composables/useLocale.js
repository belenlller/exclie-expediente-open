import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { resolveLanguage, resolveRegion, setCurrentLanguage, t as translateByKey, tr as translatePhrase } from '@/i18n/config';

export function useLocale() {
    const page = usePage();

    const language = computed(() => resolveLanguage(page.props.locale?.language));
    const region = computed(() => resolveRegion(page.props.locale?.region));
    const regionsEnabled = computed(() => Boolean(page.props.locale?.regionsEnabled));

    const t = (key, fallback = '') => translateByKey(key, language.value, fallback);
    const tr = (text) => translatePhrase(text, language.value);

    const syncLanguage = () => {
        setCurrentLanguage(language.value);
    };

    return {
        language,
        region,
        regionsEnabled,
        t,
        tr,
        syncLanguage,
    };
}

/**
 * Helpers puros del motor de cuestionarios clínicos (escalas y puntos de inicio).
 *
 * Compartidos por el form de la doctora (QuestionnaireForm.vue dentro de la consulta) y
 * por la página pública del magic link. Sin estado, sin DB, sin scorer:
 * el PUNTAJE BRUTO lo calcula el servidor. Frontera de licencia: aquí solo presentación.
 */

/** Escalas de tamizaje de salud mental, localizadas (PLAN_ASIA §2). */
const FREQ4 = {
    es: ['Para nada', 'Varios días', 'Más de la mitad de los días', 'Casi todos los días'],
    ko: ['전혀 없음', '며칠 동안', '절반 이상', '거의 매일'],
    ja: ['全くない', '数日', '半分以上', 'ほとんど毎日'],
    en: ['Not at all', 'Several days', 'More than half the days', 'Nearly every day'],
};
const K6SCALE = {
    es: ['Nunca', 'Un poco', 'A veces', 'La mayor parte del tiempo', 'Todo el tiempo'],
    ko: ['전혀 없음', '조금', '때때로', '대부분', '항상'],
    ja: ['全くない', '少しだけ', 'ときどき', 'たいてい', 'いつも'],
    en: ['None of the time', 'A little', 'Some of the time', 'Most of the time', 'All of the time'],
};

/** Opciones de respuesta por tipo de escala del ítem (language del instrumento). */
export function optionsFor(scale, language = 'es') {
    if (scale === 'yes_no') {
        return [{ v: 2, label: 'Sí' }, { v: 0, label: 'No' }];
    }
    if (scale === 'problem') {
        return [{ v: 2, label: 'Frecuente' }, { v: 1, label: 'A veces' }, { v: 0, label: 'Nunca' }];
    }
    if (scale === 'freq4') {
        const L = FREQ4[language] || FREQ4.es;
        return L.map((label, v) => ({ v, label }));
    }
    if (scale === 'k6') {
        const L = K6SCALE[language] || K6SCALE.es;
        return L.map((label, v) => ({ v, label }));
    }
    return [{ v: 2, label: 'General' }, { v: 1, label: 'A veces' }, { v: 0, label: 'Nunca' }];
}

/**
 * Ítem de inicio sugerido para un subdominio según la edad del sujeto.
 * En traslape de bandas, la última banda coincidente gana (consistente con el scorer).
 */
export function suggestedStart(subdomain, age) {
    const points = subdomain.start_points || [];
    let resolved = points.length ? points[0].start_item : 1;
    if (age === null || age === undefined) return resolved;
    for (const band of points) {
        const min = band.age_min ?? 0;
        const max = band.age_max ?? null;
        if (age >= min && (max === null || age <= max)) {
            resolved = band.start_item;
        }
    }
    return resolved;
}

/** Agrupa los subdominios del instrumento por dominio para presentación. */
export function groupByDomain(instrument) {
    if (!instrument) return [];
    const map = new Map();
    for (const sd of instrument.subdomains) {
        if (!map.has(sd.domain_code)) {
            map.set(sd.domain_code, { code: sd.domain_code, name: sd.domain_name, subdomains: [] });
        }
        map.get(sd.domain_code).subdomains.push(sd);
    }
    return [...map.values()];
}

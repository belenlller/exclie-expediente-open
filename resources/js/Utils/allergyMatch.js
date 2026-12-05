/**
 * Coincidencia medicamento ↔ alergia (aviso NO bloqueante al recetar).
 * Espejo de App\Domain\Clinical\Services\PatientAllergyStatusService::matchTerms():
 * el backend ya manda `match_terms` de las alergias registradas; aquí se expanden las que el médico
 * escribe en la misma consulta usando las familias farmacológicas que manda el backend.
 */

export function normalizeText(text) {
    return String(text || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/\s+/g, ' ')
        .trim();
}

const STOP = new Set(['alergia', 'alergias', 'medicamento', 'medicamentos', 'tabletas', 'acido']);

export function termsForAllergens(allergens, families = []) {
    const terms = new Set();
    for (const allergen of allergens || []) {
        const norm = normalizeText(allergen);
        if (!norm) continue;
        terms.add(norm);
        norm.split(/[\s,;/-]+/).filter((w) => w.length >= 5).forEach((w) => terms.add(w));
        for (const members of families || []) {
            if (members.some((m) => norm.includes(m) || (norm.length >= 5 && m.includes(norm)))) {
                members.forEach((m) => terms.add(m));
            }
        }
    }

    return [...terms].filter((t) => t.length >= 4 && !STOP.has(t));
}

function escapeRegex(s) {
    return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * @param {string} medicationText  nombre comercial + principio activo
 * @param {Array<{allergen: string, terms: string[]}>} allergyEntries
 * @returns {string[]} alérgenos que coinciden
 */
export function medicationAllergyConflicts(medicationText, allergyEntries) {
    const hay = normalizeText(medicationText);
    if (!hay) return [];
    const hits = [];
    for (const entry of allergyEntries || []) {
        if (entry.terms.some((t) => new RegExp(`\\b${escapeRegex(t)}`).test(hay))) {
            hits.push(entry.allergen);
        }
    }

    return [...new Set(hits)];
}

/**
 * Entradas {allergen, terms} a partir del estado del backend + lo escrito en la consulta.
 */
export function buildAllergyEntries(allergyState, typedAllergies = []) {
    const families = allergyState?.families || [];
    const entries = [];
    for (const a of allergyState?.allergies || []) {
        entries.push({ allergen: a.allergen, terms: termsForAllergens([a.allergen], families) });
    }
    for (const a of typedAllergies || []) {
        if (a?.allergen && String(a.allergen).trim()) {
            entries.push({ allergen: a.allergen, terms: termsForAllergens([a.allergen], families) });
        }
    }

    return entries;
}

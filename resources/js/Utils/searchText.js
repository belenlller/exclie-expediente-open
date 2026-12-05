// Filtros de texto en el navegador para listas chicas que ya llegaron completas.
// Ignoran mayúsculas y acentos, igual que el servidor (collation utf8mb4_unicode_ci): «jose»
// encuentra «José» y «Gomez» encuentra «Gómez». Lo que puede no caber en la página va al
// servidor (useServerSearch), no aquí.

const DIACRITICS = /[̀-ͯ]/g

/** Texto sin acentos, en minúsculas y sin espacios en las orillas. */
export function normalizeSearchText(value) {
    if (value === null || value === undefined) return ''
    return String(value).normalize('NFD').replace(DIACRITICS, '').toLowerCase().trim()
}

/**
 * ¿Alguno de los valores contiene el término? Con varias palabras, cada una debe aparecer en
 * algún valor (como la búsqueda del servidor). Término vacío: siempre verdadero.
 */
export function matchesSearch(query, ...values) {
    const tokens = normalizeSearchText(query).split(/\s+/).filter(Boolean)
    if (tokens.length === 0) return true
    const haystack = values.flat().map(normalizeSearchText)
    return tokens.every((token) => haystack.some((text) => text.includes(token)))
}

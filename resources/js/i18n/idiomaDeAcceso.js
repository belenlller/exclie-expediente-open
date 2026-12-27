// Idioma de las pantallas de acceso (inicio de sesión, segundo paso, contraseñas, registro), antes de que haya sesión
// Sin sesión el servidor no sabe el idioma de nadie y manda
// español; con el navegador en japonés, o después de haber usado Exclie en japonés, la pantalla de acceso salía en
// español y con las normas de México al pie.
//
// Cómo se decide, en este orden:
//   1. El idioma de la cuenta que ya escribió su contraseña (segundo paso: lo manda el servidor en `idioma_de_la_cuenta`).
//   2. El último idioma con el que se usó Exclie en este navegador (se guarda al entrar; `exclie-idioma`).
//   3. El idioma preferido del navegador, solo si es uno con las pantallas de acceso traducidas (hoy, japonés).
//   Si nada de eso aplica, el del servidor (español), como siempre.
// Solo cambia idiomas con pantallas de acceso traducidas (IDIOMAS_DE_ACCESO) o el español: un navegador en inglés de
// México sigue viendo exactamente lo de antes.

export const LLAVE_IDIOMA = 'exclie-idioma'
export const IDIOMAS_DE_ACCESO = ['ja']

const aceptable = (l) => l === 'es' || IDIOMAS_DE_ACCESO.includes(l)

export function esPantallaDeAcceso(pagina) {
    return !pagina?.props?.auth?.user && typeof pagina?.component === 'string' && pagina.component.startsWith('V2/Auth/')
}

/** @returns {string|null} el idioma de la pantalla de acceso, o null para dejar el del servidor */
export function idiomaParaAcceso({ cuenta = null, guardado = null, navegador = [] } = {}) {
    for (const l of [cuenta, guardado]) {
        if (typeof l === 'string' && aceptable(l)) return l
    }
    const primero = String((Array.isArray(navegador) ? navegador[0] : navegador) || '').toLowerCase().split('-')[0]
    return IDIOMAS_DE_ACCESO.includes(primero) ? primero : null
}

/**
 * Ajusta la página que llega (la inicial o la de cada navegación) antes de pintarla: con sesión guarda su idioma; en
 * una pantalla de acceso, le pone el idioma decidido arriba en `props.locale.language`, que leen todas las piezas
 * (interfaz, Vuetify, useLocale, portal). Devuelve el idioma que puso o null.
 *
 * @param {object} pagina
 * @param {{ leer: () => string|null, guardar: (l: string) => void, navegador: string[] }} entorno
 */
export function ajustarIdiomaDeLaPagina(pagina, entorno) {
    const locale = pagina?.props?.locale
    if (!locale) return null
    if (pagina.props.auth?.user) {
        if (aceptable(locale.language)) entorno.guardar(locale.language)
        return null
    }
    if (!esPantallaDeAcceso(pagina)) return null
    const idioma = idiomaParaAcceso({
        cuenta: pagina.props.idioma_de_la_cuenta ?? null,
        guardado: entorno.leer(),
        navegador: entorno.navegador,
    })
    if (!idioma || idioma === locale.language) return null
    pagina.props.locale = { ...locale, language: idioma }
    return idioma
}

/** Entorno real del navegador (localStorage puede fallar en modo privado: entonces no se guarda nada). */
export function entornoDelNavegador() {
    return {
        leer: () => {
            try { return window.localStorage.getItem(LLAVE_IDIOMA) } catch { return null }
        },
        guardar: (l) => {
            try { window.localStorage.setItem(LLAVE_IDIOMA, l) } catch { /* sin almacenamiento */ }
        },
        navegador: (typeof navigator !== 'undefined' && (navigator.languages?.length ? navigator.languages : [navigator.language])) || [],
    }
}

// Idioma de la pestaña en cada navegación de Inertia.
//
// Antes el idioma solo se fijaba en el evento `navigate`, que Inertia dispara DESPUÉS de resolver y pintar la página
// nueva. Al entrar (inicio de sesión), al cambiar de cuenta o al cambiar de idioma, la primera pantalla se resolvía con
// el idioma anterior: `conTextos` no esperaba los diccionarios y las plantillas se pintaban en español hasta recargar.
// Además `navigate` no se dispara cuando la página nueva tiene la misma dirección (Inertia la toma como `replace`).
//
// Ahora el idioma se fija en `beforeUpdate`, que Inertia dispara con la página nueva justo antes de resolver su
// componente (Response.setPage → fireBeforeUpdateEvent → page.set → resolve): `conTextos` ya ve el idioma nuevo y espera
// sus diccionarios antes de pintar. `navigate` se queda para el botón «atrás» del navegador, que no pasa por
// `beforeUpdate`. En español `fijarIdioma` no descarga nada, así que para quien usa español nada cambia.

/**
 * @param {{ on: (evento: string, fn: (e: any) => void) => any }} router  el router de Inertia
 * @param {(pagina: object|undefined) => void} aplicar  fija el idioma de esa página (interfaz, config y Vuetify)
 */
export function seguirIdiomaEnNavegaciones(router, aplicar) {
    router.on('beforeUpdate', (evento) => aplicar(evento?.detail?.page));
    router.on('navigate', (evento) => aplicar(evento?.detail?.page));
}

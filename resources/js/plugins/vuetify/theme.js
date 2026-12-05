// Tema de Exclie: sereno, claro, ligero, confiable (28-nov-2026).
// Referencia visual: la muestra de interfaz aprobada por el responsable del producto.
//
// Reglas del tema:
// - Fondo blanco y un solo color de acento (verde azulado). `primary` es el tono fuerte de la muestra (#087A70):
//   es el que se usa para texto y para botones con texto blanco, porque el acento claro (#0B8F83) no llega a 4.5:1
//   sobre blanco (3.98). El claro queda como `accent` para trazos, anillos de foco y gráficas, nunca para texto.
// - `secondary` y `tertiary` son grises pizarra: no agregan otro color a la pantalla.
// - El rojo (`error`) se reserva para alertas. `success`, `warning` e `info` son tonos apagados con contraste AA
//   sobre blanco y sobre su propio fondo tonal (activated-opacity 0.10).
// - Elevación mínima: las sombras del tema son suaves; las tarjetas usan borde fino en lugar de sombra.
// Contrastes medidos (WCAG 2.x): primary/blanco 5.21, primary sobre su tono 4.55, on-surface-variant/blanco 5.41,
// error/blanco 5.44, success/blanco 5.75, warning/blanco 5.43, info/blanco 6.13. En oscuro, todos por encima de 5.

// Este archivo solo trae datos (se prueba con node --test tests/js/temaExclie.test.mjs). Los estilos globales que el
// tema no puede expresar viven en resources/css/exclie-tema.css y los importa defaults.js.

export default {
  themes: {
    light: {
      dark: false,
      colors: {
        // Acento (tono fuerte de la muestra)
        'primary': '#087A70',
        'on-primary': '#FFFFFF',
        'primary-container': '#E6F4F2',
        'on-primary-container': '#065F57',
        // Acento claro: solo trazos, anillos de foco, barras de gráficas
        'accent': '#0B8F83',
        'on-accent': '#FFFFFF',

        // Neutros (antes cian y naranja): un solo color de acento en pantalla
        'secondary': '#5E6C76',
        'on-secondary': '#FFFFFF',
        'secondary-container': '#F3F5F7',
        'on-secondary-container': '#17232B',
        'tertiary': '#3F4E58',
        'on-tertiary': '#FFFFFF',
        'tertiary-container': '#EEF2F4',
        'on-tertiary-container': '#17232B',

        // Estados
        'info': '#2F6690',
        'on-info': '#FFFFFF',
        'success': '#2B7349',
        'on-success': '#FFFFFF',
        'warning': '#9A5B00',
        'on-warning': '#FFFFFF',
        'error': '#C0392B',
        'on-error': '#FFFFFF',
        'error-container': '#FDECEA',
        'on-error-container': '#8E2A20',

        // Superficies
        'background': '#FFFFFF',
        'on-background': '#17232B',
        'surface': '#FFFFFF',
        'on-surface': '#17232B',
        'surface-bright': '#FFFFFF',
        'surface-light': '#F3F5F7',
        'surface-variant': '#F3F5F7',
        'on-surface-variant': '#5E6C76',

        // Líneas
        'outline': '#8A97A0',
        'outline-variant': '#E8ECEF',

        // Marco: barra lateral apenas más gris que el contenido
        'sidebar': '#FAFBFC',

        // Compatibilidad con el esquema anterior (Velora)
        'skin-bordered-background': '#FAFBFC',
        'skin-bordered-surface': '#FFFFFF',
      },
      variables: {
        // Líneas: #3E6A85 al 12 % sobre blanco da #E8EDF0, la «línea» de la muestra
        'border-color': '#3E6A85',
        'border-opacity': 0.12,
        'high-emphasis-opacity': 1,
        // Texto secundario: tinta al 68 % sobre blanco = #61696F, 5.59:1
        'medium-emphasis-opacity': 0.68,
        'disabled-opacity': 0.4,
        'idle-opacity': 0.04,
        'hover-opacity': 0.04,
        'focus-opacity': 0.1,
        'selected-opacity': 0.08,
        // Fondo de lo activo y de lo tonal (el «acento suave» de la muestra)
        'activated-opacity': 0.1,
        'pressed-opacity': 0.1,
        'dragged-opacity': 0.08,
        'theme-kbd': '#F3F5F7',
        'theme-on-kbd': '#5E6C76',
        'theme-code': '#F3F5F7',
        'theme-on-code': '#17232B',
        'table-header-color': '#5E6C76',
        'scrollbar-thumb': '#D5DCE1',
        'overlay-scrim-background': '#17232B',
        'overlay-scrim-opacity': 0.28,

        // Sombras suaves (la «sombra» de la muestra) para lo que flota: menús y diálogos
        'shadow-key-umbra-opacity': 'rgba(23, 35, 43, 0.06)',
        'shadow-key-penumbra-opacity': 'rgba(23, 35, 43, 0.05)',
        'shadow-key-ambient-opacity': 'rgba(23, 35, 43, 0.04)',
      },
    },
    dark: {
      dark: true,
      colors: {
        // Acento en oscuro: el mismo verde azulado, más claro para leerse sobre fondo oscuro (7.38:1)
        'primary': '#3FB8AA',
        'on-primary': '#04201D',
        'primary-container': '#0E3A36',
        'on-primary-container': '#8FE0D5',
        'accent': '#3FB8AA',
        'on-accent': '#04201D',

        'secondary': '#93A3AE',
        'on-secondary': '#11181D',
        'secondary-container': '#1B252C',
        'on-secondary-container': '#E3EAEE',
        'tertiary': '#B4C1CA',
        'on-tertiary': '#11181D',
        'tertiary-container': '#222D35',
        'on-tertiary-container': '#E3EAEE',

        'info': '#7FB3D5',
        'on-info': '#0B1F2D',
        'success': '#6FCF97',
        'on-success': '#0B2416',
        'warning': '#F2B25C',
        'on-warning': '#2B1A00',
        'error': '#F28B82',
        'on-error': '#3B0A06',
        'error-container': '#4A1A16',
        'on-error-container': '#FBD5D1',

        'background': '#11181D',
        'on-background': '#E3EAEE',
        'surface': '#11181D',
        'on-surface': '#E3EAEE',
        'surface-bright': '#18222A',
        'surface-light': '#1B252C',
        'surface-variant': '#1B252C',
        'on-surface-variant': '#A9B6BF',

        'outline': '#5C6B75',
        'outline-variant': '#25313A',

        // En oscuro la barra lateral es apenas más oscura que el contenido
        'sidebar': '#0D1317',

        'skin-bordered-background': '#0D1317',
        'skin-bordered-surface': '#11181D',
      },
      variables: {
        'border-color': '#C9D6DE',
        'border-opacity': 0.12,
        'high-emphasis-opacity': 1,
        'medium-emphasis-opacity': 0.72,
        'disabled-opacity': 0.45,
        'idle-opacity': 0.08,
        'hover-opacity': 0.05,
        'focus-opacity': 0.12,
        'selected-opacity': 0.1,
        'activated-opacity': 0.14,
        'pressed-opacity': 0.14,
        'dragged-opacity': 0.08,
        'theme-kbd': '#1B252C',
        'theme-on-kbd': '#A9B6BF',
        'theme-code': '#1B252C',
        'theme-on-code': '#E3EAEE',
        'table-header-color': '#A9B6BF',
        'scrollbar-thumb': '#33414B',
        'overlay-scrim-background': '#000',
        'overlay-scrim-opacity': 0.5,

        'shadow-key-umbra-opacity': 'rgba(0, 0, 0, 0.28)',
        'shadow-key-penumbra-opacity': 'rgba(0, 0, 0, 0.2)',
        'shadow-key-ambient-opacity': 'rgba(0, 0, 0, 0.16)',
      },
    },
    // Pantallas de acceso (login, registro, activación): mismo lenguaje visual que la landing
    // (Landing Page/src/styles/tokens.css, oklch convertidos a sRGB). 2026-10-19.
    exclieNight: {
      dark: true,
      colors: {
        'background': '#080D11',
        'on-background': '#F1F6F6',
        'surface': '#0F1519',
        'on-surface': '#F1F6F6',
        'surface-bright': '#121A1E',
        'surface-variant': '#121A1E',
        'on-surface-variant': '#BEC6C6',
        'primary': '#47C496',
        'on-primary': '#030609',
        'primary-container': '#003E2A',
        'on-primary-container': '#65DFAF',
        'secondary': '#65DFAF',
        'on-secondary': '#030609',
        'outline': '#464F52',
        'outline-variant': '#232A2E',
        'error': '#FF8A80',
        'on-error': '#030609',
        'info': '#80D8FF',
        'success': '#47C496',
        'warning': '#FFD180',
      },
    },
  },
}

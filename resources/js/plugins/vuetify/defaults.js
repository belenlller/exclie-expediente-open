// Valores por omisión de los componentes de Vuetify para el tema sereno de Exclie (28-nov-2026).
// Solo se usan propiedades que ya usa el propio repo y que existen en Vuetify 3.11.8 (la versión de producción).
// Una página que pasa su propio valor (variant, color, density...) sigue mandando: esto solo cambia lo que no se dijo.
// Lo que una propiedad no puede expresar (mayúsculas, radios, borde fino de tarjetas, foco, movimiento) vive en
// resources/css/exclie-tema.css, que se importa aquí porque app-v2.js ya carga este módulo después de los estilos de
// Vuetify (así esas reglas ganan a igual especificidad) y app-v2.js no se tocó en este cambio. Si algún día se importa
// desde app-v2.js, quitar esta línea.
import '../../../css/exclie-tema.css';

export default {
  // Botones planos: sin sombra. El color por omisión sigue siendo el acento para no apagar las acciones principales
  // que hoy no declaran color; las mayúsculas y la forma redondeada se quitan en exclie-tema.css.
  VBtn: {
    variant: 'flat',
    color: 'primary',
  },
  // Tarjetas planas; el borde fino y el radio amplio los pone exclie-tema.css, para respetar `rounded` y `border`
  // cuando la página los declara.
  VCard: {
    variant: 'flat',
  },
  VTextField: {
    variant: 'outlined',
    density: 'comfortable',
    color: 'primary',
  },
  VTextarea: {
    variant: 'outlined',
    density: 'comfortable',
    color: 'primary',
  },
  VSelect: {
    variant: 'outlined',
    density: 'comfortable',
    color: 'primary',
  },
  VAutocomplete: {
    variant: 'outlined',
    density: 'comfortable',
    color: 'primary',
  },
  VCombobox: {
    variant: 'outlined',
    density: 'comfortable',
    color: 'primary',
  },
  VFileInput: {
    variant: 'outlined',
    density: 'comfortable',
    color: 'primary',
  },
  VCheckbox: {
    color: 'primary',
  },
  VRadio: {
    color: 'primary',
  },
  VSwitch: {
    color: 'primary',
  },
  // Chips discretos: tono suave del color, nunca relleno fuerte.
  VChip: {
    variant: 'tonal',
  },
  // Avisos en tono suave (casi todo el repo ya lo declara así).
  VAlert: {
    variant: 'tonal',
  },
  // Tablas ligeras: el renglón se ilumina al pasar el ratón; el encabezado discreto lo pone exclie-tema.css.
  VDataTable: {
    hover: true,
  },
  VDataTableServer: {
    hover: true,
  },
  VList: {
    density: 'comfortable',
  },
  VTooltip: {
    location: 'top',
    scrim: false,
  },
  VDialog: {
    scrollStrategy: 'block',
  },
}

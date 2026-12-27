# Idioma de la interfaz: cómo traducir un área

Guía para pasar a otro idioma (japonés primero) una pantalla del médico o de administración. Para quien usa español
nada cambia, y eso se comprueba con pruebas en cada paso.

## Cómo funciona

- La llave de cada traducción es la frase en español tal como la registra `tools/i18n/catalogo.json`: espacios
  colapsados y huecos como `{0}`, `{1}`… No hay llaves inventadas: si falta una traducción se ve el español.
- Plantillas `.vue`: al compilar, `resources/js/i18n/interfaz/compilar/plantilla.js` envuelve en la traducción el texto
  estático (tipo a), los atributos de texto (`label="…"`, tipo b) y las cadenas que se muestran tal cual dentro de
  `{{ }}`, `:label`, `:title`, `v-text` o `v-tooltip` (parte del tipo c: la hoja de un `?:`, `||`, `??` o `+`). Lo hace
  solo en archivos de un área que ya tiene diccionario propio y solo con frases que tienen traducción. El resto compila
  exactamente igual que antes.
- `<script>` y `.js` (tipo d y el resto del c): se envuelven a mano con `tr()`, `trEn()` o `trPlural()`.
- Diccionarios: `resources/js/i18n/interfaz/diccionarios/<idioma>/<área>.js` y `<idioma>/comun.js`. Vite parte cada uno
  en su propio archivo. En español no se descarga ninguno; en otro idioma se bajan `comun` y los de las áreas que la
  página importa, antes de pintarla (máximo 4 s; si no llegan, sale en español).
- Una frase puede tener, además de su traducción general, traducciones por **contexto** (sección «Palabras con dos
  sentidos»). Se busca primero en el contexto, luego la general y si no hay, queda el español.
- Cambio de idioma sin recargar (al entrar, al cambiar de cuenta o de idioma): `app-v2.js` fija el idioma en el evento
  `beforeUpdate` de Inertia, antes de resolver la página nueva (`resources/js/i18n/idiomaPorNavegacion.js`), así que la
  primera pantalla ya espera sus diccionarios. Lo que ya estaba montado se vuelve a pintar porque lo pintado en español
  también queda suscrito a los diccionarios (sin cambiar el texto). Lo que un componente calcula una sola vez al crearse
  (un `tr()` en una constante del `<script setup>`) se queda como estaba hasta que el componente se vuelve a crear.

| Archivo | Qué es |
|---|---|
| `resources/js/i18n/interfaz/index.js` | Ejecución: `tr`, `trEn`, `trPlural`, `__exT`/`__exTEn` (los usa el código compilado), carga por área, regla de espacios |
| `resources/js/composables/useLocale.js` | `tr`, `trEn` y `trPlural` atados al idioma de la página, para componentes |
| `resources/js/i18n/interfaz/TrFrase.js` | Frase con HTML en línea cuyo orden cambia al traducir |
| `resources/js/i18n/interfaz/compilar/` | Transformación de plantillas (con `v-contexto`), complemento de Vite y reglas compartidas con el catálogo |
| `tools/i18n/extraer.mjs` | Catálogo de textos de `.vue`, `.js` y `.ts` (`catalogo.json`, `RESUMEN.md`); cada entrada lleva `ctx` si se pide con contexto |
| `tools/i18n/pendientes.mjs` | Qué falta por idioma y área; `--plantilla` da renglones listos para el diccionario; `--help` |
| `tools/i18n/revisar.mjs` | Revisión de diccionarios, también de los bloques de contexto (la corre `tests/js/i18nDiccionarios.test.mjs`) |
| `tools/i18n/verificar-envolturas.mjs` | Comprueba que un cambio a mano solo envolvió textos y que en español pinta igual |
| `tools/i18n/arnes.mjs` | Arnés de las pruebas: compila y pinta una plantilla real sin correr su `<script>`; con `condiciones: false` respeta los `v-if` y pinta con los valores que se le den (condición de país) |
| `tools/i18n/notacion-ja.mjs` | Pasada de notación del japonés (puntos suspensivos, paréntesis y signos de ancho completo, rangos con 〜, espacios); `--escribir` corrige y `revisar.mjs` da error si algo queda sin normalizar |

## Pasos para traducir un área

El área es la carpeta de primer nivel del catálogo (`Pages/Patients`, `Components/Clinical`…); su diccionario se llama
como dice la columna «Diccionario» de `pendientes.mjs` (`pages-patients.js`).

1. Genera el catálogo: `node tools/i18n/extraer.mjs` (escribe `catalogo.json` y `RESUMEN.md`, que no se versionan).
2. Mira qué falta: `node tools/i18n/pendientes.mjs --idioma ja --area "Pages/Clinical"` (o `--archivo <ruta>`;
   `--help` explica las opciones). Lo marcado «falta envolver con tr()» necesita el paso 3; lo demás se envuelve solo al
   compilar. Lo que dice «ya traducida en otra-área.js» se mueve a `comun.js` (paso 4).
3. Envuelve en el código solo los textos que se muestran (reglas de abajo). Marca el sentido de las palabras que tienen
   dos (sección siguiente) y rehace los plurales armados con sufijo (sección «Plurales»). Después corre
   `node tools/i18n/verificar-envolturas.mjs --base <commit de partida>`: debe decir «solo envolturas» en cada archivo e
   «IGUAL» en cada plantilla; cualquier otro cambio se justifica uno por uno en el commit.
4. Regenera el catálogo y pide la plantilla:
   `node tools/i18n/pendientes.mjs --idioma ja --area "Pages/Clinical" --plantilla`. Cada bloque dice a qué archivo va
   (`<área>.js` si la frase solo se usa en esa área, `comun.js` si se usa en dos o más o si ya estaba traducida en otra
   área; en ese caso trae esa traducción y dice de dónde borrarla). Las frases con contexto salen dentro de su bloque
   `'@contexto': { … }`. Si el archivo del área no existe, créalo con este encabezado (crearlo es lo que hace entrar al
   área):

   ```js
   // 日本語はAI翻訳で、継続的に改善しています。
   // Idioma «ja», área «pages-clinical»: Pages/V2/Clinical/.
   // Llave: la frase en español tal como la registra tools/i18n/catalogo.json (tools/i18n/MECANISMO.md).
   export default {
       // los renglones que dio --plantilla, ya traducidos
   };
   ```

   **Al entrar un área, las traducciones de `comun.js` se le aplican solas**: todo texto de sus plantillas cuya llave ya
   esté en `comun.js` sale traducido desde ese momento, con la traducción general. Revisa en `pendientes.mjs --area` y en
   el pintado de tus pantallas las palabras de la tabla de contextos (abajo): si en tu área tienen el otro sentido,
   márcalo con `v-contexto` antes de crear el archivo.
5. Traduce con un solo término por concepto:
   etiquetas en frase nominal, mensajes en です・ます, puntuación de ancho completo (、。「」（）：), cifras de medio ancho,
   «Entendido» = 承知いたしました. Conserva los huecos `{0}`: pueden cambiar de lugar, no de número.
6. `node tools/i18n/revisar.mjs` debe dar 0 errores. Si se queja de notación del japonés, corre
   `node tools/i18n/notacion-ja.mjs --escribir` (sin opción solo lista lo que cambiaría).
7. Pruebas: `node --test tests/js/*.test.mjs`. Las del idioma son `i18nInterfaz`, `i18nEquivalencia` (todas las
   plantillas en español idénticas con y sin la transformación, pintando las dos ramas de cada condición),
   `i18nDiccionarios`, `i18nContexto`, `i18nPlural`, `i18nHerramientas`, `i18nArnes` e `i18nJapones` (agrega ahí un caso
   para tu área: archivo, japonés que debe salir y español que ya no). Línea base: fallan solo las 2 de Quill y
   DOMPurify en Chrome, por el entorno.
8. `npm run build` dos veces: el `manifest.json` debe salir idéntico.
9. Commit pequeño con lo anterior.

## Reglas para envolver

- Solo se traduce lo que ve el usuario. Nunca: el `value` de una lista `{ label, value }` (solo `label: tr('…')`),
  nombres de rol o especialidad que el código compara, llaves de objetos, lo que se manda al servidor, ni los mensajes
  que salen hacia el paciente (por ejemplo el texto prellenado de WhatsApp: va en el idioma del paciente, no del médico).
- En componentes: `const { tr } = useLocale();` (con `trEn` y `trPlural` si los usa). En un `.js` sin componente:
  `import { tr } from '@/i18n/interfaz/index.js'` (o con ruta relativa, como hacen los `.js` de `Components/V2`).
- Dónde llamarlo: en la plantilla, en un `computed` o en una función, o al definir datos dentro de `<script setup>` (corre
  al crear el componente, con los diccionarios ya cargados). Nunca en un `<script>` normal ni fuera del componente:
  corre al cargar el módulo, antes de saber el idioma. En componentes que se cargan con `defineAsyncComponent`, solo en
  `computed` o en la plantilla.
- Huecos: `` tr`${n} resultados` `` (preferido: en español da exactamente lo mismo que la plantilla de JavaScript
  original) o `tr('Paciente {0} de {1}', [i, n])`. Lo de adentro de `${}` es un valor: no pasa por `tr` (si es un texto
  que se muestra, envuélvelo aparte: `` tr`Hola ${tr(nombre)}` ``).
- HTML en línea: si el orden de los pedazos funciona en japonés, cada pedazo es su propia llave y no hay que tocar nada.
  Si no, se reescribe con `TrFrase` (ejemplo en `Pages/V2/Patients/Index.vue`, frase del CURP):
  `<TrFrase texto="Se genera un {0} a partir…"><template #0><strong>{{ tr('candidato') }}</strong></template></TrFrase>`.
  Conserva en `texto` los espacios de los extremos que dejaba la plantilla. Nunca `v-html` con una traducción.
- Si un texto nombra un botón de otro componente que todavía no se traduce, la traducción lo cita en español
  (ejemplo: 「Validar RENAPO」), para que coincida con lo que se ve.

### Casos que la transformación no envuelve sola

- **Valores por omisión de `defineProps`** (`placeholder: { default: 'Buscar...' }`, `withDefaults`, o
  `const { titulo = 'X' } = defineProps()`): el catálogo los registra, pero `tr()` no puede ir ahí (se evalúa al cargar
  el módulo). Se traduce donde se pinta: `:placeholder="tr(placeholder)"`. Lo que mande quien usa el componente también
  pasa por `tr`; si ya viene traducido o no tiene llave, sale igual.
- **Mapas en `{{ }}`**: `{{ { activo: 'Activo', baja: 'Baja' }[estado] }}` no es una hoja de `?:`/`||`/`??`/`+`, así que
  no se envuelve sola. Se escribe `{{ tr({ activo: 'Activo', baja: 'Baja' }[estado]) }}` o se pasa a un `computed`.
- **Listas armadas al cargar el módulo** (`const ESENCIALES = [{ id, etiqueta: 'Motivo' }]` en un `.js`, o `catalog.js`):
  se quedan en español y se traducen al entregar, en la función que las usa (`etiquetaApartado` en
  `ConsultaDocumento/consultaDocumento.js`: `trEn('consulta')(apartado.etiqueta)`). El catálogo ve el literal sin
  envolver: `pendientes` lo marca «falta tr()» aunque se traduzca al entregar.
- **Comparaciones contra el texto mostrado** (`if (item.title === 'Activo')`, `includes('Fórmula')`): al traducir, la
  comparación deja de cumplirse. Compara el valor o la llave, nunca la etiqueta; si no se puede, deja esa etiqueta sin
  traducir y anótalo en el encabezado del diccionario.

## Palabras con dos sentidos (contexto)

Una llave tiene una sola traducción general por idioma, pero puede tener además traducciones por contexto: «Recetas» es
処方箋 en la consulta y レシピ en el módulo de dietas; «Estado» es 状態 (estatus) o 州 (entidad federativa).

**Diccionario.** Un bloque cuyo nombre empieza con `@`, dentro del mismo `export default`:

```js
export default {
    'Recetas': '処方箋',            // general
    '@nutricion': {                 // contexto «nutricion»
        'Recetas': 'レシピ',
    },
};
```

**Código.** El contexto se pide así en los cuatro tipos de texto:

| Tipo | Cómo |
|---|---|
| a, texto de la plantilla | `<h1 v-contexto:nutricion>Recetas</h1>` |
| b, atributo estático | `<v-select label="Estado" v-contexto:entidad />` |
| c, expresión de la plantilla | dentro de un elemento con `v-contexto`, las hojas que se envuelven solas toman el contexto; un `{{ tr('…') }}` explícito no (`tr` no lo recibe): ahí se escribe `{{ trEn('soap')('Objetivo') }}` |
| d, script | `trEn('estatus')('Estado')`, `` trEn('duracion')`${n} años` ``, `trEn('x')('Paciente {0}', [n])`, `trPlural(n, '1 año', '{0} años', { contexto: 'duracion' })` |

- `v-contexto:<nombre>` vale para el elemento y **todo lo que tiene adentro** (atributos, texto y ranuras), hasta otro
  `v-contexto` más adentro. Por eso es barato: en una página entera del módulo de dietas basta con ponerlo en
  `<LayoutV2>` (y en `<Head>` si su título lo necesita). Solo cambian las frases que tienen traducción en ese contexto;
  las demás siguen con la general.
- En la raíz de un `<template>` sin directivas no sirve (Vue lo pinta como `<template>` nativo): va en un elemento o en
  un `<template #ranura>` / `<template v-if>`.
- El nombre: minúsculas, números y guiones, sin valor (`v-contexto:dietas`, no `v-contexto="'dietas'"`). Uno mal escrito
  detiene la compilación. El compilador quita la directiva siempre, también en áreas sin diccionario; si quedara una
  (un archivo de `EXCLUIDOS`), la compilación se detiene.
- En español nada cambia: `trEn(x)` y `__exTEn(x)` devuelven exactamente lo mismo que `tr` y `__exT`
  (`tests/js/i18nContexto.test.mjs`).

**Cuándo traducción general y cuándo solo contextos.** Si un sentido manda en todo el sistema («Anterior» = 前へ de la
paginación, «Presentación» = 剤形, «Dosis» = 用量, «Recetas» = 処方箋, «{0} años» = la edad), va como traducción
general y los otros sentidos por contexto. Si ninguno manda («Motivo», «Estado», «Personal», «Inicio», «Objetivo»), no
hay traducción general: cada aparición lleva su contexto, y una aparición sin contexto se queda en español (visible, y
`pendientes.mjs` la lista), en vez de salir con el otro sentido. El comentario junto a la llave dice cuál es el caso.

**Reglas que comprueba `revisar.mjs`.** Las de siempre, por pareja (contexto, frase): sin traducción vacía, con los
mismos huecos, una sola traducción por idioma, y en el diccionario del área solo si la pareja se pide solo en esa área;
si se pide desde dos o más áreas, va en el bloque del mismo nombre de `comun.js` («una frase compartida vive en
`comun.js`» vale igual para los contextos). Además: una pareja que el código nunca pide con ese contexto es un error, y
un contexto que el código pide y ningún diccionario define también (casi siempre es un nombre mal escrito). El catálogo
registra el contexto de cada aparición en el campo `ctx`.

**Por qué no un diccionario de área que pise a `comun.js`.** Se consideró y se descartó: el `tr()` del script no sabe de
qué área es el código que lo llama, así que la misma palabra saldría con un sentido en la plantilla (que sí lo sabe al
compilar) y con otro en el script del mismo archivo, sin aviso. Y como el navegador junta todos los diccionarios
cargados en uno solo, el sentido de un área se colaría en otra en cuanto el usuario abriera las dos. La marca explícita
cuesta lo mismo (una directiva en la raíz de la página), se ve en el código y funciona igual en los cuatro tipos.

Contextos que existen hoy:

| Contexto | Frases | Dónde |
|---|---|---|
| `consulta` | Motivo = 主訴 | motivo de consulta (Patients/Consultations, ConsultaDocumento, LecturaEvento) |
| `razon` | Motivo = 理由 | motivo de un cambio o ajuste (Consultations/Edit, UserDetailDrawer) |
| `estatus` | Estado = 状態 | estatus (tablas y filtros de administración, Dashboard, cuestionarios, créditos de IA, invitaciones, lo compartido por el paciente, psicología) |
| `entidad` | Estado = 州 | entidad federativa (domicilios, Catalogs) |
| `diagnostico` | Personal = 独自 | diagnóstico propio (DiagnosisManager, Diagnoses, Consultations/Edit) |
| `equipo` | Personal = スタッフ | personal de un cliente (Admin/Clients) |
| `perfil` | Personal = 個人情報 | pestaña de datos personales de Mi perfil (Profile/Edit) |
| `regulacion` | Control = 規制区分 | columna de la categoría de medicamento controlado del país en la receta (PrescriptionManager) |
| `navegacion` | Inicio = ホーム | página de inicio (Dashboard, migas de pan) |
| `horario` | Inicio = 開始 | hora o fecha de inicio (agenda, suscripción) |
| `soap` | Objetivo = 客観的情報 | la O de la nota SOAP («Subjetivo» = 主観的情報 es general) |
| `nutricion` | Objetivo = 目標, Actividad = 活動レベル, Recetas = レシピ, Familia = 食品群, Instrucciones = 作り方, Fórmula = 計算式 | plan nutricional y módulo de dietas |
| `ginecologia` | Ritmo = 月経周期, Presentación = 胎位 | antecedentes y formularios de gineco-obstetricia |
| `cardiologia` | Ritmo = 調律 | ECG (InternalCardioVisual) |
| `pediatria` | Fórmula = 人工栄養 | alimentación del lactante |
| `antojo` | Mixto = 両方 | antojos de DietaBlock (la general 併用 es el plan combinado) |
| `bitacora` | Actividad = 操作ログ | pestaña de actividad de administración |
| `pago` | Referencia = 参照番号 | referencia de un pago (Admin/Clients) |
| `envio` | Referencia = 紹介 («Contrarreferencia» = 逆紹介 es general) | envío de un paciente a otro establecimiento (Signing) |
| `portal` | Recetas = 処方内容, Instrucciones = 服用方法 | lo que el paciente comparte desde su portal (PatientShare; la receta del portal no es el 処方箋 de farmacia) |
| `antecedentes` | Familia = 家族歴 | antecedentes familiares (cuestionario del paciente, PatientPortal/Intake) |
| `mensaje` | Responder = 返信 | contestar un mensaje (Messages) |
| `solicitud` | Responder = 回答 | responder una solicitud ARCO (Privacy/ArcoPanel) |
| `anatomia` | Anterior = 前面, Posterior = 背面, Región = 部位 | vistas del cuerpo y región anatómica (dermatomas, traumatología) |
| `placenta` | Anterior = 前壁, Posterior = 後壁, Fúndica, Previa… | ubicación de la placenta (GyneObVisual, ObVisual) |
| `turno` | Siguiente = 次の予約 | marca del próximo turno de la agenda del día |
| `vacuna` | Dosis = 接種回 | número de dosis de una vacuna |
| `fuente` | consulta = 診察 | de dónde salió un signo vital (Patients/Panel); la general 件の診察 es el contador |
| `duracion` | {0} años = {0}年, 1 año = 1年, {0} año = {0}年 | duración (mapa clínico, tiempo posoperatorio); la general es la edad |

## Plurales

Cada forma completa es su propia llave, con el número dentro de la frase. La forma estándar es `trPlural`:

```js
trPlural(n, '{0} archivo', '{0} archivos')                       // n === 1 ? '1 archivo' : '3 archivos'
trPlural(n, '{0} seleccionado', '{0} seleccionados', { esUno: !(n > 1) })   // otra condición, la del original
trPlural(a, '{0} año {1} meses', '{0} años {1} meses', { valores: [m] })     // {1}, {2}… con valores
trPlural(a, '1 año', '{0} años', { contexto: 'duracion' })                  // con contexto
```

- En español devuelve exactamente lo que armaba el sufijo que reemplaza: `{0}` se pinta con `toDisplayString`, como la
  plantilla (para un número es lo mismo que `String()`), y la condición es `n === 1` salvo que `esUno` diga otra (la
  del original: `n > 1 ? 's' : ''` no es lo mismo que `n === 1` con 0). Una errata del original se conserva en la forma
  («{0} contraindicaciónes»): corregirla cambiaría el español.
- En la plantilla se escribe la llamada entera: `{{ trPlural(images.length, '{0} foto', '{0} fotos') }}`. Los
  espacios que la plantilla dejaba en los extremos del texto van dentro de la forma (`' Total: {0} archivo multimedia '`),
  porque los renglones en blanco alrededor de un `{{ }}` solo se borran.
- Si el número va en otra etiqueta (`<strong>{{ n }}</strong> consultas`), la forma lleva la palabra con su espacio y
  va pegada a la etiqueta: `<strong>{{ n }}</strong>{{ trPlural(n, ' consulta', ' consultas') }}`. En japonés el espacio
  se quita solo (regla de espacios) y queda «3件の診察».
- En el script también vale la forma de siempre: `` n === 1 ? tr('1 resultado') : tr`${n} resultados` ``.
- Nunca se arma una palabra con sufijos (`'s'`, `'es'`), ni el número y la palabra por separado
  (`` `${n} ${n === 1 ? tr('consulta') : tr('consultas')}` ``): en japonés queda «3 件» con un espacio que nadie traduce.
- `verificar-envolturas.mjs` lista aparte los cambios de plural; en la plantilla los comprueba el pintado (con una sola
  rama, porque la reescritura quita la condición), y en el script, una prueba en `tests/js/i18nPlural.test.mjs`.

## Espacios

La traducción conserva los espacios de los extremos del texto en español (separan el texto de un icono o de otra
etiqueta), con dos excepciones en japonés, que no separa palabras con espacios:

- junto a la puntuación de ancho completo no va espacio: si la traducción empieza con （「、。）」：・… se quita el espacio
  del principio, y si termina con ella, el del final (« （エラー500）» → «（エラー500）», «、 3人» → «、3人»);
- antes de un contador que se pega al número que lo precede no va espacio: una traducción que empieza con 件 (no 件名
  ni 件数, que son etiquetas), con 歳 o con 人の («<strong>3</strong> 件の診察» → «3件の診察», «35 歳» → «35歳»).
- dos frases unidas en el script (`tr('A.') + tr(' B.')`) dejan el espacio después de 。: van en una sola llave,
  `` tr`${a} B.` ``, y el traductor decide (ejemplo: `Pages/Public/QuestionnaireThanks.vue`).

Los espacios de adentro de la traducción son del traductor y no se tocan; en español e inglés nada cambia. Un espacio
que no es parte de ninguna frase traducida (entre dos `{{ }}`, o en una plantilla de JavaScript que no pasa por `tr`)
no lo ve esta regla: por eso el plural va con el número dentro de la frase.

## Herramientas: lo que conviene saber

- `extraer.mjs` registra el contexto (`ctx`) de cada aparición; no toma como frase lo de adentro de `${}` en
  `` tr`…` ``; reconoce `trEn` y `trPlural`; registra frases con cantidad («3 meses», «1 consulta atendida hoy»), con
  barra («Disglucemia/IR»), en mayúsculas («FIN DEL JUEGO»; las siglas como CURP o mg/dL siguen aparte) y los valores por
  omisión de parámetros y de desestructuraciones.
- `estado.mjs` decide «envuelto» y «falta tr()» por aparición (tipo, renglón y llave), no por archivo: una frase que está
  en la plantilla y en el script del mismo archivo cuenta como envuelta solo donde de verdad lo está.
- `pendientes.mjs --help`; con `--plantilla`, una frase ya traducida en el diccionario de otra área sale propuesta para
  `comun.js`, con esa traducción y el aviso de dónde borrarla.
- `verificar-envolturas.mjs` acepta los import de `tr`/`trEn`/`trPlural` y de `useLocale` con «@/» o con ruta relativa,
  `const { … } = useLocale()` con o sin punto y coma, `trEn` y `v-contexto`; avisa de errores de sintaxis del archivo
  nuevo; pinta cada versión con las constantes literales de su `<script>` (un literal que pasó a una constante con el
  mismo texto pinta IGUAL).
- El arnés pinta todas las plantillas (las que usan `v-html` ya no desbordan la pila) y las dos ramas de cada condición
  de las expresiones (`a ? 'X' : 'Y'` y `a || 'Y'`). No corre el `<script>`: los nombres del script valen un comodín, y
  `tr`, `trEn` y `trPlural` son los de verdad.

## Qué no toca el mecanismo

- `Pages/V2/Settings/Index.vue` y `Components/Sakai/ContentCard.vue` (`EXCLUIDOS` en `compilar/reglas.js`):
  traducen con `tr()` y sus frases van a `comun.js`. No pueden llevar `v-contexto`.
- `tools/i18n/llaves-sin-codigo.json`: llaves que no son texto de una pantalla (llegan como dato), cada una con su origen (para una frase
  de contexto, la llave es `@contexto:frase`).
- Avisos esperados de `revisar.mjs`: frases que llegan a `tr()` desde una variable (las opciones del fondo animado, las
  listas que se traducen al entregar) y traducciones de `comun.js` que esperan a que su área entre.

## Límites conocidos

- Fechas y números: siguen con formato fijo en español (llamadas con `es-MX` y meses escritos a mano).
- Texto que llega del servidor, de la base (especialidades, catálogos), de la IA o de los PDF: no pasa por aquí.
- El área `Components (raíz)` agrupa componentes sin relación: crear su diccionario los hace entrar a todos.
- Un componente cargado tarde (`defineAsyncComponent`) puede verse un instante en español mientras baja su diccionario.
- El arnés no corre el `<script>`: un cambio que mueve texto a una función o a un `computed` se compara con una prueba.
- Coreano: no hay diccionarios; queda en español.

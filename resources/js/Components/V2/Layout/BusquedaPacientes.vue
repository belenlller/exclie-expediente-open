<script setup>
// Búsqueda única de la barra superior (28-nov-2026, decisión de producto: «una sola búsqueda por pantalla, y la
// principal es la de la barra superior»).
// - Mientras se escribe muestra resultados rápidos (endpoint /api/patients/search, que ya filtra con visibleTo).
// - Enter lleva a la lista de pacientes con el término en `search`, el mismo parámetro que lee
//   PatientController@index; ⌘K o Ctrl+K la enfocan desde cualquier pantalla.
// - En la lista de pacientes refleja el término de la URL, para que la barra y la lista digan lo mismo.
// - En pantallas chicas se abre desde la lupa y ocupa la barra (v-model:expandida avisa al layout).
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount, useId } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { useLocale } from '@/composables/useLocale';

const props = defineProps({
  compacta: { type: Boolean, default: false },
  expandida: { type: Boolean, default: false },
});
const emit = defineEmits(['update:expandida']);

const { tr } = useLocale();
const page = usePage();

const MINIMO = 2;
const MAXIMO = 100;

const campo = ref(null);
const consulta = ref('');
const resultados = ref([]);
const cargando = ref(false);
const abierto = ref(false);
const enfocada = ref(false);
// Término exacto de la última búsqueda rápida que terminó bien (sus resultados están en `resultados`) y término de la
// última que falló. «Sin resultados» y «Registrar nuevo paciente» solo salen si ESE término se buscó y el servidor
// devolvió cero: un término que llegó de la URL, una búsqueda en curso o una que falló no cuentan, porque invitarían
// a dar de alta un duplicado de un paciente que sí existe (revisión B-1, 28-nov-2026).
const buscado = ref(null);
const fallido = ref(null);
let temporizador = null;
let ultimaPeticion = 0;
// Valor que llegó de la URL: no dispara resultados rápidos (el usuario no lo tecleó).
let valorDeUrl = null;

const idResultados = `busqueda-resultados-${useId()}`;

const esMac = typeof navigator !== 'undefined'
  && /Mac|iPhone|iPad|iPod/i.test(navigator.platform || navigator.userAgent || '');
const atajo = esMac ? '⌘K' : 'Ctrl K';

const termino = computed(() => consulta.value.trim());
const delTermino = computed(() => buscado.value !== null && buscado.value === termino.value);
const sinResultados = computed(() => !cargando.value && delTermino.value && resultados.value.length === 0);
const busquedaFallida = computed(() => !cargando.value && fallido.value !== null && fallido.value === termino.value);
// Mientras llega la respuesta se siguen viendo los resultados anteriores (así no parpadea al teclear).
const conResultados = computed(() => resultados.value.length > 0 && (cargando.value || delTermino.value));

// El menú solo se abre con algo cierto que enseñar: una búsqueda en curso o terminada para lo que dice el campo.
// Un clic o la flecha abajo sobre un término que nadie ha buscado (por ejemplo, el que vino de la URL) no lo abre.
const menuVisible = computed({
  get: () => abierto.value
    && termino.value.length >= MINIMO
    && (cargando.value || delTermino.value || busquedaFallida.value),
  set: (valor) => { abierto.value = valor; },
});

// La búsqueda rápida encuentra por nombre, CURP, correo, folio y teléfono (/api/patients/search y
// Patient::scopeSearchTokens); no por fecha de nacimiento. El texto solo promete lo que hace.
const placeholder = computed(() => (props.compacta
  ? tr('Buscar paciente')
  : tr('Buscar paciente por nombre, teléfono o CURP')));

// VMenu pone aria-haspopup, aria-expanded y aria-controls en el activador (el recuadro), que no recibe el foco. Esos
// atributos van en el campo (rol combobox); del recuadro solo se conservan los eventos.
function sinAria(menuProps) {
  const {
    'aria-haspopup': _haspopup,
    'aria-expanded': _expanded,
    'aria-controls': _controls,
    'aria-owns': _owns,
    ...resto
  } = menuProps;
  return resto;
}

function rutaSegura(nombre, params = {}, respaldo = null) {
  try {
    if (typeof route !== 'function') return respaldo;
    if (typeof route().has === 'function' && !route().has(nombre)) return respaldo;
    return route(nombre, params);
  } catch (_error) {
    return respaldo;
  }
}

// Si la URL es la lista de pacientes devuelve su `search` ('' si no trae); si es otra pantalla, null.
function terminoDeUrl(url) {
  try {
    const base = window.location.origin;
    const actual = new URL(url, base);
    const lista = new URL(rutaSegura('v2.patients.index', {}, '/v2/patients'), base);
    const limpia = (ruta) => ruta.replace(/\/+$/, '');
    if (limpia(actual.pathname) !== limpia(lista.pathname)) return null;
    return actual.searchParams.get('search') ?? '';
  } catch (_error) {
    return null;
  }
}

watch(() => page.url, (url) => {
  const desdeUrl = terminoDeUrl(url);
  const nuevo = (desdeUrl ?? '').slice(0, MAXIMO);
  abierto.value = false;
  if (consulta.value === nuevo) return;
  valorDeUrl = nuevo;
  consulta.value = nuevo;
}, { immediate: true });

watch(consulta, (valor) => {
  if (temporizador) {
    clearTimeout(temporizador);
    temporizador = null;
  }

  const deUrl = valorDeUrl !== null && valor === valorDeUrl;
  valorDeUrl = null;

  const texto = valor.trim();
  if (deUrl || texto.length < MINIMO) {
    // Un término que llegó de la URL no se busca (no se tecleó) y uno corto tampoco. Lo que estuviera en vuelo ya no
    // corresponde a lo que dice el campo: se descarta.
    ultimaPeticion += 1;
    cargando.value = false;
    abierto.value = false;
    if (texto.length < MINIMO) {
      resultados.value = [];
      buscado.value = null;
      fallido.value = null;
    }
    return;
  }

  cargando.value = true;
  abierto.value = true;
  fallido.value = null;
  const id = ++ultimaPeticion;

  temporizador = setTimeout(async () => {
    try {
      const { data } = await axios.get('/api/patients/search', { params: { query: texto } });
      // Una respuesta vieja que llega tarde no pisa la de lo último que se escribió.
      if (id !== ultimaPeticion) return;
      resultados.value = Array.isArray(data) ? data : [];
      buscado.value = texto;
    } catch (_error) {
      if (id !== ultimaPeticion) return;
      // Falló: no se sabe si hay pacientes, así que no se dice «Sin resultados» ni se ofrece el alta.
      resultados.value = [];
      buscado.value = null;
      fallido.value = texto;
    } finally {
      if (id === ultimaPeticion) cargando.value = false;
    }
  }, 300);
});

function iniciales(paciente) {
  const nombre = paciente?.first_name?.[0] || paciente?.name?.[0] || 'P';
  const apellido = paciente?.paternal_last_name?.[0] || '';
  return `${nombre}${apellido}`.toUpperCase();
}

function cerrarMenu() {
  abierto.value = false;
}

// Enter: la lista de pacientes con el término, en el parámetro que ya usa PatientController@index.
function buscar() {
  const texto = termino.value;
  if (!texto) return;
  cerrarMenu();
  campo.value?.blur();
  router.visit(rutaSegura('v2.patients.index', { search: texto }, `/v2/patients?search=${encodeURIComponent(texto)}`));
}

function irAPaciente(id) {
  cerrarMenu();
  consulta.value = '';
  resultados.value = [];
  emit('update:expandida', false);
  router.visit(rutaSegura('v2.patients.show', id, `/v2/patients/${id}`));
}

function nuevoPaciente() {
  cerrarMenu();
  consulta.value = '';
  resultados.value = [];
  emit('update:expandida', false);
  router.visit(rutaSegura('v2.patients.create', {}, '/v2/patients/create'));
}

async function enfocar(seleccionar = false) {
  if (props.compacta && !props.expandida) {
    emit('update:expandida', true);
    await nextTick();
  }
  campo.value?.focus();
  if (seleccionar) campo.value?.select();
}

function cerrarCompacta() {
  cerrarMenu();
  consulta.value = '';
  emit('update:expandida', false);
}

function alEscape() {
  if (menuVisible.value) {
    cerrarMenu();
    return;
  }
  if (consulta.value) {
    consulta.value = '';
    return;
  }
  campo.value?.blur();
  if (props.compacta) emit('update:expandida', false);
}

function alSalir() {
  enfocada.value = false;
  // En teléfono, si se sale sin haber escrito nada, la barra vuelve a mostrar el título.
  if (props.compacta && !termino.value) emit('update:expandida', false);
}

// ⌘K en Mac y Ctrl+K en los demás, desde cualquier pantalla. En Mac no se toma Ctrl+K: dentro de un campo de texto
// es «borrar hasta el final de la línea» del sistema y quien escribe una nota lo perdería. No se intercepta si hay un
// diálogo abierto (el diálogo conserva el foco), si otro componente ya atendió la tecla o mientras se compone texto.
function alPresionarTecla(evento) {
  if (evento.defaultPrevented || evento.isComposing || evento.altKey || evento.shiftKey) return;
  const modificador = esMac ? evento.metaKey && !evento.ctrlKey : evento.ctrlKey && !evento.metaKey;
  if (!modificador) return;
  if (String(evento.key || '').toLowerCase() !== 'k') return;
  if (document.querySelector('.v-dialog.v-overlay--active')) return;
  evento.preventDefault();
  enfocar(true);
}

onMounted(() => {
  window.addEventListener('keydown', alPresionarTecla);
});

onBeforeUnmount(() => {
  window.removeEventListener('keydown', alPresionarTecla);
  if (temporizador) clearTimeout(temporizador);
  ultimaPeticion += 1;
});
</script>

<template>
  <div class="busqueda-barra" :class="{ 'busqueda-barra--compacta': compacta && !expandida, 'busqueda-barra--telefono': compacta }">
    <v-btn
      v-if="compacta && !expandida"
      icon
      variant="text"
      color="secondary"
      :aria-label="tr('Buscar paciente')"
      data-test="patient-search-open"
      @click="enfocar(false)"
    >
      <v-icon>mdi-magnify</v-icon>
    </v-btn>

    <v-menu
      v-else
      v-model="menuVisible"
      :close-on-content-click="false"
      location="bottom start"
      offset="8"
      min-width="320"
      max-width="440"
    >
      <template #activator="{ props: menuProps }">
        <div
          v-bind="sinAria(menuProps)"
          class="busqueda"
          :class="{ 'busqueda--enfocada': enfocada }"
          data-test="patient-search-input"
          @click="enfocar(false)"
        >
          <v-icon size="20" class="busqueda__lupa">mdi-magnify</v-icon>
          <input
            ref="campo"
            v-model="consulta"
            type="search"
            role="combobox"
            aria-autocomplete="list"
            aria-haspopup="listbox"
            :aria-expanded="String(menuVisible)"
            :aria-controls="menuVisible ? idResultados : undefined"
            class="busqueda__campo"
            :placeholder="placeholder"
            :aria-label="tr('Buscar paciente por nombre, teléfono o CURP')"
            :maxlength="MAXIMO"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            enterkeyhint="search"
            @focus="enfocada = true"
            @blur="alSalir"
            @keydown.enter.prevent="buscar"
            @keydown.esc.prevent="alEscape"
          >
          <v-progress-circular
            v-if="cargando"
            indeterminate
            size="16"
            width="2"
            color="primary"
            class="busqueda__estado"
          />
          <kbd
            v-else-if="!compacta && !enfocada && !consulta"
            class="busqueda__atajo"
            aria-hidden="true"
          >{{ atajo }}</kbd>
          <v-btn
            v-if="compacta"
            icon
            size="small"
            variant="text"
            color="secondary"
            :aria-label="tr('Cerrar búsqueda')"
            @mousedown.prevent
            @click.stop="cerrarCompacta"
          >
            <v-icon size="20">mdi-close</v-icon>
          </v-btn>
        </div>
      </template>

      <v-card :id="idResultados" class="busqueda__resultados">
        <v-list v-if="conResultados" density="compact" nav role="listbox" :aria-label="tr('Buscar paciente')">
          <v-list-item
            v-for="paciente in resultados"
            :key="paciente.id"
            role="option"
            @click="irAPaciente(paciente.id)"
          >
            <template #prepend>
              <v-avatar color="primary-container" size="36">
                <span class="text-caption font-weight-bold">{{ iniciales(paciente) }}</span>
              </v-avatar>
            </template>
            <v-list-item-title class="font-weight-medium">{{ paciente.name }}</v-list-item-title>
            <v-list-item-subtitle>
              <span v-if="paciente.age !== null && paciente.age !== undefined">{{ paciente.age }} {{ tr('años') }}</span>
              <span v-if="paciente.first_consultation_date">
                · {{ tr('Primera consulta') }}: {{ paciente.first_consultation_date }}
              </span>
            </v-list-item-subtitle>
          </v-list-item>
          <v-divider class="my-1" role="presentation" />
          <v-list-item
            role="option"
            prepend-icon="mdi-format-list-bulleted"
            :title="tr('Ver todos los resultados')"
            :subtitle="`«${termino}» · Enter`"
            class="text-primary"
            @click="buscar"
          />
        </v-list>

        <v-list v-else-if="cargando" density="compact">
          <v-list-item>
            <div class="d-flex align-center ga-3">
              <v-progress-circular indeterminate color="primary" size="20" width="2" />
              <span class="text-body-2 text-medium-emphasis">{{ tr('Buscando...') }}</span>
            </div>
          </v-list-item>
        </v-list>

        <!-- Solo cuando la búsqueda de este término exacto terminó y devolvió cero -->
        <v-list v-else-if="sinResultados" density="compact" nav>
          <v-list-item>
            <v-list-item-title class="text-center text-body-2 text-medium-emphasis">
              {{ tr('Sin resultados') }}
            </v-list-item-title>
          </v-list-item>
          <v-divider class="my-1" />
          <v-list-item
            prepend-icon="mdi-plus-circle-outline"
            :title="tr('Registrar nuevo paciente')"
            class="text-primary"
            @click="nuevoPaciente"
          />
        </v-list>

        <!-- La búsqueda rápida falló: sin «Sin resultados» ni alta; queda la búsqueda completa en la lista -->
        <v-list v-else-if="busquedaFallida" density="compact" nav>
          <v-list-item
            prepend-icon="mdi-format-list-bulleted"
            :title="tr('Ver todos los resultados')"
            :subtitle="`«${termino}» · Enter`"
            class="text-primary"
            @click="buscar"
          />
        </v-list>
      </v-card>
    </v-menu>
  </div>
</template>

<style scoped>
.busqueda-barra {
  display: flex;
  align-items: center;
  min-width: 0;
  flex: 1 1 auto;
  max-width: 520px;
}

.busqueda-barra--compacta {
  flex: 0 0 auto;
  max-width: none;
}

.busqueda {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  min-width: 0;
  height: 44px;
  padding: 0 8px 0 14px;
  border-radius: 9999px;
  background: rgb(var(--v-theme-surface-light));
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  cursor: text;
  transition: background-color 200ms cubic-bezier(0.2, 0.7, 0.2, 1), box-shadow 200ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

.busqueda:hover {
  background: rgba(var(--v-theme-on-surface), 0.06);
}

.busqueda--enfocada,
.busqueda--enfocada:hover {
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 0 0 2px rgb(var(--v-theme-accent));
  /* Invisible normalmente; en el modo de alto contraste el sistema le da color y queda como marca del foco, porque
     ahí box-shadow no se dibuja. */
  outline: 2px solid transparent;
}

.busqueda__lupa {
  flex: none;
}

.busqueda__campo {
  flex: 1 1 auto;
  min-width: 0;
  height: 100%;
  border: 0;
  outline: none;
  background: transparent;
  color: rgb(var(--v-theme-on-surface));
  font-size: 0.9375rem;
  -webkit-appearance: none;
  appearance: none;
}

.busqueda__campo::placeholder {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  opacity: 1;
}

.busqueda__campo::-webkit-search-cancel-button,
.busqueda__campo::-webkit-search-decoration {
  -webkit-appearance: none;
  appearance: none;
}

.busqueda__estado {
  flex: none;
  margin-right: 6px;
}

.busqueda__atajo {
  flex: none;
  margin-right: 4px;
  padding: 3px 7px;
  border-radius: 6px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgb(var(--v-theme-surface));
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  font-size: 0.75rem;
  line-height: 1;
  white-space: nowrap;
}

.busqueda-barra--telefono .busqueda {
  height: 40px;
}

.busqueda__resultados {
  max-height: min(70vh, 480px);
  overflow-y: auto;
}
</style>

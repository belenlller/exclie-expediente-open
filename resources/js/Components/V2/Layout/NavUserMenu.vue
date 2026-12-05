<script setup>
// Menú del usuario (avatar). Desde el 28-nov-2026 reúne, con su nombre escrito, todo lo que antes eran iconos sueltos
// en la barra superior (decisión de producto: en la barra solo queda la campana de avisos):
// pacientes fijados, saldo de créditos de IA, modo oscuro, fondo animado, sala de juegos, idioma (pacientes) y
// soporte por WhatsApp. Ninguna función se quitó; los datos (fijados y saldo) se piden al abrir el menú.
import { ref, computed, watch, useId } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useAppConfig } from '@/composables/useAppConfig';
import { useBackgroundAnimation } from '@/composables/useBackgroundAnimation';
import { useLocale } from '@/composables/useLocale';

const props = defineProps({
  esPaciente: { type: Boolean, default: false },
  fijadosVisible: { type: Boolean, default: false },
  fijadosTotal: { type: Number, default: 0 },
  saldoIaVisible: { type: Boolean, default: false },
  // { balance, is_low, is_critical, is_negative, has_wallet } tal como lo da /api/v2/ai-credits/balance-quick; null
  // mientras carga.
  saldoIa: { type: Object, default: null },
  // La consulta del saldo falló y no hay un dato anterior: el menú deja de decir «Consultando saldo...».
  saldoIaFallo: { type: Boolean, default: false },
});
const emit = defineEmits(['abierto', 'abrir-fijados', 'abrir-juegos']);

const page = usePage();
const { tr } = useLocale();
const { toggleTheme, isDark } = useAppConfig();
const { activeAnimation, setAnimation } = useBackgroundAnimation();

const user = computed(() => page.props.auth?.user);

const normalize = (s) => (s ?? '')
  .toString()
  .normalize('NFD')
  .replace(/[̀-ͯ]/g, '')
  .toLowerCase()
  .trim();

const userRoles = computed(() => {
  const raw = page.props.auth?.user?.roles ?? page.props.roles ?? [];
  return raw.map((r) => normalize(typeof r === 'string' ? r : r?.name));
});

const hasRole = (...candidates) => {
  const set = new Set(userRoles.value);
  return candidates.some((c) => set.has(normalize(c)));
};

const isSuperAdmin = computed(() => hasRole('Super Admin', 'SuperAdmin'));
// Studio access: rol clínico + (whitelist vacía O email en whitelist). Calculado en backend.
const canAccessStudio = computed(() => Boolean(page.props.abilities?.accessStudio));

const getInitials = (name) => {
  if (!name) return 'U';
  return name.split(' ').filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
};

const abierto = ref(false);
const seccionFondo = ref(false);
const seccionIdioma = ref(false);
const idOpcionesFondo = `menu-fondo-${useId()}`;
const idOpcionesIdioma = `menu-idioma-${useId()}`;

watch(abierto, (valor) => {
  if (valor) {
    emit('abierto');
    return;
  }
  seccionFondo.value = false;
  seccionIdioma.value = false;
});

function cerrar() {
  abierto.value = false;
}

function visitar(url) {
  cerrar();
  router.visit(url);
}

const abrirNovedades = () => {
  cerrar();
  window.dispatchEvent(new Event('exclie:abrir-novedades'));
};

function abrirFijados() {
  cerrar();
  emit('abrir-fijados');
}

function abrirJuegos() {
  cerrar();
  emit('abrir-juegos');
}

const logout = () => {
  cerrar();
  router.post(route('logout'));
};

// ─── Saldo de créditos de IA (antes: el indicador rojo con número de la barra superior) ───
const formatoNumero = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 });

const saldo = computed(() => {
  const datos = props.saldoIa;
  if (!datos) return null;
  const valor = Number(datos.balance ?? 0);
  let estado = 'normal';
  if (datos.is_negative) estado = 'negativo';
  else if (datos.is_critical) estado = 'critico';
  else if (datos.is_low) estado = 'bajo';
  return { valor, texto: formatoNumero.format(valor), estado };
});

// Marca en el avatar solo cuando hay problema: el usuario TIENE monedero de IA y su saldo es negativo o crítico.
// Sin monedero el servidor también responde is_critical, pero eso no es un aviso (la mayoría nunca ha usado créditos)
// y la marca saldría siempre; si la respuesta no trae has_wallet (servidor anterior durante un despliegue), tampoco.
// El menú sigue mostrando el saldo como siempre. El texto va en el nombre del botón para lectores de pantalla.
const alertaSaldo = computed(() => {
  if (!props.saldoIaVisible || !saldo.value || props.saldoIa?.has_wallet !== true) return '';
  if (saldo.value.estado === 'negativo') return `${tr('Créditos de IA')}: ${tr('saldo negativo')}`;
  if (saldo.value.estado === 'critico') return `${tr('Créditos de IA')}: ${tr('saldo crítico')}`;
  return '';
});

const etiquetaCuenta = computed(() => (alertaSaldo.value
  ? `${tr('Menú de la cuenta')}. ${alertaSaldo.value}`
  : tr('Menú de la cuenta')));

const saldoSubtitulo = computed(() => {
  // Si la consulta falló y no hay dato anterior, sin subtítulo: la opción sigue llevando a la página de créditos.
  if (!saldo.value) return props.saldoIaFallo ? undefined : tr('Consultando saldo...');
  const base = `${tr('Saldo')}: ${saldo.value.texto} ${tr('créditos')}`;
  const aviso = {
    negativo: tr('saldo negativo'),
    critico: tr('saldo crítico'),
    bajo: tr('saldo bajo'),
  }[saldo.value.estado];
  return aviso ? `${base} · ${aviso}` : base;
});

const saldoClase = computed(() => {
  if (!saldo.value) return '';
  if (saldo.value.estado === 'negativo' || saldo.value.estado === 'critico') return 'text-error';
  if (saldo.value.estado === 'bajo') return 'text-warning';
  return '';
});

const saldoIcono = computed(() => (saldoClase.value === 'text-error'
  ? 'mdi-alert-circle-outline'
  : 'mdi-lightning-bolt-outline'));

// ─── Fondo animado (antes: icono de flor o lluvia en la barra) ───
const opcionesFondo = [
  { value: 'sakura', label: 'Sakura', icon: 'mdi-flower-outline' },
  { value: 'lluvia', label: 'Lluvia', icon: 'mdi-weather-rainy' },
  { value: 'particulas', label: 'Partículas IA', icon: 'mdi-creation-outline' },
  { value: 'off', label: 'Desactivado', icon: 'mdi-cancel' },
];
const fondoActual = computed(() => opcionesFondo.find((o) => o.value === activeAnimation.value) || opcionesFondo[3]);
// Con «reducir movimiento» del sistema el fondo no se dibuja (BackgroundAnimation.vue); aquí solo se avisa.
const movimientoReducido = typeof window !== 'undefined'
  && typeof window.matchMedia === 'function'
  && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// ─── Idioma del portal (solo pacientes; antes: icono de traducción en la barra) ───
const idiomas = [
  { code: 'es', label: 'Español' },
  { code: 'en', label: 'English' },
  { code: 'fr', label: 'Français' },
  { code: 'ja', label: '日本語' },
  { code: 'ko', label: '한국어' },
];
const idiomaActual = computed(() => idiomas.find((l) => l.code === page.props.locale?.language)?.label || 'Español');

function rutaSegura(nombre, params = {}, respaldo = null) {
  try {
    if (typeof route !== 'function') return respaldo;
    if (typeof route().has === 'function' && !route().has(nombre)) return respaldo;
    return route(nombre, params);
  } catch (_error) {
    return respaldo;
  }
}

function cambiarIdioma(codigo) {
  cerrar();
  router.patch(
    rutaSegura('v2.portal.locale', {}, '/v2/portal/locale'),
    { preferred_language: codigo },
    { onSuccess: () => window.location.reload() },
  );
}

const enlaceSoporte = 'https://wa.me/5213349854255?text=Hola%2C%20requiero%20asistencia';
</script>

<template>
  <v-menu
    v-model="abierto"
    location="bottom end"
    offset="8"
    :close-on-content-click="false"
    min-width="280"
    max-width="340"
  >
    <template #activator="{ props: menuProps }">
      <v-btn
        icon
        variant="text"
        v-bind="menuProps"
        :aria-label="etiquetaCuenta"
        data-test="user-menu-toggle"
      >
        <v-badge
          :model-value="Boolean(alertaSaldo)"
          dot
          bordered
          color="error"
          location="top end"
          :label="alertaSaldo || undefined"
          data-test="ai-balance-alert"
        >
          <v-avatar color="primary" size="36">
            <span class="text-caption font-weight-bold">{{ getInitials(user?.name) }}</span>
          </v-avatar>
        </v-badge>
      </v-btn>
    </template>

    <!-- Encabezado y «Cerrar sesión» quedan fijos; lo de en medio se desplaza si no cabe (al abrir una sección o en
         pantallas bajas), así cerrar sesión nunca queda fuera de alcance. -->
    <v-card class="menu-usuario">
      <div class="menu-usuario__quien">
        <div class="font-weight-bold text-truncate">{{ user?.name || 'Usuario' }}</div>
        <div class="text-body-2 text-medium-emphasis text-truncate">{{ user?.email }}</div>
      </div>
      <v-divider />

      <div class="menu-usuario__cuerpo" data-test="user-menu-body">
        <v-list nav density="compact" class="py-1">
          <v-list-item
            prepend-icon="mdi-account-outline"
            :title="tr('Perfil')"
            @click="visitar(route('v2.profile.edit'))"
          />
          <v-list-item
            prepend-icon="mdi-cog-outline"
            :title="tr('Configuración')"
            @click="visitar(route('v2.settings.index'))"
          />
          <v-list-item
            v-if="page.props.novedades"
            prepend-icon="mdi-bullhorn-outline"
            :title="tr('Novedades')"
            data-test="nav-novedades"
            @click="abrirNovedades"
          />
        </v-list>

        <v-divider />

        <v-list nav density="compact" class="py-1">
          <v-list-item
            v-if="fijadosVisible"
            prepend-icon="mdi-pin-outline"
            :title="tr('Pacientes fijados')"
            data-test="pinned-patients-toggle"
            @click="abrirFijados"
          >
            <template #append>
              <span v-if="fijadosTotal > 0" class="menu-usuario__cuenta">{{ fijadosTotal > 99 ? '99+' : fijadosTotal }}</span>
            </template>
          </v-list-item>

          <v-list-item
            v-if="saldoIaVisible"
            :prepend-icon="saldoIcono"
            :title="tr('Créditos de IA')"
            :subtitle="saldoSubtitulo"
            :class="saldoClase"
            data-test="ai-balance-item"
            @click="visitar('/v2/ai-credits')"
          />

          <v-list-item
            :prepend-icon="isDark ? 'mdi-weather-sunny' : 'mdi-weather-night'"
            :title="isDark ? tr('Modo claro') : tr('Modo oscuro')"
            data-test="theme-toggle"
            :data-current-theme="isDark ? 'dark' : 'light'"
            @click="toggleTheme"
          />

          <template v-if="!esPaciente">
            <!-- Encabezado de sección plegable: botón que muestra u oculta sus opciones, dentro de un elemento de lista -->
            <div role="listitem">
              <v-list-item
                role="button"
                :prepend-icon="fondoActual.icon"
                :title="tr('Fondo animado')"
                :subtitle="movimientoReducido ? tr('Apagado: tu equipo pide menos movimiento') : tr(fondoActual.label)"
                :aria-expanded="String(seccionFondo)"
                :aria-controls="idOpcionesFondo"
                data-test="background-animation-toggle"
                @click="seccionFondo = !seccionFondo"
              >
                <template #append>
                  <v-icon size="18" class="menu-usuario__giro" :class="{ 'menu-usuario__giro--abierto': seccionFondo }">
                    mdi-chevron-down
                  </v-icon>
                </template>
              </v-list-item>
            </div>
            <v-expand-transition>
              <div v-show="seccionFondo" :id="idOpcionesFondo" class="menu-usuario__opciones">
                <v-list-item
                  v-for="opcion in opcionesFondo"
                  :key="opcion.value"
                  :prepend-icon="opcion.icon"
                  :title="tr(opcion.label)"
                  :active="activeAnimation === opcion.value"
                  color="primary"
                  density="compact"
                  @click="setAnimation(opcion.value)"
                />
              </div>
            </v-expand-transition>

            <v-list-item
              prepend-icon="mdi-gamepad-variant-outline"
              :title="tr('Sala de juegos')"
              data-test="game-room-open"
              @click="abrirJuegos"
            />
          </template>

          <template v-if="esPaciente">
            <div role="listitem">
              <v-list-item
                role="button"
                prepend-icon="mdi-translate"
                :title="tr('Idioma')"
                :subtitle="idiomaActual"
                :aria-expanded="String(seccionIdioma)"
                :aria-controls="idOpcionesIdioma"
                @click="seccionIdioma = !seccionIdioma"
              >
                <template #append>
                  <v-icon size="18" class="menu-usuario__giro" :class="{ 'menu-usuario__giro--abierto': seccionIdioma }">
                    mdi-chevron-down
                  </v-icon>
                </template>
              </v-list-item>
            </div>
            <v-expand-transition>
              <div v-show="seccionIdioma" :id="idOpcionesIdioma" class="menu-usuario__opciones">
                <v-list-item
                  v-for="l in idiomas"
                  :key="l.code"
                  :title="l.label"
                  :active="page.props.locale?.language === l.code"
                  color="primary"
                  density="compact"
                  @click="cambiarIdioma(l.code)"
                />
              </div>
            </v-expand-transition>
          </template>

          <v-list-item
            prepend-icon="mdi-whatsapp"
            :title="tr('Soporte por WhatsApp')"
            :href="enlaceSoporte"
            target="_blank"
            rel="noopener"
            @click="cerrar"
          />
        </v-list>

        <template v-if="canAccessStudio">
          <v-divider />
          <v-list nav density="compact" class="py-1">
            <v-list-item
              prepend-icon="mdi-pencil-ruler"
              data-test="nav-studio-builder"
              @click="visitar(route('v2.studio.index'))"
            >
              <v-list-item-title class="font-weight-medium">Diseña tu Consulta</v-list-item-title>
              <v-list-item-subtitle>Exclie Studio · Premier IA</v-list-item-subtitle>
              <template #append>
                <v-chip size="x-small" color="primary" variant="tonal">Nuevo</v-chip>
              </template>
            </v-list-item>
            <v-list-item
              v-if="isSuperAdmin"
              prepend-icon="mdi-clipboard-check-outline"
              title="Revisar Plantillas"
              data-test="nav-studio-review"
              @click="visitar('/v2/studio')"
            />
          </v-list>
        </template>
      </div>

      <v-divider />
      <v-list nav density="compact" class="py-1 menu-usuario__pie" data-test="user-menu-footer">
        <v-list-item
          prepend-icon="mdi-logout"
          :title="tr('Cerrar sesión')"
          @click="logout"
        />
      </v-list>
    </v-card>
  </v-menu>
</template>

<style scoped>
.menu-usuario {
  display: flex;
  flex-direction: column;
  max-height: min(80vh, 640px);
  --v-list-prepend-gap: 14px;
}

.menu-usuario__quien {
  flex: none;
  padding: 14px 16px 12px;
  min-width: 0;
}

/* Solo el cuerpo se desplaza; el encabezado y el pie no se encogen. */
.menu-usuario__cuerpo {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
}

.menu-usuario__pie {
  flex: none;
}

.menu-usuario__cuenta {
  min-width: 22px;
  padding: 1px 7px;
  border-radius: 9999px;
  background: rgba(var(--v-theme-primary), 0.1);
  color: rgb(var(--v-theme-primary));
  font-size: 0.75rem;
  font-weight: 600;
  text-align: center;
}

.menu-usuario__opciones {
  padding-left: 12px;
}

.menu-usuario__giro {
  transition: transform 200ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

.menu-usuario__giro--abierto {
  transform: rotate(180deg);
}
</style>

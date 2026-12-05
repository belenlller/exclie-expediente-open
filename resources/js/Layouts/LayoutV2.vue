<script>
// Estado del módulo, compartido entre montajes del marco: unas 60 páginas envuelven <LayoutV2> en su plantilla y lo
// vuelven a montar en cada visita. Aquí vive el saldo de IA, para no pedirlo en cada pantalla (ver refreshAiBalance).
// Va ligado al usuario: si en la misma pestaña entra otra persona, no se reutiliza nada del anterior.
const aiBalanceShared = { userId: null, data: null, failed: false, at: 0, request: null };
</script>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount, defineAsyncComponent, useSlots, useId } from 'vue';
import { usePage, router, Link } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { useAppConfig } from '@/composables/useAppConfig';
import { useSnackbar } from '@/composables/useSnackbar';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useBackgroundAnimation } from '@/composables/useBackgroundAnimation';
import { useLocale } from '@/composables/useLocale';
import Logo from '@/Components/V2/Layout/Logo.vue';
import BackgroundAnimation from '@/Components/V2/Layout/BackgroundAnimation.vue';
import NavUserMenu from '@/Components/V2/Layout/NavUserMenu.vue';
import BusquedaPacientes from '@/Components/V2/Layout/BusquedaPacientes.vue';
import AdminQuickAccess from '@/Components/AdminQuickAccess.vue';
import ResidenteDrawer from '@/Components/V2/ResidenteDrawer.vue';
import DemoBanner from '@/Components/V2/DemoBanner.vue';
import AcompananteDrawer from '@/Components/V2/AcompananteDrawer.vue';
import NovedadesDialog from '@/Components/V2/Novedades/NovedadesDialog.vue';
import axios from 'axios';

// Marco de la aplicación (tema sereno, 28-nov-2026). La barra superior lleva una sola búsqueda y la campana de avisos;
// lo que antes eran iconos sueltos (fijados, saldo de IA, juegos, fondo animado, modo oscuro, idioma, WhatsApp) vive
// en el menú del usuario con su nombre escrito (NavUserMenu.vue). ThemeSwitcher, AnimationSelector y AiBalanceBadge
// ya no se usan aquí; sus funciones siguen en ese menú.

const GameRoom = defineAsyncComponent(() => import('@/Components/V2/Games/GameRoom.vue'));

const snackbar = useSnackbar();
const showGameRoom = ref(false);
const confirmDialog = useConfirmDialog();
const { activeAnimation } = useBackgroundAnimation();
const { tr, syncLanguage } = useLocale();
import { useT } from '@/i18n';
const { t: tPortal } = useT();
const showQuickAccessModal = ref(false);

const page = usePage();
const slots = useSlots();
// Título de la página en la barra: solo si la página lo da (antes salía «Dashboard» en las que no lo daban).
const hasTitle = computed(() => Boolean(slots.title));
// Sidebar del PACIENTE traducido con la capa nueva; médicos siguen con tr()
const pTr = (key, fallback) => ((page.props.auth?.user?.roles || []).includes('Paciente') ? tPortal(key) : fallback);
const { lgAndUp, mdAndUp } = useDisplay();
const { isVerticalNavMini, toggleNavMini, initTheme } = useAppConfig();

onMounted(() => {
  initTheme();
  syncLanguage();
  if (!isPaciente.value) {
    refreshUnreadMessages();
    unreadInterval = window.setInterval(refreshUnreadMessages, 60000);
  }
  refreshAiBalance();
  document.addEventListener('visibilitychange', onVisibilityChange);
});

onBeforeUnmount(() => {
  if (unreadInterval !== null) {
    window.clearInterval(unreadInterval);
    unreadInterval = null;
  }
  document.removeEventListener('visibilitychange', onVisibilityChange);
});

const unreadMessagesCount = ref(0);
let unreadInterval = null;

async function refreshUnreadMessages() {
  try {
    const { data } = await axios.get(route('messages.unread-count'), {
      headers: { Accept: 'application/json' },
    });
    unreadMessagesCount.value = Number(data?.unread_count ?? 0);
  } catch (_) {
    // Fail silent: no romper layout si endpoint falla
  }
}

const avisosEtiqueta = computed(() => (unreadMessagesCount.value > 0
  ? `${tr('Avisos')}: ${unreadMessagesCount.value} ${tr('mensajes sin leer')}`
  : tr('Avisos')));

// En pantallas chicas el menú es temporal: arranca cerrado para no tapar el contenido (antes se abría en cada carga
// y en el celular el paciente veía el menú encima de su expediente). En escritorio sigue fijo y visible.
const drawer = ref(lgAndUp.value);
watch(lgAndUp, (isWide) => { drawer.value = isWide; });
const isRailMode = computed(() => lgAndUp.value && isVerticalNavMini.value);

// Al expandir, el cajón tarda unos 200 ms en llegar a su ancho; mientras tanto las etiquetas no deben verse cortadas.
// Durante ese momento entran con un desvanecido (CSS .sidebar--expandiendo). Solo al expandir con el botón, no en cada
// visita (el marco se vuelve a montar en cada pantalla y no debe parpadear).
const navExpandiendo = ref(false);
let navExpandiendoTimer = null;
watch(isRailMode, (rail, antes) => {
  if (antes && !rail) {
    navExpandiendo.value = true;
    window.clearTimeout(navExpandiendoTimer);
    navExpandiendoTimer = window.setTimeout(() => { navExpandiendo.value = false; }, 360);
  }
});
onBeforeUnmount(() => window.clearTimeout(navExpandiendoTimer));

// ─── Role & Permission Helpers ───
const abilities = computed(() => page.props.abilities || {});
const userRoles = computed(() => page.props.auth?.user?.roles || []);
const userPermissions = computed(() => page.props.auth?.user?.permissions || []);
const userMeta = computed(() => page.props.auth?.user || {});

const normalize = (value) => String(value || '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .trim();
const normalizedRoles = computed(() => userRoles.value.map((r) => normalize(r)));
const hasRole = (...candidates) => {
    const expected = candidates.map((c) => normalize(c));
    return expected.some((c) => normalizedRoles.value.includes(c));
};

const isSuperAdmin = computed(() => (
    hasRole('Super Admin', 'super admin') ||
    Boolean(userMeta.value?.is_super_admin) ||
    Boolean(userMeta.value?.is_admin)
));
// Paciente es exclusivo: si el user tiene rol Paciente, los demás roles
// clínicos se ignoran para la UI del portal (evita sidebar híbrido en
// users que quedaron con rol Médico legacy + Paciente nuevo).
const isPaciente = computed(() => hasRole('Paciente'));
const isAdministrador = computed(() => hasRole('Administrador', 'admin') && !isPaciente.value);
const isMedico = computed(() => hasRole('Médico', 'Medico', 'doctor') && !isPaciente.value);
const isAsistente = computed(() => hasRole('Asistente', 'Recepción', 'Recepcion') && !isPaciente.value);
const isEnfermeria = computed(() => hasRole('Enfermería', 'Enfermeria') && !isPaciente.value);
const canInvite = computed(() => (isSuperAdmin.value || isMedico.value) && !isPaciente.value);
const canApproveConsultations = computed(() => userPermissions.value.includes('aprobar consulta enfermeria') && !isPaciente.value);
const canManageUsers = computed(() => (isSuperAdmin.value || isAdministrador.value || isMedico.value) && !isPaciente.value);

// Acceso al módulo "Consultas" del sidebar.
// - Super Admin lo ve siempre.
// - Médicos lo ven si tienen el permiso 'consultas avanzadas' (asignado
//   manualmente desde /v2/settings/consultations-access).
const canSeeConsultasModule = computed(() =>
    isSuperAdmin.value || userPermissions.value.includes('consultas avanzadas')
);

// Acceso al módulo "Nutrición" del sidebar.
// - Super Admin lo ve siempre.
// - Cualquier usuario lo ve si la organización actual tiene el toggle
//   `diets_enabled` activado (configurable en /v2/settings/diets).
const canSeeNutritionModule = computed(() =>
    isSuperAdmin.value || Boolean(page.props.organization?.diets_enabled)
);

// ─── Búsqueda de la barra superior ───
// Solo para quien puede abrir pacientes (la lista y el expediente piden can:access-clinical).
const puedeBuscar = computed(() => !isPaciente.value && Boolean(abilities.value.accessClinical));
// En pantallas chicas la búsqueda se abre desde la lupa y ocupa la barra.
const busquedaCompacta = computed(() => !mdAndUp.value);
const busquedaExpandida = ref(false);
watch(busquedaCompacta, (compacta) => { if (!compacta) busquedaExpandida.value = false; });

// ─── Pacientes Fijados (acceso rápido global) ───
// Antes era un icono de pin en la barra superior; desde el 28-nov-2026 se abre desde el menú del usuario
// («Pacientes fijados») en un diálogo. Carga bajo demanda al abrir ese menú o el diálogo.
const canSeePinned = computed(() => !isPaciente.value && Boolean(abilities.value.accessClinical));
const showPinned = ref(false);
const pinnedPatients = ref([]);
const pinnedLoading = ref(false);
const pinnedCount = ref(0);
// Una sola petición a la vez, y el diálogo reutiliza la que acaba de hacer el menú al abrirse (antes se pedía dos
// veces seguidas: revisión N-8).
let pinnedRequest = null;
let pinnedLoadedAt = 0;
const PINNED_REUSE_MS = 30000;

function refreshPinnedPatients({ reuseMs = 0 } = {}) {
    if (!canSeePinned.value) return Promise.resolve();
    if (pinnedRequest) return pinnedRequest;
    if (reuseMs > 0 && pinnedLoadedAt > 0 && Date.now() - pinnedLoadedAt < reuseMs) return Promise.resolve();
    pinnedLoading.value = true;
    pinnedRequest = axios.get(route('v2.pinned-patients'), {
        headers: { Accept: 'application/json' },
    })
        .then(({ data }) => {
            pinnedPatients.value = Array.isArray(data?.patients) ? data.patients : [];
            pinnedCount.value = Number(data?.count ?? 0);
            pinnedLoadedAt = Date.now();
        })
        .catch(() => {
            // Fail silent: nunca romper el layout si el endpoint falla.
        })
        .finally(() => {
            pinnedLoading.value = false;
            pinnedRequest = null;
        });
    return pinnedRequest;
}

function openPinned() {
    showPinned.value = true;
    refreshPinnedPatients({ reuseMs: PINNED_REUSE_MS });
}

function pinnedInitials(name) {
    return String(name || '')
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((s) => s[0]?.toUpperCase() ?? '')
        .join('');
}

function goToPinnedPatient(patientId) {
    showPinned.value = false;
    router.visit(route('v2.patients.show', patientId));
}

function goToPinnedDashboard() {
    showPinned.value = false;
    router.visit(safeRoute('v2.dashboard', {}, '/v2/dashboard'));
}

// ─── Saldo de créditos de IA ───
// Antes: el indicador con número de la barra superior (rojo y negativo cuando el monedero de IA del usuario está en
// números rojos), con sondeo cada 60 s. Ahora el saldo se muestra en el menú del usuario y, solo cuando es negativo o
// crítico, con una marca en el avatar (NavUserMenu.vue). Sin sondeo; la pantalla se entera:
// - al cargar el marco, al cambiar de pantalla y al volver a la pestaña, como mucho una vez cada 5 minutos (el dato se
//   comparte entre montajes del marco en `aiBalanceShared`, porque muchas páginas lo vuelven a montar en cada visita);
// - cada vez que se abre el menú del usuario (siempre se vuelve a pedir).
const canSeeAiBalance = computed(() => !isAsistente.value && !isEnfermeria.value && !isPaciente.value);
const AI_BALANCE_MAX_AGE_MS = 5 * 60 * 1000;
const aiBalance = ref(null);
const aiBalanceFailed = ref(false);
const currentUserId = computed(() => page.props.auth?.user?.id ?? null);

function showSharedAiBalance() {
    const shared = aiBalanceShared;
    if (shared.userId !== currentUserId.value) return;
    aiBalance.value = shared.data;
    aiBalanceFailed.value = !shared.data && shared.failed;
}

async function refreshAiBalance({ force = false } = {}) {
    if (!canSeeAiBalance.value) return;
    const shared = aiBalanceShared;
    // Otro usuario en la misma pestaña (cerró sesión y entró alguien más): nada del anterior se reutiliza.
    if (shared.userId !== currentUserId.value) {
        Object.assign(shared, { userId: currentUserId.value, data: null, failed: false, at: 0, request: null });
    }
    showSharedAiBalance();
    const fresh = shared.at > 0 && Date.now() - shared.at < AI_BALANCE_MAX_AGE_MS;
    if (!force && fresh) return;
    if (!shared.request) {
        const userId = shared.userId;
        shared.request = axios.get('/api/v2/ai-credits/balance-quick', {
            headers: { Accept: 'application/json' },
        })
            .then(({ data }) => {
                if (shared.userId !== userId) return;
                shared.data = data && typeof data === 'object' ? data : null;
                shared.failed = false;
            })
            .catch(() => {
                // Silencioso: se conserva el último dato; si no hay, el menú deja de decir «Consultando saldo...».
                if (shared.userId === userId) shared.failed = true;
            })
            .finally(() => {
                if (shared.userId !== userId) return;
                shared.at = Date.now();
                shared.request = null;
            });
    }
    await shared.request;
    showSharedAiBalance();
}

function onVisibilityChange() {
    if (document.visibilityState === 'visible') refreshAiBalance();
}

watch(() => page.url, () => { refreshAiBalance(); });

function onUserMenuOpen() {
    refreshPinnedPatients();
    refreshAiBalance({ force: true });
}

// ─── Safe Route Helper ───
const safeRoute = (name, params = {}, fallback = null) => {
    try {
        if (typeof route !== 'function') return fallback;
        if (typeof route().has === 'function' && !route().has(name)) return fallback;
        return route(name, params);
    } catch (_error) {
        return fallback;
    }
};

// ─── Navigation Items (role-filtered, grouped) ───
const navItems = computed(() => {
    const items = [];

    // ── PRINCIPAL ──
    if (!isPaciente.value) {
        items.push({ title: tr('Tablero'), icon: 'mdi-view-dashboard-outline', href: safeRoute('v2.dashboard', {}, '/v2/dashboard'), group: 'principal' });
    }

    if (isPaciente.value) {
        items.push({ title: pTr('nav.mi_expediente', tr('Mi Expediente')), icon: 'mdi-card-account-details-outline', href: safeRoute('v2.portal.index', {}, '/v2/portal'), group: 'principal' });
        // Cuestionario de entrada: el paciente captura y actualiza su historia clínica.
        items.push({ title: tr('Mi historia clínica'), icon: 'mdi-clipboard-text-outline', href: safeRoute('v2.portal.intake', {}, '/v2/portal/historia-clinica'), group: 'principal' });
        // Bóveda del paciente: abierta a todos los pacientes desde 2026-11-09 (ya no depende del médico titular).
        if (abilities.value.portalVault) {
            items.push({ title: tr('Mis documentos firmados'), icon: 'mdi-file-certificate-outline', href: safeRoute('c26.portal.signed-documents', {}, '/v2/portal/documentos-firmados'), group: 'principal' });
            items.push({ title: tr('Mi copia'), icon: 'mdi-folder-download-outline', href: safeRoute('c26.portal.copy', {}, '/v2/portal/mi-copia'), group: 'principal' });
            items.push({ title: tr('Mi privacidad'), icon: 'mdi-shield-account-outline', href: safeRoute('c26.portal.privacy', {}, '/v2/portal/privacidad'), group: 'principal' });
        }
    }

    if (!isPaciente.value) {
        items.push({
            title: tr('Pacientes'), icon: 'mdi-account-multiple-outline',
            href: abilities.value.accessClinical ? safeRoute('v2.patients.index', {}, '/v2/patients') : null,
            disabled: !abilities.value.accessClinical, group: 'principal',
        });
        if (canSeeConsultasModule.value) {
            items.push({ title: tr('Consultas'), icon: 'mdi-stethoscope', href: safeRoute('v2.consultations.index', {}, '/v2/consultations'), group: 'principal' });
        }
    }

    // ── CLINICO ──
    // "Dictado Inteligente" se quitó del menú (2026-10-02): solo duplicaba la lista de
    // Consultas. El dictado sigue disponible dentro de la consulta (botón DICTADO).

    if (!isPaciente.value) {
        items.push({
            title: tr('Agenda'), icon: 'mdi-calendar-blank-outline',
            href: abilities.value.accessClinical ? safeRoute('v2.clinical.agenda.index', {}, '/v2/clinical/agenda') : null,
            disabled: !abilities.value.accessClinical, group: 'clinico',
        });
        items.push({ title: tr('Archivos'), icon: 'mdi-folder-outline', href: safeRoute('v2.clinical.doctor-resources.index', {}, '/v2/clinical/doctor-resources'), group: 'clinico' });
        if (canSeeNutritionModule.value) {
            items.push({ title: tr('Nutrición'), icon: 'mdi-silverware-fork-knife', href: safeRoute('v2.settings.diets', {}, '/v2/settings/diets'), group: 'clinico' });
        }
    }

    if (canApproveConsultations.value) {
        items.push({ title: tr('Pendientes'), icon: 'mdi-check-circle-outline', href: safeRoute('v2.consultations.pending-approval', {}, '/v2/consultations/pending-approval'), group: 'clinico' });
    }

    // ── ADMINISTRACION ──
    if (!isPaciente.value && !isEnfermeria.value && !isAsistente.value) {
        items.push({ title: tr('Servicios'), icon: 'mdi-briefcase-outline', href: safeRoute('v2.admin.services.index', {}, '/v2/admin/services'), group: 'admin' });
        items.push({ title: tr('Recibos'), icon: 'mdi-receipt-text-outline', href: safeRoute('v2.admin.receipts.index', {}, '/v2/admin/receipts'), group: 'admin' });
    }

    if (!isPaciente.value && !isEnfermeria.value) {
        items.push({ title: tr('Reportes'), icon: 'mdi-chart-box-outline', href: safeRoute('v2.admin.reports.index', {}, '/v2/admin/reports'), group: 'admin' });
    }
    // Plantillas: solo médicos y administradores, no recepción/asistente.
    if (!isPaciente.value && !isEnfermeria.value && !isAsistente.value) {
        items.push({ title: tr('Plantillas'), icon: 'mdi-file-document-edit-outline', href: safeRoute('v2.admin.templates.index', {}, '/v2/admin/templates'), group: 'admin' });
    }

    if (canManageUsers.value) {
        items.push({ title: tr('Usuarios'), icon: 'mdi-account-edit-outline', href: safeRoute('v2.admin.users.index', {}, '/v2/admin/users'), group: 'admin' });
    }

    if (canInvite.value) {
        items.push({ title: tr('Invitar Médicos'), icon: 'mdi-send-outline', href: safeRoute('v2.invitations.index', {}, '/v2/invitations'), group: 'admin' });
    }

    if (isSuperAdmin.value) {
        items.push({ title: tr('Clientes'), icon: 'mdi-domain', href: safeRoute('v2.admin.clients.index', {}, '/v2/admin/clients'), group: 'admin' });
        items.push({ title: tr('Créditos IA (Admin)'), icon: 'mdi-lightning-bolt-circle', href: safeRoute('v2.admin.ai-credits.dashboard', {}, '/v2/admin/ai-credits'), group: 'admin', newTab: true });
        items.push({ title: tr('Templates Aseguradoras'), icon: 'mdi-file-certificate-outline', href: safeRoute('v2.admin.insurance-templates.index', {}, '/v2/admin/insurance-templates'), group: 'admin' });
        // Registro de vulneraciones de seguridad (LFPDPPP art. 19): solo Super Admin.
        items.push({ title: tr('Vulneraciones'), icon: 'mdi-shield-alert-outline', href: safeRoute('c26.incidents.index', {}, '/v2/admin/vulneraciones'), group: 'admin' });
    }

    // Solicitudes ARCO de los pacientes (Cumplimiento 2026): médicos con el flag y Super Admin.
    if ((isMedico.value && abilities.value.signedDocuments) || isSuperAdmin.value) {
        items.push({ title: tr('Solicitudes ARCO'), icon: 'mdi-scale-balance', href: safeRoute('c26.privacy.arco.index', {}, '/v2/privacidad/arco'), group: 'admin' });
    }

    if (isMedico.value || isSuperAdmin.value) {
        items.push({ title: tr('Mi Equipo'), icon: 'mdi-account-group-outline', href: safeRoute('v2.team.index', {}, '/v2/team'), group: 'admin' });
    }

    // ── SISTEMA ──
    items.push({ title: pTr('nav.mensajes', tr('Mensajes')), icon: 'mdi-email-outline', href: safeRoute('v2.messages.index', {}, '/v2/messages'), group: 'sistema' });
    // Créditos IA: solo médicos / admins. Recepción/Asistente/Enfermería no
    // gestionan créditos ni consumen IA en sus flujos.
    if (!isAsistente.value && !isEnfermeria.value && !isPaciente.value) {
        items.push({ title: tr('Créditos IA'), icon: 'mdi-lightning-bolt-outline', href: safeRoute('v2.ai-credits.index', {}, '/v2/ai-credits'), group: 'sistema', newTab: true });
    }
    items.push({ title: pTr('nav.configuracion', tr('Configuración')), icon: 'mdi-cog-outline', href: safeRoute('v2.settings.index', {}, '/v2/settings'), group: 'sistema' });
    // «Mi copia» (2026-11-28): copia completa y cifrada del expediente. La piden el médico titular y el administrador
    // del establecimiento; el servidor decide el alcance (ExportScope).
    // Solo con su interruptor encendido en el servidor (copia-completa.enabled).
    if (page.props.copia_completa_activa && (isMedico.value || isAdministrador.value || isSuperAdmin.value) && !isPaciente.value) {
        items.push({ title: tr('Mi copia'), icon: 'mdi-folder-lock-outline', href: safeRoute('v2.copia-completa.index', {}, '/v2/mi-copia'), group: 'sistema' });
    }

    if (isSuperAdmin.value) {
        items.push({ title: 'Debug', icon: 'mdi-bug-outline', href: safeRoute('v2.admin.debug.index', {}, '/v2/admin/debug'), group: 'sistema' });
        items.push({ title: tr('Archivos'), icon: 'mdi-file-cabinet', href: safeRoute('v2.files.index', {}, '/v2/files'), group: 'sistema' });
        items.push({ title: tr('Todas las Vistas'), icon: 'mdi-view-grid-outline', href: '#quickAccess', group: 'sistema' });
    }

    // Filter out hidden modules from user customization
    const hidden = page.props.userCustomization?.hidden_modules || [];
    if (hidden.length === 0) return items;

    const titleToModule = {
        'Nutrición': 'nutricion',
        'Bioseñales': 'biosignals',
        'Radiología': 'radiologia',
        'Agenda': 'agenda',
        'Reportes': 'reportes',
    };

    return items.filter(item => {
        const moduleKey = titleToModule[item.title];
        return !moduleKey || !hidden.includes(moduleKey);
    });
});

// Group labels (translated)
const groupLabels = computed(() => ({
    principal: tr('Principal'),
    clinico: tr('Clínico'),
    admin: tr('Administración'),
    sistema: tr('Sistema'),
}));

const groupIcons = {
    admin: 'mdi-briefcase-variant-outline',
    sistema: 'mdi-dots-horizontal-circle-outline',
};

// Get unique groups in order for template rendering
const navGroups = computed(() => {
    const seen = new Set();
    const groups = [];
    for (const item of navItems.value) {
        if (!seen.has(item.group)) {
            seen.add(item.group);
            groups.push(item.group);
        }
    }
    return groups;
});

function itemsInGroup(group) {
    return navItems.value.filter((item) => item.group === group);
}

// Bloques de la barra lateral, como en la muestra: lo de todos los días (principal y clínico) va junto y sin título;
// Administración y Sistema son grupos plegables. Para pacientes todo va en una sola lista.
const navBlocks = computed(() => {
    const blocks = [];
    for (const group of navGroups.value) {
        const items = itemsInGroup(group);
        const collapsible = !isPaciente.value && (group === 'admin' || group === 'sistema');
        const last = blocks[blocks.length - 1];
        if (!collapsible && last && !last.collapsible) {
            last.items.push(...items);
            continue;
        }
        blocks.push({
            key: group,
            title: groupLabels.value[group] ?? group,
            icon: groupIcons[group] || 'mdi-folder-outline',
            collapsible,
            items: [...items],
        });
    }
    return blocks;
});

// ─── Elemento activo: el que coincide con la ruta actual con el prefijo más largo ───
// (antes podían quedar dos encendidos, por ejemplo Consultas y Pendientes, y Ziggy da URL absolutas).
function pathOf(href) {
    try {
        return new URL(href, window.location.origin).pathname.replace(/\/+$/, '') || '/';
    } catch (_error) {
        return String(href || '').split('?')[0].replace(/\/+$/, '') || '/';
    }
}

const currentPath = computed(() => pathOf(page.url));

const activeHref = computed(() => {
    let best = null;
    let bestLength = -1;
    for (const item of navItems.value) {
        if (!item.href || item.href.startsWith('#')) continue;
        const path = pathOf(item.href);
        const matches = currentPath.value === path || currentPath.value.startsWith(`${path}/`);
        if (matches && path.length > bestLength) {
            best = item.href;
            bestLength = path.length;
        }
    }
    return best;
});

function isActive(href) {
    return Boolean(href) && href === activeHref.value;
}

// ─── Grupos plegables: se recuerda lo que el usuario abrió o cerró; si no dijo nada, se abre el que tiene la
// pantalla actual ───
const GROUPS_KEY = 'exclie-nav-grupos';
const navGroupIdPrefix = `nav-grupo-${useId()}`;
function readGroups() {
    try {
        const value = JSON.parse(localStorage.getItem(GROUPS_KEY) || '{}');
        return value && typeof value === 'object' ? value : {};
    } catch (_error) {
        return {};
    }
}
const chosenGroups = ref(readGroups());

function blockHasActive(block) {
    return block.items.some((item) => isActive(item.href));
}

function isBlockOpen(block) {
    const chosen = chosenGroups.value[block.key];
    return typeof chosen === 'boolean' ? chosen : blockHasActive(block);
}

function toggleBlock(block) {
    chosenGroups.value = { ...chosenGroups.value, [block.key]: !isBlockOpen(block) };
    try {
        localStorage.setItem(GROUPS_KEY, JSON.stringify(chosenGroups.value));
    } catch (_error) {
        // Sin almacenamiento local (ventana privada): el grupo se abre igual, solo no se recuerda.
    }
}

function goToRoute(href, newTab = false) {
    // newTab items use native <a target="_blank"> via :href binding;
    // el navegador maneja la navegación sin que aquí se invoque router.visit.
    if (newTab) return;
    if (href === '#quickAccess') {
        showQuickAccessModal.value = true;
    } else if (href) {
        router.visit(href);
    }
}
</script>

<template>
  <v-app :class="{ 'anim-active': activeAnimation !== 'off' }">
    <!-- Background Animation (persiste en todas las paginas) -->
    <BackgroundAnimation />

    <!-- Navigation Drawer -->
    <v-navigation-drawer
      v-model="drawer"
      :rail="isRailMode"
      :permanent="lgAndUp"
      :temporary="!lgAndUp"
      :rail-width="72"
      width="248"
      class="sidebar"
      :class="{ 'sidebar--expandiendo': navExpandiendo }"
    >
      <!-- Logo Header (prepend slot — fixed at top, not scrollable) -->
      <template #prepend>
        <div class="sidebar-header">
          <Link :href="route('v2.dashboard')" class="sidebar-logo" :aria-label="tr('Ir al tablero')">
            <Logo />
            <span v-if="!isRailMode" class="sidebar-marca">Exclie</span>
          </Link>
        </div>
      </template>

      <!-- Scrollable Navigation -->
      <v-list nav density="compact" class="sidebar-nav">
        <template v-for="(block, bIdx) in navBlocks" :key="block.key">
          <v-divider v-if="bIdx > 0" class="sidebar-divisor" />

          <!-- Grupo plegable (Administración, Sistema) -->
          <template v-if="block.collapsible && !isRailMode">
            <!-- El encabezado es un botón que muestra u oculta el grupo (aria-expanded y aria-controls valen en un
                 botón, no en un elemento de lista); va dentro de un elemento de lista para que la lista siga válida. -->
            <div role="listitem">
              <v-list-item
                role="button"
                :prepend-icon="block.icon"
                :title="block.title"
                class="nav-item nav-grupo"
                :class="{ 'nav-grupo--con-activo': !isBlockOpen(block) && blockHasActive(block) }"
                :aria-expanded="String(isBlockOpen(block))"
                :aria-controls="`${navGroupIdPrefix}-${block.key}`"
                @click="toggleBlock(block)"
              >
                <template #append>
                  <v-icon size="18" class="nav-grupo__giro" :class="{ 'nav-grupo__giro--abierto': isBlockOpen(block) }">
                    mdi-chevron-right
                  </v-icon>
                </template>
              </v-list-item>
            </div>
            <v-expand-transition>
              <div v-show="isBlockOpen(block)" :id="`${navGroupIdPrefix}-${block.key}`" class="nav-hijos">
                <v-list-item
                  v-for="item in block.items"
                  :key="item.href || item.title"
                  :prepend-icon="item.icon"
                  :title="item.title"
                  :active="isActive(item.href)"
                  :aria-current="isActive(item.href) ? 'page' : undefined"
                  :disabled="item.disabled"
                  :href="item.newTab ? item.href : undefined"
                  :target="item.newTab ? '_blank' : undefined"
                  :rel="item.newTab ? 'noopener' : undefined"
                  color="primary"
                  class="nav-item"
                  @click="goToRoute(item.href, item.newTab)"
                />
              </div>
            </v-expand-transition>
          </template>

          <!-- Grupo plegable con el menú contraído: el mismo grupo, como un solo icono que abre sus opciones en un menú
               flotante (antes sus opciones salían sueltas y el menú contraído no era el mismo que el expandido). -->
          <div v-else-if="block.collapsible" role="listitem">
            <!-- submenu: se abre con la flecha derecha y deja arriba y abajo para recorrer la barra con el teclado. -->
            <v-menu submenu location="end" :offset="10" content-class="nav-flotante-contenido">
              <template #activator="{ props: menuProps, isActive: menuAbierto }">
                <v-list-item
                  v-bind="menuProps"
                  :prepend-icon="block.icon"
                  :title="block.title"
                  :aria-label="block.title"
                  :active="blockHasActive(block)"
                  role="button"
                  color="primary"
                  class="nav-item nav-grupo"
                >
                  <v-tooltip activator="parent" location="end" :disabled="menuAbierto">
                    {{ block.title }}
                  </v-tooltip>
                </v-list-item>
              </template>
              <v-list nav density="compact" class="nav-flotante" :aria-label="block.title">
                <v-list-subheader class="nav-flotante__titulo">{{ block.title }}</v-list-subheader>
                <v-list-item
                  v-for="item in block.items"
                  :key="item.href || item.title"
                  :prepend-icon="item.icon"
                  :title="item.title"
                  :active="isActive(item.href)"
                  :aria-current="isActive(item.href) ? 'page' : undefined"
                  :disabled="item.disabled"
                  :href="item.newTab ? item.href : undefined"
                  :target="item.newTab ? '_blank' : undefined"
                  :rel="item.newTab ? 'noopener' : undefined"
                  color="primary"
                  class="nav-item nav-item--flotante"
                  @click="goToRoute(item.href, item.newTab)"
                />
              </v-list>
            </v-menu>
          </div>

          <!-- Lista abierta (lo de todos los días; en riel solo el icono, con su nombre en tooltip y aria-label) -->
          <template v-else>
            <v-list-item
              v-for="item in block.items"
              :key="item.href || item.title"
              :prepend-icon="item.icon"
              :title="item.title"
              :active="isActive(item.href)"
              :aria-current="isActive(item.href) ? 'page' : undefined"
              :disabled="item.disabled"
              :href="item.newTab ? item.href : undefined"
              :target="item.newTab ? '_blank' : undefined"
              :rel="item.newTab ? 'noopener' : undefined"
              :aria-label="isRailMode ? item.title : undefined"
              color="primary"
              class="nav-item"
              @click="goToRoute(item.href, item.newTab)"
            >
              <v-tooltip
                v-if="isRailMode"
                activator="parent"
                location="end"
              >
                {{ item.title }}
              </v-tooltip>
            </v-list-item>
          </template>
        </template>
      </v-list>

      <!-- Toggle Button (append slot — fixed at bottom) -->
      <template #append>
        <div v-if="lgAndUp" class="sidebar-footer">
          <div class="d-flex justify-center py-2">
            <v-btn
              icon
              variant="text"
              color="secondary"
              size="small"
              :aria-label="isVerticalNavMini ? tr('Expandir menú') : tr('Contraer menú')"
              @click="toggleNavMini"
            >
              <v-icon size="20">{{ isVerticalNavMini ? 'mdi-chevron-right' : 'mdi-chevron-left' }}</v-icon>
            </v-btn>
          </div>
        </div>
      </template>
    </v-navigation-drawer>

    <!-- App Bar: título de la página, una búsqueda y la campana de avisos -->
    <v-app-bar elevation="0" class="barra-superior">
      <!-- Menu Toggle (Mobile) -->
      <v-app-bar-nav-icon
        v-if="!lgAndUp"
        color="secondary"
        :aria-label="tr('Abrir menú')"
        @click="drawer = !drawer"
      ></v-app-bar-nav-icon>

      <!-- Título de la página (solo si la página lo da) -->
      <div
        v-if="hasTitle"
        v-show="!(busquedaCompacta && busquedaExpandida)"
        class="barra-superior__titulo"
      >
        <slot name="title"></slot>
      </div>

      <BusquedaPacientes
        v-if="puedeBuscar"
        v-model:expandida="busquedaExpandida"
        :compacta="busquedaCompacta"
        class="barra-superior__busqueda"
      />

      <v-spacer></v-spacer>

      <!-- Avisos (la campana es lo único que queda a la vista: decisión de producto, 28-nov-2026) -->
      <v-btn
        v-show="!(busquedaCompacta && busquedaExpandida)"
        icon
        variant="text"
        color="secondary"
        :aria-label="avisosEtiqueta"
        data-test="notifications-toggle"
        @click="router.visit(safeRoute('v2.messages.index', {}, '/v2/messages'))"
      >
        <v-badge
          :model-value="unreadMessagesCount > 0"
          :content="unreadMessagesCount > 99 ? '99+' : String(unreadMessagesCount)"
          color="error"
        >
          <v-icon>mdi-bell-outline</v-icon>
        </v-badge>
        <v-tooltip activator="parent" location="bottom">{{ tr('Avisos') }}</v-tooltip>
      </v-btn>

      <!-- User Menu (incluye fijados, saldo de IA, modo oscuro, fondo, juegos, idioma y soporte) -->
      <div v-show="!(busquedaCompacta && busquedaExpandida)" class="barra-superior__usuario">
        <NavUserMenu
          :es-paciente="isPaciente"
          :fijados-visible="canSeePinned"
          :fijados-total="pinnedCount"
          :saldo-ia-visible="canSeeAiBalance"
          :saldo-ia="aiBalance"
          :saldo-ia-fallo="aiBalanceFailed"
          @abierto="onUserMenuOpen"
          @abrir-fijados="openPinned"
          @abrir-juegos="showGameRoom = true"
        />
      </div>
    </v-app-bar>

    <!-- Main Content -->
    <v-main>
      <!-- Sandbox demo: aviso + switch de vista + captura de contacto -->
      <DemoBanner />

      <!-- Banner de impersonación -->
      <v-alert
        v-if="$page.props.auth?.impersonating"
        type="warning"
        variant="tonal"
        density="comfortable"
        icon="mdi-account-switch"
        class="mx-4 mx-md-6 mt-3 mb-0"
        border="start"
      >
        <div class="d-flex align-center ga-3">
          <div class="flex-grow-1">
            <strong>Estás impersonando</strong> a este usuario. Toda acción quedará registrada.
            <div class="text-caption">Cuenta admin original: {{ $page.props.auth.impersonating.admin_name }}</div>
          </div>
          <v-btn
            color="warning"
            variant="flat"
            size="small"
            prepend-icon="mdi-arrow-left"
            @click="$inertia.post(route('admin.users.stop-impersonating'))"
          >
            Volver a mi cuenta
          </v-btn>
        </div>
      </v-alert>

      <!-- exclie-vista--riel: el menú está contraído; las vistas pueden repartir el ancho que se libera. -->
      <v-container :fluid="true" class="pa-4 pa-md-6 exclie-vista" :class="{ 'exclie-vista--riel': isRailMode }">
        <slot />
      </v-container>
    </v-main>

    <!-- Pacientes fijados (se abre desde el menú del usuario) -->
    <v-dialog v-if="canSeePinned" v-model="showPinned" max-width="440">
      <v-card>
        <div class="d-flex align-center px-5 pt-4 pb-2 ga-2">
          <v-icon size="20" color="primary">mdi-pin-outline</v-icon>
          <span class="text-subtitle-1 font-weight-bold flex-grow-1">{{ tr('Pacientes fijados') }}</span>
          <v-btn variant="text" size="small" color="primary" @click="goToPinnedDashboard">
            {{ tr('Ver todos') }}
          </v-btn>
          <v-btn
            icon="mdi-close"
            variant="text"
            size="small"
            color="secondary"
            :aria-label="tr('Cerrar')"
            @click="showPinned = false"
          />
        </div>
        <v-divider />

        <div v-if="pinnedLoading && pinnedPatients.length === 0" class="pa-6 d-flex justify-center">
          <v-progress-circular indeterminate color="primary" size="28" width="3" />
        </div>

        <v-list
          v-else-if="pinnedPatients.length > 0"
          density="compact"
          nav
          max-height="420"
          class="overflow-y-auto py-2"
        >
          <v-list-item
            v-for="p in pinnedPatients"
            :key="p.id"
            @click="goToPinnedPatient(p.patient_id)"
          >
            <template #prepend>
              <v-avatar color="primary-container" size="36">
                <span class="text-caption font-weight-bold">{{ pinnedInitials(p.name) }}</span>
              </v-avatar>
            </template>
            <v-list-item-title class="font-weight-medium">{{ p.name }}</v-list-item-title>
            <v-list-item-subtitle>{{ p.reason }}</v-list-item-subtitle>
            <template #append>
              <v-chip :color="p.color" size="x-small" label>{{ p.status }}</v-chip>
            </template>
          </v-list-item>
        </v-list>

        <div v-else class="pa-6 text-center text-medium-emphasis">
          <v-icon size="40" color="primary" class="mb-2">mdi-pin-outline</v-icon>
          <div class="text-body-2">{{ tr('Sin pacientes fijados') }}</div>
          <div class="text-caption">{{ tr('Fija pacientes desde el Tablero') }}</div>
        </div>
      </v-card>
    </v-dialog>

    <!-- Novedades del personal (una vez por publicación; se reabre desde el menú de usuario) -->
    <NovedadesDialog />

    <!-- Snackbar Global -->
    <v-snackbar
      v-model="snackbar.visible.value"
      :color="snackbar.color.value"
      :timeout="snackbar.timeout.value"
      location="bottom center"
      rounded="pill"
      class="mb-4"
    >
      <div class="d-flex align-center ga-2">
        <v-icon v-if="snackbar.icon.value" :icon="snackbar.icon.value" />
        <span>{{ snackbar.message.value }}</span>
      </div>

      <template #actions>
        <v-btn variant="text" icon="mdi-close" size="small" @click="snackbar.visible.value = false" />
      </template>
    </v-snackbar>

    <!-- Confirm Dialog Global -->
    <v-dialog v-model="confirmDialog.isOpen.value" max-width="440" persistent>
      <v-card rounded="xl">
        <v-card-text class="text-center pt-8 pb-4">
          <v-icon
            :icon="confirmDialog.dialogIcon.value"
            size="64"
            :color="confirmDialog.confirmColor.value"
            class="mb-4"
          />
          <h3 class="text-h6 mb-2">{{ confirmDialog.title.value }}</h3>
          <p class="text-body-1 text-medium-emphasis">{{ confirmDialog.message.value }}</p>
        </v-card-text>

        <v-card-actions class="pa-4 pt-0">
          <v-spacer />
          <v-btn
            variant="text"
            @click="confirmDialog.handleCancel()"
          >
            {{ confirmDialog.cancelText.value }}
          </v-btn>
          <v-btn
            :color="confirmDialog.confirmColor.value"
            variant="flat"
            :prepend-icon="confirmDialog.confirmIcon.value || undefined"
            :loading="confirmDialog.loading.value"
            @click="confirmDialog.handleConfirm()"
          >
            {{ confirmDialog.confirmText.value }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <AdminQuickAccess v-model:visible="showQuickAccessModal" />

    <!-- Game Room (lazy loaded) -->
    <GameRoom v-model="showGameRoom" />

    <!-- El Residente — asistente IA contextual -->
    <ResidenteDrawer />

    <!-- El Acompañante — apoyo emocional del paciente (piloto por allowlist) -->
    <AcompananteDrawer />
  </v-app>
</template>

<style scoped>
/* ─── Barra lateral clara (la muestra: lateral #FAFBFC, línea fina, elemento activo en acento suave) ─── */
.sidebar {
  border-right: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)) !important;
}

.sidebar-header {
  display: flex;
  align-items: center;
  min-height: 64px;
  padding: 0 22px;
  transition: padding 0.2s ease;
}

.v-navigation-drawer--rail .sidebar-header {
  justify-content: center;
  padding: 0;
}

.sidebar-logo {
  display: flex;
  align-items: center;
  gap: 10px;
  text-decoration: none;
  color: rgb(var(--v-theme-on-surface));
  border-radius: 10px;
}

.sidebar-marca {
  font-weight: 650;
  font-size: 1rem;
  letter-spacing: -0.01em;
}

.sidebar-nav {
  padding: 4px 0 8px !important;
  background: transparent !important;
  /* Icono y texto juntos, como la muestra (Vuetify deja 32 px). */
  --v-list-prepend-gap: 14px;
}

.sidebar-divisor {
  margin: 10px 20px;
}

.nav-item {
  margin: 2px 12px !important;
  min-height: 40px !important;
  border-radius: 10px !important;
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  transition: background-color 200ms cubic-bezier(0.2, 0.7, 0.2, 1), color 200ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

.nav-item:not(.v-list-item--active):hover {
  color: rgb(var(--v-theme-on-surface));
}

.nav-item :deep(.v-list-item-title) {
  font-size: 0.9375rem;
  letter-spacing: normal;
}

.nav-item.v-list-item--active :deep(.v-list-item-title) {
  font-weight: 600;
}

/* Elemento activo: texto e icono en on-primary-container (el tono fuerte del acento). Sobre el fondo activo
   (currentColor a --v-activated-opacity) encima de la barra lateral da 6.23:1 en claro y 9.03:1 en oscuro; con primary
   daba 4.39:1 en claro (revisión N-3). Medido en tests/js/temaExclie.test.mjs. Gana a .text-primary de Vuetify. */
.nav-item.v-list-item--active {
  color: rgb(var(--v-theme-on-primary-container)) !important;
}

.nav-item :deep(.v-list-item__prepend > .v-icon) {
  font-size: 21px;
}

.nav-item :deep(.v-list-item__prepend > .v-icon) {
  opacity: 1;
}

/* ─── Menú contraído (riel de 72 px): solo el icono, centrado; el nombre va en el tooltip y en aria-label ───
   Antes la etiqueta seguía en la fila y, con el hueco icono-texto de 14 px, se alcanzaban a ver dos letras. */
/* El icono (21 px) queda centrado en los 48 px del elemento con un margen fijo y alineado al inicio, no con
   justify-items: center: así no salta al centro de la fila mientras el cajón todavía se encoge de 248 a 72 px. */
.v-navigation-drawer--rail .nav-item {
  grid-template-areas: "prepend";
  grid-template-columns: 1fr;
  justify-items: start;
  padding-inline: 13.5px 0 !important;
}

.v-navigation-drawer--rail .nav-item :deep(.v-list-item__content),
.v-navigation-drawer--rail .nav-item :deep(.v-list-item__append),
.v-navigation-drawer--rail .nav-item :deep(.v-list-item__spacer) {
  display: none;
}

/* Grupo con el menú contraído: si la pantalla actual está dentro se marca con el mismo estado activo que cualquier
   opción (:active), y abierto lo tiñe Vuetify (aria-expanded). */

/* Al expandir, las etiquetas y la marca entran con un desvanecido mientras el cajón alcanza su ancho. */
.sidebar--expandiendo .nav-item :deep(.v-list-item__content),
.sidebar--expandiendo .nav-item :deep(.v-list-item__append),
.sidebar--expandiendo .sidebar-marca {
  animation: nav-texto-entra 320ms cubic-bezier(0.2, 0.7, 0.2, 1) both;
}

@keyframes nav-texto-entra {
  0%, 40% { opacity: 0; }
  100% { opacity: 1; }
}

.nav-hijos .nav-item {
  padding-inline-start: 20px !important;
}

.nav-grupo__giro {
  transition: transform 200ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

.nav-grupo__giro--abierto {
  transform: rotate(90deg);
}

/* Grupo cerrado que contiene la pantalla actual: se marca para que no se pierda dónde estás. */
.nav-grupo--con-activo {
  color: rgb(var(--v-theme-primary));
}

/* ─── Barra superior ─── */
.barra-superior__titulo {
  flex: 0 1 auto;
  min-width: 0;
  max-width: 34%;
  margin-inline: 16px 8px;
  font-weight: 650;
  font-size: 1.0625rem;
  letter-spacing: -0.01em;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  display: flex;
  align-items: center;
  gap: 8px;
}

.barra-superior__busqueda {
  margin-inline: 16px;
}

.barra-superior__usuario {
  margin-inline: 4px 12px;
}

@media (max-width: 959.98px) {
  .barra-superior__titulo {
    max-width: none;
    flex: 1 1 auto;
    margin-inline: 4px;
  }

  .barra-superior__busqueda {
    margin-inline: 4px;
  }

  .barra-superior__usuario {
    margin-inline: 0 8px;
  }
}

/* Sin menú lateral fijo (menos de 1280 px) la barra empieza en 0. Si la página es más ancha que la pantalla (agenda,
   reportes, editar consulta en teléfono), el navegador del teléfono estira todo lo «fixed» a ese ancho y la campana y
   el avatar quedaban fuera de la vista; 100vw es el ancho de la pantalla, así que la barra no pasa de ahí. El
   contenido no se toca: lo que desborda sigue alcanzable y las barras «sticky» de la consulta siguen pegándose. */
@media (max-width: 1279.98px) {
  .barra-superior {
    max-width: 100vw;
  }
}
</style>

<style>
/* ─── Marco del sistema V2 (tema sereno, 28-nov-2026) ─── */

/* Barra superior: blanca y translúcida con desenfoque, con línea fina abajo; por encima del contenido */
.v-app-bar.barra-superior {
  background-color: rgba(var(--v-theme-surface), 0.92) !important;
  -webkit-backdrop-filter: saturate(1.4) blur(10px);
  backdrop-filter: saturate(1.4) blur(10px);
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)) !important;
  box-shadow: none !important;
  z-index: 1004 !important;
}
.v-app-bar.barra-superior .v-toolbar__content {
  background-color: transparent !important;
  box-shadow: none !important;
}

/* Navegación lateral de las páginas (no temporal): transparente, como antes */
.v-navigation-drawer:not(.v-navigation-drawer--temporary) {
  background-color: transparent !important;
}

/* Drawers temporales (paneles laterales) — fondo sólido con elevación */
.v-navigation-drawer--temporary {
  background-color: rgb(var(--v-theme-surface)) !important;
  box-shadow: -4px 0 24px rgba(0, 0, 0, 0.15) !important;
}

/* Barra lateral principal: un tono apenas distinto del contenido (color «sidebar» del tema) */
.v-navigation-drawer.sidebar {
  background-color: rgb(var(--v-theme-sidebar)) !important;
}

/* Menú flotante de un grupo con el menú lateral contraído (va fuera del cajón: estilos globales) */
/* Sin transiciones CSS en su contenedor: con «movimiento reducido», exclie-tema.css pone 0.01 ms a todas las
   propiedades (transition-property queda en all), así que top y left también «transicionaban»; Vuetify volvía a medir
   en el mismo cuadro, leía la caja anterior y lo dejaba al doble de su posición (medido el 29-nov-2026). Su entrada la
   anima Vuetify con la API de animaciones, no con transiciones, así que no se pierde. */
.nav-flotante-contenido {
  transition: none !important;
}
.nav-flotante {
  min-width: 232px;
  padding: 6px !important;
  --v-list-prepend-gap: 14px;
}
.nav-flotante .nav-flotante__titulo {
  min-height: 32px;
  padding-inline: 12px !important;
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}
.nav-flotante .nav-item--flotante {
  min-height: 40px !important;
  border-radius: 10px !important;
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}
.nav-flotante .nav-item--flotante .v-list-item-title {
  font-size: 0.9375rem;
  letter-spacing: normal;
}
.nav-flotante .nav-item--flotante.v-list-item--active {
  color: rgb(var(--v-theme-on-primary-container)) !important;
}
.nav-flotante .nav-item--flotante.v-list-item--active .v-list-item-title {
  font-weight: 600;
}

/* Contenido principal */
.v-main {
  background: transparent !important;
}

/* Tarjetas sin sombra y sin fondo propio sobre el fondo blanco (el fondo animado, si está encendido, se ve
   detrás). Las que la página pinta con un color (bg-*) lo conservan: antes quedaban transparentes con su texto
   claro encima, ilegible. */
.v-main .v-card {
  box-shadow: none !important;
}
.v-main .v-card:not([class*="bg-"]) {
  background-color: transparent !important;
}

/* Data tables */
.v-main .v-data-table,
.v-main .v-table {
  background: transparent !important;
}

.v-main .v-data-table .v-table__wrapper {
  background: transparent !important;
}

/* Tabs */
.v-main .v-tabs,
.v-main .v-tab {
  background-color: transparent !important;
}

/* Sheets */
.v-main .v-sheet:not([class*="bg-"]) {
  background-color: transparent !important;
}

/* Dialogs/overlays mantienen fondo solido siempre */
.v-overlay__content .v-card:not([class*="bg-"]),
.v-overlay__content .v-card--variant-elevated:not([class*="bg-"]),
.v-overlay__content .v-card--variant-flat:not([class*="bg-"]),
.v-overlay__content .v-sheet:not([class*="bg-"]) {
  background-color: rgb(var(--v-theme-surface)) !important;
}
</style>

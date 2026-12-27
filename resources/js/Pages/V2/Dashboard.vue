<script setup lang="ts">
// Tablero de inicio (acordado con el responsable del producto el 28-nov-2026): la agenda del día arriba y, debajo,
// los indicadores del médico
// con su periodo. El panel de pacientes en seguimiento y el diálogo para fijar uno siguen aquí, como antes.
import { computed, onMounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import AgendaHoy from '@/Components/V2/Tablero/AgendaHoy.vue';
import CifraAnimada from '@/Components/V2/Tablero/CifraAnimada.vue';
import GraficaConsultas from '@/Components/V2/Tablero/GraficaConsultas.vue';
import GuiaPrimerosPasos from '@/Components/V2/Tablero/GuiaPrimerosPasos.vue';
import SelectorPeriodo from '@/Components/V2/Tablero/SelectorPeriodo.vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

type Alcance = 'propio' | 'medico' | 'equipo' | 'establecimiento' | 'ninguno';

interface OpcionPeriodo {
    id: string;
    label: string;
    enabled: boolean;
}

interface Barra {
    label: string;
    title: string;
    partial: boolean;
    total: number;
    first_time: number;
    follow_up: number;
}

interface Cifras {
    range: { from: string; to: string };
    buckets: Barra[];
    totals: { consultations: number; first_time: number; follow_up: number };
    comparison:
        | { available: true; previous_total: number; delta_pct: number | null; range_label: string }
        | { available: false; needs: string };
    returning: { new_previous: number; returned: number } | null;
}

interface Indicadores {
    scope: Alcance;
    scope_label: string | null;
    // Solo administración: «Mi consulta», «Todo el establecimiento» y cada médico del establecimiento.
    scope_choices: { selected: string; options: { value: string; label: string }[] } | null;
    period: { selected: string; suggested: string; options: OpcionPeriodo[] };
    history: { first_consulted_on: string; days: number } | null;
    figures: Cifras | null;
}

interface Cita {
    id: number;
    time: string;
    patient_name: string;
    patient_id: number | null;
    is_new_patient: boolean;
    appointment_type: string;
    status: string;
    status_label: string;
    attended: boolean;
    is_next: boolean;
}

interface Fijado {
    id: number;
    patient_id: number;
    name: string;
    status: string | null;
    reason: string;
}

interface Reciente {
    id: number;
    date: string | null;
    time: string | null;
    patient: string;
    patient_id: number;
    doctor: string | null;
}

const props = defineProps<{
    indicators: Indicadores;
    todayAppointments: Cita[];
    resultsRecent: number;
    pinnedPatients: Fijado[];
    // Perezosa: no viene al cargar; llega cuando se abre el bloque «Últimas consultas».
    latestConsultations?: Reciente[] | null;
    today: { date: string; label: string; hour: number; timezone: string; greeting_name: string };
    quickAccess?: boolean;
}>();

const page = usePage();

// ── Encabezado ──────────────────────────────────────────────────────────────────────────────────────────────────
// El nombre (con título solo si hay certeza, y nunca «Dr.» a quien no es médico) lo arma el servidor: DashboardGreeting.
const saludo = computed(() => {
    const h = props.today.hour;
    const momento = h >= 5 && h < 12 ? tr('Buenos días') : h >= 12 && h < 19 ? tr('Buenas tardes') : tr('Buenas noches');

    return props.today.greeting_name ? `${momento}, ${props.today.greeting_name}` : momento;
});

// Recepción o enfermería sin equipo: su tablero es la agenda y «Por atender», sin indicadores.
const sinIndicadores = computed(() => props.indicators.scope === 'ninguno');
const sinHistoria = computed(() => props.indicators.history === null);
const proxima = computed(() => props.todayAppointments.find((c) => c.is_next) ?? null);

const resumenDia = computed(() => {
    const n = props.todayAppointments.length;
    if (n === 0) {
        return `${props.today.label} · ${sinHistoria.value && !sinIndicadores.value ? 'Bienvenido a Exclie' : 'Sin citas hoy'}`;
    }
    const citas = n === 1 ? tr('1 cita hoy') : tr`${n} citas hoy`;

    return proxima.value
        ? `${props.today.label} · ${citas}, la próxima a las ${proxima.value.time}`
        : `${props.today.label} · ${citas}`;
});

// La fila «Hoy / Por atender» se esconde solo cuando no hay nada que mostrar en ella (médico que empieza). Para quien
// no tiene indicadores es todo su tablero: siempre se muestra.
const mostrarHoy = computed(() => sinIndicadores.value
    || !sinHistoria.value
    || props.todayAppointments.length > 0
    || props.resultsRecent > 0
    || props.pinnedPatients.length > 0);

// ── Indicadores y periodo ───────────────────────────────────────────────────────────────────────────────────────
const cifras = computed(() => props.indicators.figures);
const alcance = computed(() => props.indicators.scope);
const periodo = computed(() => props.indicators.period.selected);
const diasHistoria = computed(() => props.indicators.history?.days ?? 0);

const tituloSeccion = computed(() => ({
    propio: tr('Tu consulta'),
    medico: tr`Consulta de ${props.indicators.scope_label || tr('un médico')}`,
    equipo: tr('Consulta de tu equipo'),
    establecimiento: tr('El establecimiento'),
    ninguno: '',
}[alcance.value]));

// Selector de alcance (solo administración). Cambiarlo recarga solo los indicadores; el periodo se conserva.
const opcionesAlcance = computed(() => props.indicators.scope_choices?.options ?? []);
const alcanceElegido = computed(() => props.indicators.scope_choices?.selected ?? '');

function cambiarAlcance(valor: string | null): void {
    if (!valor || valor === alcanceElegido.value) {
        return;
    }
    cambiando.value = true;
    router.reload({
        only: ['indicators'],
        data: { alcance: valor },
        onFinish: () => {
            cambiando.value = false;
        },
    });
}

const notaPeriodo = computed(() => {
    if (sinHistoria.value) {
        return tr('Aún no hay consultas registradas.');
    }
    const cerrados = props.indicators.period.options.some((o) => !o.enabled);
    if (cerrados) {
        const d = diasHistoria.value;
        const llevas = alcance.value === 'propio'
            ? (d === 0 ? tr('Empiezas hoy en Exclie.') : tr`Llevas ${d} ${d === 1 ? tr('día') : tr('días')} en Exclie.`)
            : (d === 0 ? tr('La historia empieza hoy.') : tr`Hay ${d} ${d === 1 ? tr('día') : tr('días')} de historia.`);

        return tr`${llevas} Los demás periodos se abren conforme haya más historia.`;
    }

    const { selected, suggested, options } = props.indicators.period;
    if (selected !== suggested) {
        const sugerido = options.find((o) => o.id === suggested)?.label.toLowerCase() ?? suggested;

        return alcance.value === 'propio'
            ? tr`Periodo elegido por ti; el sugerido según tu tiempo en Exclie es ${sugerido}. Se recuerda tu elección.`
            : tr`Periodo elegido por ti; el sugerido según la historia registrada es ${sugerido}. Se recuerda tu elección.`;
    }

    return alcance.value === 'propio'
        ? tr('Periodo sugerido según tu tiempo en Exclie. Puedes cambiarlo; se recuerda tu elección.')
        : tr('Periodo sugerido según la historia registrada. Puedes cambiarlo; se recuerda tu elección.');
});

const comparacion = computed((): { flecha: string; sube: boolean; resto: string } => {
    const f = cifras.value;
    if (!f) {
        return { flecha: '', sube: false, resto: '' };
    }
    if (diasHistoria.value < 7) {
        return { flecha: '', sube: false, resto: alcance.value === 'propio' ? tr('Tu primera semana') : tr('Primera semana de historia') };
    }
    const c = f.comparison;
    if (!c.available) {
        return { flecha: '', sube: false, resto: tr`Comparación disponible al cumplir ${c.needs}` };
    }
    if (c.previous_total === 0 || c.delta_pct === null) {
        return { flecha: '', sube: false, resto: tr('Sin consultas en el periodo anterior') };
    }
    const frente = periodo.value === '7d'
        ? tr('frente a los 7 días anteriores')
        : periodo.value === '15d'
            ? tr('frente a los 15 días anteriores')
            : tr`frente al ${c.range_label}`;
    if (c.delta_pct === 0) {
        return { flecha: '', sube: false, resto: tr`Sin cambio ${frente}` };
    }

    return {
        flecha: `${c.delta_pct > 0 ? '▲' : '▼'} ${Math.abs(c.delta_pct)} %`,
        sube: c.delta_pct > 0,
        resto: frente,
    };
});

const textoNuevos = computed(() => ({
    propio: tr('primera consulta contigo'),
    medico: tr('primera consulta con este médico'),
    equipo: tr('primera consulta con su médico'),
    establecimiento: tr('primera consulta con cada médico'),
    ninguno: '',
}[alcance.value]));

const textoSubsecuentes = computed(() => {
    const t = cifras.value?.totals;
    if (!t || t.consultations === 0) {
        return '';
    }
    const pct = Math.round((t.follow_up / t.consultations) * 100);

    return alcance.value === 'propio'
        ? tr`${pct} % de tus consultas son de pacientes que regresan`
        : tr`${pct} % de las consultas son de pacientes que regresan`;
});

const textoRegreso = computed(() => {
    const r = cifras.value?.returning;
    if (!r) {
        return '';
    }
    const pct = Math.round((r.returned / r.new_previous) * 100);
    if (r.new_previous === 1) {
        return r.returned === 1
            ? tr('El paciente nuevo del periodo anterior ya regresó.')
            : tr('El paciente nuevo del periodo anterior aún no regresa.');
    }

    return `De los ${r.new_previous.toLocaleString('es-MX')} pacientes nuevos del periodo anterior, `
        + `${r.returned.toLocaleString('es-MX')} ya ${r.returned === 1 ? 'regresó' : 'regresaron'} (${pct} %).`;
});

const hayParcial = computed(() => cifras.value?.buckets.some((b) => b.partial) ?? false);

// El periodo elegido se recuerda en este navegador, por usuario (si el navegador no deja guardar, no pasa nada).
const cambiando = ref(false);
const claveMemoria = computed(() => `exclie.tablero.periodo.${(page.props as any).auth?.user?.id ?? 'anon'}`);

function leerMemoria(): string | null {
    try {
        return window.localStorage.getItem(claveMemoria.value);
    } catch {
        return null;
    }
}

function guardarMemoria(id: string): void {
    try {
        window.localStorage.setItem(claveMemoria.value, id);
    } catch {
        // Navegador sin almacenamiento: el periodo solo dura esta visita.
    }
}

function cargarPeriodo(id: string): void {
    cambiando.value = true;
    router.reload({
        only: ['indicators'],
        data: { periodo: id },
        onFinish: () => {
            cambiando.value = false;
        },
    });
}

function cambiarPeriodo(id: string): void {
    guardarMemoria(id);
    cargarPeriodo(id);
}

// Al entrar: si el médico eligió otro periodo antes, sigue abierto para su historia y la dirección no trae uno, se
// pide ese. Se decide antes de pintar para no mostrar un instante el sugerido.
const periodoRecordado = (() => {
    if (typeof window === 'undefined' || new URLSearchParams(window.location.search).has('periodo')) {
        return null;
    }
    const guardado = leerMemoria();
    const abierto = props.indicators.period.options.some((o) => o.id === guardado && o.enabled);

    return guardado && abierto && guardado !== props.indicators.period.selected ? guardado : null;
})();

if (periodoRecordado) {
    cambiando.value = true;
}

onMounted(() => {
    if (periodoRecordado) {
        cargarPeriodo(periodoRecordado);
    }
});

// ── Últimas consultas (plegado; se piden al abrir, con la visibilidad de siempre) ─────────────────────────────────
const recientesAbierto = ref(false);
const cargandoRecientes = ref(false);
const recientes = computed(() => props.latestConsultations ?? null);

function alternarRecientes(): void {
    recientesAbierto.value = !recientesAbierto.value;
    if (recientesAbierto.value && recientes.value === null && !cargandoRecientes.value) {
        cargandoRecientes.value = true;
        router.reload({
            only: ['latestConsultations'],
            onFinish: () => {
                cargandoRecientes.value = false;
            },
        });
    }
}

// ── Pacientes en seguimiento (panel lateral y diálogo para fijar) ──────────────────────────────────────────────
const showFollowUpPanel = ref(false);
const showPinDialog = ref(false);
const pinSearch = ref('');
const pinSearchResults = ref<any[]>([]);
const selectedPatientToPin = ref<any>(null);
const pinStatus = ref('Nuevo');
const pinReason = ref('');

function openFollowUpPanel(): void {
    showFollowUpPanel.value = true;
}

function openPinDialog(): void {
    showPinDialog.value = true;
}

function goToPatient(patientId: number): void {
    router.visit(route('v2.patients.show', patientId));
}

function getPatientInitials(name: string): string {
    return name.split(' ').slice(0, 2).map((p) => p[0] ?? '').join('').toUpperCase();
}

function getFollowUpStatusColor(status: string | null): string {
    const colors: Record<string, string> = {
        Critico: 'error',
        'Crítico': 'error',
        'Observación': 'warning',
        Nuevo: 'info',
        Estable: 'success',
        Alta: 'secondary',
    };

    return (status && colors[status]) || 'info';
}

const searchPatientsForPin = useDebounceFn(async () => {
    if (pinSearch.value.length < 2) {
        pinSearchResults.value = [];

        return;
    }
    try {
        const response = await fetch(`/api/patients/search?query=${encodeURIComponent(pinSearch.value)}&light=1`);
        const data = await response.json();
        pinSearchResults.value = Array.isArray(data) ? data : (data.patients || []);
    } catch (e) {
        console.error('Search error:', e);
        pinSearchResults.value = [];
    }
}, 300);

function selectPatientToPin(patient: any): void {
    selectedPatientToPin.value = patient;
}

function pinPatient(): void {
    if (!selectedPatientToPin.value) {
        return;
    }
    router.post(route('dashboard.pin', selectedPatientToPin.value.id), {
        status: pinStatus.value,
        reason: pinReason.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            showPinDialog.value = false;
            showFollowUpPanel.value = false;
            pinSearch.value = '';
            pinSearchResults.value = [];
            selectedPatientToPin.value = null;
            pinStatus.value = 'Nuevo';
            pinReason.value = '';
        },
    });
}
</script>

<template>
    <Head title="Inicio — Exclie V2" />

    <LayoutV2>
        <template #title v-contexto:navegacion>
            Inicio
        </template>

        <div class="tablero">
            <!-- Encabezado -->
            <div class="cabeza">
                <div>
                    <h1>{{ saludo }}</h1>
                    <p>{{ resumenDia }}</p>
                </div>
                <div class="acciones">
                    <v-btn variant="tonal" rounded="pill" class="text-none" @click="router.visit(route('v2.clinical.agenda.index'))">
                        Agendar cita
                    </v-btn>
                    <v-btn color="primary" variant="flat" rounded="pill" class="text-none" @click="router.visit(route('v2.patients.index', { create: true }))">
                        Nuevo paciente
                    </v-btn>
                </div>
            </div>

            <!-- Hoy y Por atender -->
            <div v-if="mostrarHoy" class="dos">
                <section aria-labelledby="t-hoy">
                    <h2 id="t-hoy">Hoy</h2>
                    <AgendaHoy :appointments="todayAppointments" />
                </section>
                <section aria-labelledby="t-pend">
                    <h2 id="t-pend">Por atender</h2>
                    <div class="tarjeta">
                        <Link :href="route('v2.patients.index')" class="pend">
                            <b class="num">{{ resultsRecent.toLocaleString('es-MX') }}</b>
                            <span>{{ resultsRecent === 1 ? 'resultado recibido' : 'resultados recibidos' }} en los últimos 7 días</span>
                            <v-icon size="18" class="chevron">mdi-chevron-right</v-icon>
                        </Link>
                        <!-- Con cero, la fila es la acción de fijar: es la única entrada a esa función. -->
                        <button v-if="pinnedPatients.length > 0" type="button" class="pend" @click="openFollowUpPanel">
                            <b class="num">{{ pinnedPatients.length }}</b>
                            <span>{{ pinnedPatients.length === 1 ? 'paciente en seguimiento' : 'pacientes en seguimiento' }}</span>
                            <v-icon size="18" class="chevron">mdi-chevron-right</v-icon>
                        </button>
                        <button v-else type="button" class="pend accion" @click="openPinDialog">
                            <v-icon size="22" class="icono-accion">mdi-pin-outline</v-icon>
                            <span>Fijar un paciente para darle seguimiento</span>
                            <v-icon size="18" class="chevron">mdi-plus</v-icon>
                        </button>
                    </div>
                </section>
            </div>

            <!-- Indicadores (no para recepción ni enfermería sin equipo: su tablero es lo de arriba) -->
            <section
                v-if="!sinIndicadores"
                aria-labelledby="t-cons"
                class="consulta"
                :class="{ cambiando }"
                :aria-busy="cambiando ? 'true' : 'false'"
            >
                <div class="fila-titulo">
                    <div class="titulo-alcance">
                        <h2 id="t-cons">{{ tituloSeccion }}</h2>
                        <v-select
                            v-if="opcionesAlcance.length"
                            :model-value="alcanceElegido"
                            :items="opcionesAlcance"
                            item-title="label"
                            item-value="value"
                            label="Ver"
                            density="compact"
                            variant="outlined"
                            hide-details
                            :disabled="cambiando"
                            class="selector-alcance"
                            @update:model-value="cambiarAlcance"
                        />
                    </div>
                    <SelectorPeriodo
                        :options="indicators.period.options"
                        :model-value="periodo"
                        :busy="cambiando"
                        @update:model-value="cambiarPeriodo"
                    />
                </div>
                <p class="nota">{{ notaPeriodo }}</p>

                <GuiaPrimerosPasos v-if="!cifras" :scope="alcance" />

                <div v-else class="con-datos">
                    <dl class="cifras">
                        <div class="cifra">
                            <dt>Consultas</dt>
                            <dd><CifraAnimada :value="cifras.totals.consultations" /></dd>
                            <dd class="detalle">
                                <span v-if="comparacion.flecha" :class="comparacion.sube ? 'sube' : 'baja'">
                                    <span aria-hidden="true">{{ comparacion.flecha.charAt(0) }}</span>
                                    <span class="solo-lector">{{ comparacion.sube ? 'Sube' : 'Baja' }}</span>
                                    {{ comparacion.flecha.slice(2) }}
                                </span>
                                {{ comparacion.resto }}
                            </dd>
                        </div>
                        <div class="cifra">
                            <dt>Pacientes nuevos</dt>
                            <dd><CifraAnimada :value="cifras.totals.first_time" /></dd>
                            <dd class="detalle">{{ textoNuevos }}</dd>
                        </div>
                        <div class="cifra">
                            <dt>Subsecuentes</dt>
                            <dd><CifraAnimada :value="cifras.totals.follow_up" /></dd>
                            <dd class="detalle">{{ textoSubsecuentes }}</dd>
                        </div>
                    </dl>

                    <template v-if="cifras.totals.consultations > 0">
                        <div class="leyenda">
                            <span><i class="muestra-n" />Pacientes nuevos</span>
                            <span><i class="muestra-s" />Subsecuentes</span>
                            <span v-if="hayParcial">Barra tenue: periodo en curso</span>
                        </div>
                        <GraficaConsultas :buckets="cifras.buckets" />
                    </template>
                    <p v-else class="sin-periodo">Sin consultas en este periodo.</p>

                    <p v-if="textoRegreso" class="regreso">{{ textoRegreso }}</p>
                </div>
            </section>

            <!-- Últimas consultas: plegado; al abrirse se piden al servidor con la visibilidad de siempre. -->
            <section class="recientes" aria-labelledby="t-recientes">
                <button
                    type="button"
                    class="recientes-cabeza"
                    :aria-expanded="recientesAbierto ? 'true' : 'false'"
                    aria-controls="lista-recientes"
                    @click="alternarRecientes"
                >
                    <h2 id="t-recientes">Últimas consultas</h2>
                    <v-icon size="18" class="giro" :class="{ abierto: recientesAbierto }">mdi-chevron-down</v-icon>
                </button>
                <div v-show="recientesAbierto" id="lista-recientes" class="tarjeta">
                    <div v-if="cargandoRecientes && recientes === null" class="recientes-vacio">Cargando…</div>
                    <template v-else-if="recientes && recientes.length">
                        <Link
                            v-for="c in recientes"
                            :key="c.id"
                            :href="route('v2.consultations.show', c.id)"
                            class="reciente"
                        >
                            <span class="fecha num">{{ c.date }}<small>{{ c.time }}</small></span>
                            <span class="quien">
                                <b>{{ c.patient }}</b>
                                <small v-if="c.doctor">{{ c.doctor }}</small>
                            </span>
                            <v-icon size="18" class="chevron">mdi-chevron-right</v-icon>
                        </Link>
                    </template>
                    <div v-else-if="recientes" class="recientes-vacio">No hay consultas recientes.</div>
                </div>
            </section>
        </div>

        <!-- Panel lateral: pacientes en seguimiento -->
        <v-navigation-drawer v-model="showFollowUpPanel" location="right" temporary width="400">
            <div class="pa-4">
                <div class="d-flex justify-space-between align-center mb-2">
                    <h3 class="text-h6 font-weight-bold">Pacientes en seguimiento</h3>
                    <v-btn icon="mdi-close" variant="text" size="small" aria-label="Cerrar" @click="showFollowUpPanel = false" />
                </div>
                <p class="text-body-2 text-medium-emphasis">
                    Pacientes marcados para monitoreo rápido.
                </p>
            </div>

            <v-divider />

            <v-list v-if="pinnedPatients.length > 0">
                <v-list-item
                    v-for="pinned in pinnedPatients"
                    :key="pinned.id"
                    class="cursor-pointer"
                    @click="goToPatient(pinned.patient_id)"
                >
                    <template #prepend>
                        <v-avatar color="primary" size="40">
                            <span class="text-caption font-weight-medium">{{ getPatientInitials(pinned.name) }}</span>
                        </v-avatar>
                    </template>
                    <v-list-item-title class="font-weight-medium">{{ pinned.name }}</v-list-item-title>
                    <v-list-item-subtitle class="text-caption">{{ pinned.reason || 'Seguimiento iniciado' }}</v-list-item-subtitle>
                    <template #append>
                        <v-chip size="small" :color="getFollowUpStatusColor(pinned.status)" variant="tonal">
                            {{ pinned.status || 'Nuevo' }}
                        </v-chip>
                    </template>
                </v-list-item>
            </v-list>

            <div v-else class="text-center py-8 px-4">
                <v-icon color="medium-emphasis" size="48" class="mb-3">mdi-pin-off</v-icon>
                <div class="text-body-2 text-medium-emphasis mb-2">Sin seguimientos activos</div>
                <div class="text-caption text-medium-emphasis">Usa el botón de abajo para fijar pacientes</div>
            </div>

            <template #append>
                <div class="pa-4">
                    <v-btn block variant="outlined" color="primary" prepend-icon="mdi-plus" class="text-none" @click="openPinDialog">
                        Fijar nuevo paciente
                    </v-btn>
                </div>
            </template>
        </v-navigation-drawer>

        <!-- Diálogo: fijar paciente -->
        <v-dialog v-model="showPinDialog" max-width="500">
            <v-card>
                <v-card-title class="d-flex justify-space-between align-center">
                    <span class="text-h6 font-weight-bold">Fijar paciente</span>
                    <v-btn icon="mdi-close" variant="text" size="small" aria-label="Cerrar" @click="showPinDialog = false" />
                </v-card-title>

                <v-card-text>
                    <p class="mb-4 text-body-2 text-medium-emphasis">
                        Busca un paciente para agregarlo a la lista de seguimiento.
                    </p>

                    <v-text-field
                        v-model="pinSearch"
                        label="Escribe el nombre"
                        variant="outlined"
                        prepend-inner-icon="mdi-magnify"
                        hide-details
                        class="mb-4"
                        @update:model-value="searchPatientsForPin"
                    />

                    <v-list
                        v-if="pinSearchResults.length > 0"
                        class="mb-4 border rounded"
                        density="compact"
                        max-height="200"
                        style="overflow-y: auto"
                    >
                        <v-list-item
                            v-for="result in pinSearchResults"
                            :key="result.id"
                            :active="selectedPatientToPin?.id === result.id"
                            class="cursor-pointer"
                            @click="selectPatientToPin(result)"
                        >
                            <v-list-item-title>{{ result.name }}</v-list-item-title>
                            <v-list-item-subtitle v-if="result.age">{{ result.age }} años</v-list-item-subtitle>
                        </v-list-item>
                    </v-list>

                    <p v-else-if="pinSearch.length > 0 && pinSearch.length < 2" class="text-body-2 text-medium-emphasis mb-4">
                        Escribe al menos 2 caracteres para buscar.
                    </p>

                    <v-select
                        v-model="pinStatus"
                        :items="['Nuevo', 'Observación', 'Crítico', 'Estable', 'Alta']"
                        label="Estado"
                        variant="outlined"
                        class="mb-4"
                    />

                    <v-textarea
                        v-model="pinReason"
                        label="Razón del seguimiento"
                        placeholder="Ej.: posoperatorio, control semanal"
                        variant="outlined"
                        rows="3"
                    />
                </v-card-text>

                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" class="text-none" @click="showPinDialog = false">Cancelar</v-btn>
                    <v-btn color="primary" variant="flat" class="text-none" :disabled="!selectedPatientToPin" @click="pinPatient">
                        Fijar paciente
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </LayoutV2>
</template>

<style scoped>
.tablero {
    /* Ancho común de las vistas (exclie-tema.css); en pantallas angostas manda el ancho disponible. */
    max-width: var(--exclie-ancho-vista);
    margin-inline: auto;
    /* Abajo queda sitio para el botón flotante del Residente, que si no tapa la última barra de la gráfica. */
    padding: 8px 8px 88px;
    animation: entrar 240ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

@keyframes entrar {
    from {
        opacity: 0;
        transform: translateY(8px);
    }

    to {
        opacity: 1;
        transform: none;
    }
}

.cabeza {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    align-items: flex-end;
    justify-content: space-between;
    margin-bottom: 28px;
}

h1 {
    margin: 0;
    font-size: 28px;
    line-height: 1.15;
    letter-spacing: -0.02em;
    font-weight: 650;
}

.cabeza p {
    margin: 6px 0 0;
    color: rgba(var(--v-theme-on-surface), 0.68);
}

.acciones {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

h2 {
    margin: 0 0 14px;
    font-size: 13px;
    font-weight: 600;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: rgba(var(--v-theme-on-surface), 0.6);
}

.dos {
    display: grid;
    grid-template-columns: 1.7fr 1fr;
    gap: 24px;
    margin-bottom: 36px;
}

.tarjeta {
    background: rgb(var(--v-theme-surface));
    border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
    border-radius: 16px;
    overflow: hidden;
}

.pend {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    padding: 16px 18px;
    border: 0;
    border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
    background: none;
    font: inherit;
    text-align: left;
    color: inherit;
    text-decoration: none;
    cursor: pointer;
    transition: background 200ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

.pend:first-child {
    border-top: 0;
}

.pend:hover {
    background: rgba(var(--v-theme-on-surface), 0.04);
}

.pend:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: -2px;
}

.pend b {
    min-width: 34px;
    font-size: 22px;
    font-weight: 650;
}

.pend span {
    flex: 1;
    color: rgba(var(--v-theme-on-surface), 0.72);
}

.pend .chevron {
    color: rgba(var(--v-theme-on-surface), 0.4);
}

.consulta {
    transition: opacity 200ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

.consulta.cambiando .con-datos {
    opacity: 0.45;
}

.fila-titulo {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 6px;
}

.fila-titulo h2 {
    margin: 0;
}

.titulo-alcance {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 16px;
    align-items: center;
}

.selector-alcance {
    min-width: 220px;
    max-width: 280px;
}

.pend.accion span {
    color: rgb(var(--v-theme-primary));
    font-weight: 600;
}

.pend .icono-accion {
    min-width: 34px;
    color: rgb(var(--v-theme-primary));
}

/* Últimas consultas: discreto, debajo de los indicadores */
.recientes {
    margin-top: 32px;
}

.recientes-cabeza {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 4px 0;
    margin-bottom: 10px;
    border: 0;
    background: none;
    font: inherit;
    color: inherit;
    cursor: pointer;
}

.recientes-cabeza h2 {
    margin: 0;
}

.recientes-cabeza:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: 2px;
}

.recientes-cabeza .giro {
    color: rgba(var(--v-theme-on-surface), 0.6);
    transition: transform 200ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

.recientes-cabeza .giro.abierto {
    transform: rotate(180deg);
}

.reciente {
    display: grid;
    grid-template-columns: 96px 1fr auto;
    gap: 12px;
    align-items: center;
    padding: 12px 18px;
    border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
    color: inherit;
    text-decoration: none;
    transition: background 200ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

.reciente:first-child {
    border-top: 0;
}

.reciente:hover {
    background: rgba(var(--v-theme-on-surface), 0.04);
}

.reciente:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: -2px;
}

.reciente .fecha small,
.reciente .quien small {
    display: block;
    font-size: 12px;
    color: rgba(var(--v-theme-on-surface), 0.68);
}

.reciente .quien {
    min-width: 0;
}

.reciente .quien b {
    display: block;
    font-weight: 600;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.reciente .chevron {
    color: rgba(var(--v-theme-on-surface), 0.4);
}

.recientes-vacio {
    padding: 14px 18px;
    font-size: 14px;
    color: rgba(var(--v-theme-on-surface), 0.68);
}

.nota {
    margin: 0 0 18px;
    font-size: 13px;
    color: rgba(var(--v-theme-on-surface), 0.6);
}

.con-datos {
    transition: opacity 200ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

.cifras {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 24px;
    margin: 0 0 22px;
}

.cifra dt {
    font-size: 14px;
    color: rgba(var(--v-theme-on-surface), 0.72);
}

.cifra dd {
    margin: 2px 0 0;
    font-size: 38px;
    line-height: 1.1;
    font-weight: 650;
    letter-spacing: -0.02em;
}

.cifra dd.detalle {
    margin-top: 4px;
    font-size: 13px;
    line-height: 1.45;
    font-weight: 400;
    letter-spacing: normal;
    color: rgba(var(--v-theme-on-surface), 0.68);
}

.solo-lector {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}

.cifra .sube {
    color: rgb(var(--v-theme-primary));
    font-weight: 600;
}

.cifra .baja {
    font-weight: 600;
}

.leyenda {
    display: flex;
    flex-wrap: wrap;
    gap: 6px 18px;
    margin-bottom: 8px;
    font-size: 13px;
    color: rgba(var(--v-theme-on-surface), 0.68);
}

.leyenda i {
    display: inline-block;
    width: 10px;
    height: 10px;
    margin-right: 6px;
    border-radius: 3px;
    vertical-align: -1px;
}

.muestra-n {
    background: rgb(var(--v-theme-primary));
}

/* Igual que la barra de subsecuentes (GraficaConsultas.vue, .s). */
.muestra-s {
    background: rgba(var(--v-theme-on-surface-variant), 0.75);
}

.v-theme--dark .muestra-s {
    background: rgba(var(--v-theme-on-surface-variant), 0.55);
}

.sin-periodo {
    padding: 40px 16px;
    margin: 0;
    text-align: center;
    border: 1px dashed rgba(var(--v-theme-on-surface), 0.2);
    border-radius: 16px;
    color: rgba(var(--v-theme-on-surface), 0.68);
}

.regreso {
    margin: 16px 0 0;
    font-size: 14px;
    color: rgba(var(--v-theme-on-surface), 0.72);
}

.num {
    font-variant-numeric: tabular-nums;
}

.cursor-pointer {
    cursor: pointer;
}

.border {
    border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
}

@media (max-width: 900px) {
    .dos,
    .cifras {
        grid-template-columns: 1fr;
    }

    .cifras {
        gap: 16px;
    }

    .cifra dd {
        font-size: 30px;
    }
}

@media (max-width: 600px) {
    .tablero {
        padding: 0 0 88px;
    }

    h1 {
        font-size: 24px;
    }

    .fila-titulo {
        flex-direction: column;
        align-items: stretch;
    }

    .selector-alcance {
        min-width: 0;
        max-width: none;
        width: 100%;
    }

    .reciente {
        grid-template-columns: 84px 1fr auto;
        padding: 12px 14px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .tablero {
        animation: none;
    }

    .pend,
    .consulta,
    .con-datos,
    .reciente,
    .recientes-cabeza .giro {
        transition: none;
    }
}
</style>

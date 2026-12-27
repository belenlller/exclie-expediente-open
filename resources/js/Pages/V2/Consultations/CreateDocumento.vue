<script setup>
// Pantalla NUEVA de captura de consulta («la nota como documento»), opcional: el médico la activa desde la de
// hoy (ProbarConsultaNueva) y vuelve con «Volver a la pantalla anterior». Recibe las mismas propiedades que
// Create.vue (mismo ConsultationController::create) y guarda por v2.consultations.store con el mismo useForm:
// el servidor no nota la diferencia. No guarda borradores en ningún lado (decisión pendiente con el dueño).
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { Head, Link, useForm, router, usePage } from '@inertiajs/vue3';
import { computed, watch, ref, nextTick, onMounted, onBeforeUnmount } from 'vue';

import AllergyStatusPanel from '@/Components/V2/AllergyStatusPanel.vue';
import MedicalOrderManager from '@/Components/Clinical/MedicalOrderManager.vue';
import VaccineManager from '@/Components/Clinical/VaccineManager.vue';
import SurgicalNoteForm from '@/Components/Clinical/SurgicalNoteForm.vue';
import PatientProfileCard from '@/Components/V2/PatientProfileCard.vue';
import PatientQuickEditDialog from '@/Components/V2/PatientQuickEditDialog.vue';
import PatientAntecedentsCard from '@/Components/V2/PatientAntecedentsCard.vue';
import PreviousConsultationsCard from '@/Components/V2/PreviousConsultationsCard.vue';
import PrescriptionsTab from '@/Pages/V2/Patients/Partials/PrescriptionsTab.vue';

import BarraIdentidad from '@/Components/V2/ConsultaDocumento/BarraIdentidad.vue';
import IndiceNota from '@/Components/V2/ConsultaDocumento/IndiceNota.vue';
import ApartadoNota from '@/Components/V2/ConsultaDocumento/ApartadoNota.vue';
import TextoNota from '@/Components/V2/ConsultaDocumento/TextoNota.vue';
import SignosVitales from '@/Components/V2/ConsultaDocumento/SignosVitales.vue';
import DatosConsulta from '@/Components/V2/ConsultaDocumento/DatosConsulta.vue';
import SelectorPaciente from '@/Components/V2/ConsultaDocumento/SelectorPaciente.vue';
import ApartadoDiagnostico from '@/Components/V2/ConsultaDocumento/ApartadoDiagnostico.vue';
import ApartadoReceta from '@/Components/V2/ConsultaDocumento/ApartadoReceta.vue';
import ApartadoEspecialidad from '@/Components/V2/ConsultaDocumento/ApartadoEspecialidad.vue';
import ApartadoAsistente from '@/Components/V2/ConsultaDocumento/ApartadoAsistente.vue';
import PanelContexto from '@/Components/V2/ConsultaDocumento/PanelContexto.vue';
import AvisoGuardado from '@/Components/V2/ConsultaDocumento/AvisoGuardado.vue';
import DictadoBoton from '@/Components/V2/ConsultaDocumento/DictadoBoton.vue';
import { useEspecialidad } from '@/Components/V2/ConsultaDocumento/useEspecialidad.js';
import { useConsultasAnteriores } from '@/Components/V2/ConsultaDocumento/useConsultasAnteriores.js';
import {
    formularioInicial, calcularImc, notaQuirurgicaConDiagnosticos, contenidoApartado, avanceEsenciales,
    opcionalesDisponibles, opcionalesAbiertosAlInicio, apartadosVisibles, etiquetaApartado, apartadoDeError,
    resumenErrores, clasificarFallo, mensajeFallo, coincideConsultaGuardada, redireccionInesperada, consultaDeUrl,
    esEnvioDeConsulta, ultimosSignos, ultimaReceta,
    urlConParametros, debeAvisarAlSalir, esAtajoGuardar, guardarPreferencia, marcarCierre, quitarCierre,
    limpiarRedireccion, fechaCorta, OPCIONALES,
} from '@/Components/V2/ConsultaDocumento/consultaDocumento.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    patients: { type: Array, required: true },
    doctors: { type: Array, required: true },
    patient: { type: Object, default: null },
    is_first_time_prop: { type: Boolean, default: true },
    preselected_patient_id: { type: [Number, String], default: null },
    historicalDiagnoses: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] },
    diets_enabled: { type: Boolean, default: false },
    lastObstetricFum: { type: String, default: null },
    invitationToken: { type: String, default: null },
    initialSpecialtyCode: { type: String, default: null },
    initialSpecialtyData: { type: Object, default: null },
    allergyState: { type: Object, default: null },
    gynObPrefill: { type: Object, default: null },
    consultation_count: { type: Number, default: 0 },
});

const page = usePage();
const userId = computed(() => page.props.auth?.user?.id ?? null);
const almacen = (tipo) => { try { return window[tipo]; } catch { return null; } };

// ── Formulario: el mismo de Create.vue ──────────────────────────────────────────
const form = useForm(formularioInicial(props, new Date()));
const hasPreselectedPatient = !!props.patient || !!props.preselected_patient_id;

const esp = useEspecialidad(form, () => props.gynObPrefill);

// Servicio y costo por omisión, igual que Create.vue.
function selectDefaultService() {
    if (!props.services.length || esp.hideConsultCharge.value) return;
    const targetName = props.is_first_time_prop ? 'primera vez' : 'subsecuente';
    let service = props.services.find((s) => String(s.name || '').toLowerCase().includes(targetName));
    if (!service) service = props.services[0];
    form.service_id = service?.id ?? null;
    form.consult_charge = service?.price != null ? parseFloat(service.price) : null;
}
watch(() => form.service_id, (newId) => {
    const service = props.services.find((s) => s.id === newId);
    if (service) form.consult_charge = parseFloat(service.price);
});
watch(() => props.is_first_time_prop, (isFirst) => {
    form.visit_kind = isFirst ? 'PRIMERA_VEZ' : 'SUBSECUENTE';
    selectDefaultService();
}, { immediate: true });

// Paciente: misma regla y misma recarga parcial que Create.vue.
const selectedPatient = computed(() => {
    if (props.patient && form.patient_id === props.patient.id) return props.patient;
    if (!form.patient_id) return null;
    return props.patients.find((p) => p.id === form.patient_id) ?? null;
});
watch(() => form.patient_id, (newPatientId) => {
    if (newPatientId && props.patient?.id !== newPatientId) {
        router.reload({
            data: { patient_id: newPatientId },
            only: ['patient', 'is_first_time_prop', 'lastObstetricFum', 'historicalDiagnoses', 'allergyState', 'gynObPrefill'],
            preserveState: true,
            preserveScroll: true,
        });
    }
});
watch(() => selectedPatient.value, (patient) => {
    form.medical_notes = patient?.medical_notes || '';
});
// Mientras llega la recarga, la barra muestra al paciente elegido en el buscador.
const pacienteBuscado = ref(null);
const pacienteVisible = computed(() => selectedPatient.value
    ?? (pacienteBuscado.value && pacienteBuscado.value.id === form.patient_id ? pacienteBuscado.value : null));

// IMC y copia de diagnósticos a la nota quirúrgica, como ConsultationFormV2.
watch([() => form.weight_kg, () => form.height_m], ([w, h]) => { form.bmi = calcularImc(w, h); });
function copiarDiagnosticosAQuirurgica() {
    const nota = notaQuirurgicaConDiagnosticos(form.surgical_note, form.diagnoses);
    if (nota) form.surgical_note = nota;
}

function refreshPatientAntecedents() {
    router.reload({ data: { patient_id: form.patient_id }, only: ['patient', 'gynObPrefill'], preserveScroll: true, preserveState: true });
}

// ── Lo que el sistema ya sabe ─────────────────────────────────────────────────
const anteriores = useConsultasAnteriores(() => form.patient_id);
const signosAnteriores = computed(() => ultimosSignos(anteriores.lista.value));
const recetaAnterior = computed(() => (selectedPatient.value ? ultimaReceta(selectedPatient.value.consultations) : null));

// ── Apartados ─────────────────────────────────────────────────────────────────
const ctx = computed(() => ({
    esCuestionario: esp.isQuestionnaireSpecialty.value,
    ocultarRevision: esp.hideRevisionSistemas.value,
    especialidadPrimero: esp.isSpecialtyFirst.value || esp.inlineSpecialty.value,
    // Paridad con la de hoy (B-3): el formulario de especialidad se monta solo donde la de hoy también lo monta.
    montarEspecialidad: esp.isQuestionnaireSpecialty.value || esp.isSpecialtyFirst.value || esp.inlineSpecialty.value,
}));
const abiertos = ref(opcionalesAbiertosAlInicio(form, ctx.value));
watch(() => ctx.value.montarEspecialidad, (montar) => { if (montar) abiertos.value.add('especialidad'); });

const visibles = computed(() => apartadosVisibles(abiertos.value, ctx.value));
const porAgregar = computed(() => opcionalesDisponibles(ctx.value).filter((o) => !abiertos.value.has(o.id)));
const avance = computed(() => avanceEsenciales(form, { esCuestionario: ctx.value.esCuestionario }));

function etiqueta(id) {
    if (id === 'especialidad') {
        if (esp.isSpecialtyFirst.value) return esp.specialtyFirstTitle.value;
        if (esp.inlineSpecialty.value) return esp.inlineSpecialtyTitle.value;
        return esp.specialtyEntry.value ? tr`Especialidad · ${esp.specialtyEntry.value.label}` : tr('Especialidad');
    }
    return etiquetaApartado(id, { etiquetaExamen: esp.labelExamenFisico.value });
}
const indice = computed(() => visibles.value.map((id) => ({
    id,
    etiqueta: etiqueta(id),
    lleno: contenidoApartado(id, form),
    esencialFaltante: avance.value.faltan.some((f) => f.id === id),
})));
const esOpcional = (id) => OPCIONALES.some((o) => o.id === id);
const quitable = (id) => esOpcional(id) && !contenidoApartado(id, form) && !(id === 'especialidad' && form.specialty_code);

const reducido = () => typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const hojaIndice = ref(false);
const hojaResumen = ref(false);

function ir(id, { enfocar = true } = {}) {
    hojaIndice.value = false;
    if (esOpcional(id) && !abiertos.value.has(id)) abiertos.value.add(id);
    nextTick(() => {
        const el = document.getElementById(`cd-${id}`);
        if (!el) return;
        el.scrollIntoView({ behavior: reducido() ? 'auto' : 'smooth', block: 'start' });
        if (enfocar) {
            const campo = el.querySelector('textarea, input:not([type=hidden]):not([disabled]), .ql-editor, button:not(.cd-apt__quitar)');
            (campo || el).focus({ preventScroll: true });
        }
    });
}
function agregar(id) {
    abiertos.value.add(id);
    ir(id);
}
function quitar(id) {
    if (!quitable(id)) return;
    // Lo que el componente dejó vacío vuelve a su valor inicial: igual que si nunca se hubiera abierto.
    const inicial = formularioInicial(props);
    const campo = { revision: 'review_of_systems', examen: 'physical_exam', notas: 'extra_notes', ordenes: 'medical_order', vacunas: 'vaccines', quirurgica: 'surgical_note', ia: 'virtual_doctor_notes' }[id];
    if (campo) form[campo] = inicial[campo];
    abiertos.value.delete(id);
}

// ── Cambios sin guardar ───────────────────────────────────────────────────────
const base = ref(null);
const instantanea = () => JSON.stringify(form.data());
const sucio = computed(() => base.value !== null && instantanea() !== base.value);
let permitirSalida = false;

function alCerrarPestana(e) {
    // Mientras se guarda o después de que el servidor aceptó la consulta no se pregunta (B-2): con un despliegue de
    // por medio Inertia recarga la página hacia la consulta guardada, y quedarse aquí llevaba a guardar otra vez.
    if (!sucio.value || permitirSalida || guardando || verificando.value || aceptada.value) return;
    e.preventDefault();
    e.returnValue = '';
}
const quitarAntes = router.on('before', (event) => {
    const visita = event.detail?.visit;
    if (!debeAvisarAlSalir(visita, { sucio: sucio.value, permitido: permitirSalida, urlActual: window.location.href })) return undefined;
    if (!window.confirm(tr('Esta consulta tiene cambios sin guardar. Si sales, se pierden. ¿Salir de todos modos?'))) return false;
    permitirSalida = true;
    return undefined;
});

// ── Guardar ───────────────────────────────────────────────────────────────────
const fallo = ref(null);
const reintentando = ref(false);
const notaReintento = ref('');
const errores = computed(() => resumenErrores(form.errors));
let guardando = false;

const verificando = ref(false);
// La consulta quedó guardada: { id, porBusqueda, consulta }. Una vez puesto no vuelve atrás: ni «Sin guardar» ni
// otro Guardar desde esta pantalla (B-1 y B-2).
const aceptada = ref(null);
const borradores = new Set(); // consultas vacías creadas por el Dictado desde esta pantalla
let idsPrevios = null; // consultas del paciente que ya existían al mandar
let instantaneaEnvio = null;
const estadoTexto = computed(() => {
    if (aceptada.value) return tr('Guardada');
    if (form.processing || verificando.value) return tr('Guardando…');
    if (fallo.value || errores.value.length) return tr('No se guardó');
    return tr('Sin guardar');
});
const puedeGuardar = computed(() => !!form.patient_id && !form.processing && !verificando.value && !aceptada.value);

function marcarAceptada(id, extra = {}) {
    if (aceptada.value) return;
    aceptada.value = { id, porBusqueda: false, ...extra };
    permitirSalida = true;
    fallo.value = null;
    notaReintento.value = '';
}

/** Tras un 5xx o un corte: ¿la consulta ya está en el expediente? Si sí, se dice y ya no se deja guardar otra. */
async function buscarGuardada() {
    const r = await anteriores.comprobar();
    if (!r.ok) return r;
    const ya = coincideConsultaGuardada(r.consultas, form, { idsPrevios, excluir: borradores });
    if (ya) {
        marcarAceptada(ya.id, { porBusqueda: true, consulta: ya });
        enfocarAviso();
    }
    return r;
}

function enfocarAviso() {
    nextTick(() => {
        const el = document.querySelector('.cd-aviso');
        if (!el) return;
        el.scrollIntoView({ behavior: reducido() ? 'auto' : 'smooth', block: 'center' });
        el.focus({ preventScroll: true });
    });
}

function registrarFallo(tipo, status) {
    fallo.value = { tipo, status, mensaje: mensajeFallo(tipo, status) };
    enfocarAviso();
}

async function guardar() {
    if (!puedeGuardar.value) return;
    fallo.value = null;
    notaReintento.value = '';

    // Con Laravel 13 el POST del navegador pasa la protección CSRF por origen; si la sesión venció, `auth` lo
    // redirige al inicio de sesión e Inertia navegaría allá perdiendo lo escrito. Antes de enviar se comprueba la
    // sesión con una lectura ligera (consultas anteriores, que además renueva la cookie XSRF-TOKEN).
    verificando.value = true;
    const sesion = await anteriores.comprobar();
    verificando.value = false;
    if (!sesion.sesionViva) {
        registrarFallo(clasificarFallo(sesion.status), sesion.status);
        return;
    }
    // Lo que ya existía antes de mandar no puede ser «la consulta guardada» (B-1).
    idsPrevios = sesion.ok ? sesion.consultas.map((c) => c.id) : null;
    instantaneaEnvio = instantanea();
    const urlGuardado = route('v2.consultations.store');

    guardando = true;
    let exito = false;
    marcarCierre(almacen('sessionStorage'));

    // Segunda defensa, por si la sesión vence entre la comprobación y el envío: si el POST terminó redirigido
    // fuera de /v2/consultations/ (inicio de sesión, cambio de contraseña…), se convierte en falla y no se navega.
    const ax = window.axios;
    const interceptor = ax?.interceptors?.response.use((res) => {
        // Solo el envío de la consulta (N-1): otra petición de la pantalla (Médico Virtual, sugerencias) no se toca.
        if (!guardando || !esEnvioDeConsulta(res?.config, urlGuardado)) return res;
        const tipo = redireccionInesperada(res.request?.responseURL);
        if (tipo) return Promise.reject(Object.assign(new Error('redirección inesperada'), { redireccion: tipo }));
        return res;
    }, (error) => {
        // 409 con X-Inertia-Location: cambió la versión (despliegue) y la consulta ya se guardó; Inertia recarga hacia
        // ella. Se marca como guardada para no preguntar al salir ni volver a «Sin guardar» (B-2).
        const res = error?.response;
        if (guardando && esEnvioDeConsulta(error?.config, urlGuardado) && res?.status === 409) {
            const id = consultaDeUrl(res.headers?.['x-inertia-location']);
            if (id) marcarAceptada(id);
        }
        return Promise.reject(error);
    });

    // 419, 5xx o respuesta que no es de Inertia: se queda aquí con todo lo escrito, sin el modal de error.
    const quitarInvalido = router.on('invalid', (event) => {
        if (!guardando) return;
        event.preventDefault();
        const response = event.detail?.response;
        // Si la respuesta mala es la de abrir la consulta ya creada (/v2/consultations/123), se guardó.
        const id = consultaDeUrl(response?.request?.responseURL);
        if (id) { marcarAceptada(id); enfocarAviso(); return; }
        const status = response?.status ?? 0;
        registrarFallo(clasificarFallo(status), status);
        if (fallo.value?.tipo === 'servidor') buscarGuardada();
    });
    // Sin red, el servidor no contestó o la redirección de arriba: igual.
    const quitarExcepcion = router.on('exception', (event) => {
        if (!guardando) return;
        event.preventDefault();
        const exc = event.detail?.exception;
        if (exc?.redireccion) {
            registrarFallo(exc.redireccion, exc.redireccion === 'sesion' ? 401 : 0);
            return;
        }
        const status = exc?.response?.status ?? 0;
        registrarFallo(clasificarFallo(status), status);
        if (fallo.value?.tipo === 'red' || fallo.value?.tipo === 'servidor') buscarGuardada();
    });

    form.post(route('v2.consultations.store'), {
        preserveScroll: true,
        onSuccess: () => { exito = true; permitirSalida = true; },
        onError: () => {
            for (const e of errores.value) if (esOpcional(e.apartado)) abiertos.value.add(e.apartado);
            enfocarAviso();
        },
        onFinish: () => {
            guardando = false;
            if (interceptor !== undefined) ax.interceptors.response.eject(interceptor);
            quitarInvalido();
            quitarExcepcion();
            if (!exito) quitarCierre(almacen('sessionStorage'));
        },
    });
}

async function reintentar() {
    if (reintentando.value || aceptada.value) return;
    reintentando.value = true;
    notaReintento.value = '';
    const tipoAnterior = fallo.value?.tipo;
    // Tras un 5xx o sin red la consulta pudo haberse guardado: se revisa antes de mandar otra (B-1).
    const r = (tipoAnterior === 'red' || tipoAnterior === 'servidor') ? await buscarGuardada() : await anteriores.comprobar();
    reintentando.value = false;
    if (aceptada.value) return;
    if (!r.sesionViva) {
        const tipo = clasificarFallo(r.status);
        fallo.value = { tipo, status: r.status, mensaje: mensajeFallo(tipo, r.status) };
        notaReintento.value = tipo === 'sesion'
            ? tr('La sesión sigue cerrada: inicia sesión en otra pestaña con tu usuario y vuelve aquí.')
            : tr('Todavía no hay respuesta del servidor. Espera un momento y vuelve a intentar.');
        return;
    }
    guardar();
}

function iniciarSesion() {
    const url = (() => { try { return route('login'); } catch { return '/login'; } })();
    window.open(url, '_blank', 'noopener');
}
function abrirGuardada(id) {
    // Lo cambiado después de mandar no está en la consulta guardada: se avisa antes de soltarlo.
    if (instantaneaEnvio !== null && instantanea() !== instantaneaEnvio
        && !window.confirm(tr('Lo que cambiaste después de guardar no está en la consulta guardada. Ábrela y usa «Editar» para agregarlo. ¿Abrirla ahora?'))) return;
    permitirSalida = true;
    router.visit(route('v2.consultations.show', id));
}

// ── Navegación ────────────────────────────────────────────────────────────────
const volverEtiqueta = computed(() => (pacienteVisible.value ? tr('Expediente') : tr('Consultas')));
function volver() {
    router.visit(pacienteVisible.value ? route('v2.patients.show', pacienteVisible.value.id) : route('v2.consultations.index'));
}
function pantallaAnterior() {
    if (sucio.value && !window.confirm(tr('Lo que escribiste aquí no pasa a la pantalla anterior. ¿Cambiar de pantalla de todos modos?'))) return;
    guardarPreferencia(almacen('localStorage'), userId.value, false);
    permitirSalida = true;
    router.visit(urlConParametros(route('v2.consultations.create'), window.location.search));
}

// ── Diseño según el ancho disponible ──────────────────────────────────────────
const raiz = ref(null);
// Primer cálculo con la ventana (el observador lo corrige al montar): evita pintar tres columnas en un teléfono.
const ancho = ref(typeof window !== 'undefined' ? Math.max(320, window.innerWidth - (window.innerWidth >= 1280 ? 330 : 48)) : 1200);
const modo = computed(() => (ancho.value >= 1040 ? 'tres' : ancho.value >= 720 ? 'dos' : 'una'));
const panelPlegado = ref(false);
let observador = null;

const titulo = computed(() => {
    const d = new Date();
    const hoy = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    return String(form.consulted_at || '').startsWith(hoy) ? tr('Consulta de hoy') : tr`Consulta del ${fechaCorta(form.consulted_at)}`;
});

const fichaAbierta = ref(false);
const patientEditOpen = ref(false);
const anterioresAbierto = ref(false);
const recetasAbierto = ref(false);
const aviso = ref('');
const avisoVisible = ref(false);
function avisar(texto) { aviso.value = texto; avisoVisible.value = true; }

function teclas(e) {
    if (!esAtajoGuardar(e)) return;
    e.preventDefault();
    // Con un diálogo abierto (editar datos del paciente, antecedentes, dictado…) el atajo no guarda la consulta.
    if (document.querySelector('.v-overlay--active.v-dialog')) return;
    guardar();
}

onMounted(async () => {
    limpiarRedireccion(almacen('sessionStorage'));
    window.addEventListener('beforeunload', alCerrarPestana);
    window.addEventListener('keydown', teclas);
    if (raiz.value && typeof ResizeObserver !== 'undefined') {
        observador = new ResizeObserver(([entrada]) => { ancho.value = entrada.contentRect.width; });
        observador.observe(raiz.value);
    }
    // Lo que se llena solo al abrir (servicio, «niega alergias», precarga de especialidad) no cuenta como cambio.
    await nextTick();
    await nextTick();
    base.value = instantanea();
});
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', alCerrarPestana);
    window.removeEventListener('keydown', teclas);
    observador?.disconnect();
    quitarAntes();
});
</script>

<template>
    <Head title="Nueva consulta" />

    <LayoutV2 title="Nueva consulta">
        <template #breadcrumbs>
            <Link :href="route('v2.consultations.index')" style="text-decoration: none; color: inherit;">Consultas</Link>
            <span style="margin: 0 6px; opacity: 0.5;">/</span>
            <span style="font-weight: 500;">Nueva</span>
        </template>

        <div ref="raiz" class="cd-raiz" :class="`cd-modo-${modo}`">
            <BarraIdentidad
                :paciente="pacienteVisible"
                :allergy-state="allergyState"
                :alergias-nuevas="form.allergy_status === 'present' ? (form.allergies || []) : []"
                :estado="estadoTexto"
                :estado-error="estadoTexto === tr('No se guardó')"
                :procesando="form.processing"
                :puede-guardar="puedeGuardar"
                :volver-etiqueta="volverEtiqueta"
                :avance="avance"
                :compacta="modo === 'una'"
                :mostrar-resumen="modo !== 'tres' && !!pacienteVisible"
                @volver="volver"
                @guardar="guardar"
                @indice="hojaIndice = true"
                @resumen="hojaResumen = true"
                @ficha="fichaAbierta = true"
            >
                <template #dictado>
                    <DictadoBoton
                        :patient-id="form.patient_id"
                        :doctor-id="form.doctor_id"
                        :visit-kind="form.visit_kind"
                        :compacto="modo !== 'tres'"
                        @error="avisar"
                        @borrador="borradores.add($event)"
                    />
                </template>
            </BarraIdentidad>

            <div class="cd-cuerpo" :class="{ 'is-plegado': panelPlegado }">
                <div v-if="modo !== 'una'" class="cd-col-indice">
                    <IndiceNota :apartados="indice" :avance="avance" @ir="ir" @pantalla-anterior="pantallaAnterior" />
                </div>

                <article class="cd-hoja" aria-label="Nota de la consulta">
                    <header class="cd-cab">
                        <h1>{{ titulo }}</h1>
                        <DatosConsulta :form="form" :services="services" :ocultar-costo="esp.hideConsultCharge.value" />
                    </header>

                    <SelectorPaciente
                        v-if="!hasPreselectedPatient"
                        :form="form"
                        :paciente="patient"
                        @elegido="pacienteBuscado = $event"
                    />

                    <AvisoGuardado
                        :errores="errores"
                        :fallo="fallo"
                        :reintentando="reintentando"
                        :nota="notaReintento"
                        :guardada="aceptada"
                        @ir="ir"
                        @reintentar="reintentar"
                        @iniciar-sesion="iniciarSesion"
                        @abrir-guardada="abrirGuardada"
                    />

                    <TransitionGroup name="cd-apt" tag="div" class="cd-apartados">
                        <ApartadoNota
                            v-for="id in visibles"
                            :id="id"
                            :key="id"
                            :etiqueta="etiqueta(id)"
                            :quitable="quitable(id)"
                            :error="errores.some((e) => e.apartado === id)"
                            :modulo="['alergias', 'diagnostico', 'receta', 'ordenes', 'vacunas', 'quirurgica', 'especialidad'].includes(id)"
                            @quitar="quitar(id)"
                        >
                            <SignosVitales v-if="id === 'signos'" :form="form" :anteriores="signosAnteriores" />

                            <template v-else-if="id === 'alergias'">
                                <div v-if="allergyState && form.allergy_status !== undefined" class="cd-alergias">
                                    <AllergyStatusPanel :form="form" :allergy-state="allergyState" />
                                </div>
                                <p v-else class="cd-nota-suave">Elige al paciente para ver y registrar sus alergias.</p>
                            </template>

                            <template v-else-if="id === 'motivo'">
                                <TextoNota v-model="form.reason" :maxlength="2000" placeholder="¿Por qué viene hoy?" etiquetado-por="cd-motivo-t" :invalido="!!form.errors.reason" />
                                <p v-if="form.errors.reason" class="cd-error">{{ form.errors.reason }}</p>
                            </template>

                            <template v-else-if="id === 'padecimiento'">
                                <TextoNota v-model="form.subjective" placeholder="Evolución, síntomas, lo que cuenta el paciente" etiquetado-por="cd-padecimiento-t" :invalido="!!form.errors.subjective" />
                                <p v-if="form.errors.subjective" class="cd-error">{{ form.errors.subjective }}</p>
                            </template>

                            <template v-else-if="id === 'revision'">
                                <TextoNota v-model="form.review_of_systems" placeholder="Aparatos y sistemas" etiquetado-por="cd-revision-t" :invalido="!!form.errors.review_of_systems" />
                                <p v-if="form.errors.review_of_systems" class="cd-error">{{ form.errors.review_of_systems }}</p>
                            </template>

                            <template v-else-if="id === 'exploracion'">
                                <TextoNota v-model="form.objective" placeholder="Hallazgos de la exploración" etiquetado-por="cd-exploracion-t" :invalido="!!form.errors.objective" />
                                <p v-if="form.errors.objective" class="cd-error">{{ form.errors.objective }}</p>
                            </template>

                            <template v-else-if="id === 'examen'">
                                <TextoNota v-model="form.physical_exam" placeholder="Detalles adicionales del examen físico" etiquetado-por="cd-examen-t" :invalido="!!form.errors.physical_exam" />
                                <p v-if="form.errors.physical_exam" class="cd-error">{{ form.errors.physical_exam }}</p>
                            </template>

                            <ApartadoEspecialidad
                                v-else-if="id === 'especialidad'"
                                :form="form"
                                :esp="esp"
                                :paciente="pacienteVisible"
                                :last-obstetric-fum="lastObstetricFum"
                                :gyn-ob-prefill="gynObPrefill"
                            />

                            <ApartadoDiagnostico
                                v-else-if="id === 'diagnostico'"
                                :form="form"
                                :historicos="historicalDiagnoses"
                                @cambio="copiarDiagnosticosAQuirurgica"
                            />

                            <template v-else-if="id === 'plan'">
                                <TextoNota v-model="form.plan" placeholder="Indicaciones, estudios, próxima cita" etiquetado-por="cd-plan-t" :invalido="!!form.errors.plan" />
                                <p v-if="form.errors.plan" class="cd-error">{{ form.errors.plan }}</p>
                            </template>

                            <ApartadoReceta
                                v-else-if="id === 'receta'"
                                :form="form"
                                :ultima="recetaAnterior"
                                :allergy-state="allergyState"
                            />

                            <MedicalOrderManager v-else-if="id === 'ordenes'" v-model="form.medical_order" class="pt-2" />
                            <VaccineManager v-else-if="id === 'vacunas'" v-model="form.vaccines" class="pt-2" />
                            <SurgicalNoteForm v-else-if="id === 'quirurgica'" v-model="form.surgical_note" class="pt-2" />

                            <template v-else-if="id === 'notas'">
                                <TextoNota v-model="form.extra_notes" placeholder="Cualquier nota adicional" etiquetado-por="cd-notas-t" :invalido="!!form.errors.extra_notes" />
                                <p v-if="form.errors.extra_notes" class="cd-error">{{ form.errors.extra_notes }}</p>
                            </template>

                            <ApartadoAsistente v-else-if="id === 'ia'" :form="form" :patient-id="form.patient_id" />
                        </ApartadoNota>
                    </TransitionGroup>

                    <div v-if="porAgregar.length" class="cd-mas" role="group" aria-label="Agregar apartado">
                        <span>Agregar apartado:</span>
                        <button v-for="o in porAgregar" :key="o.id" type="button" @click="agregar(o.id)">
                            <v-icon icon="mdi-plus" size="14" />{{ etiqueta(o.id) }}
                        </button>
                    </div>

                    <p class="cd-pie">
                        Pantalla nueva en prueba: guarda igual que la anterior.
                        <button type="button" @click="pantallaAnterior">Volver a la pantalla anterior</button>
                    </p>
                </article>

                <div v-if="modo === 'tres' && pacienteVisible" class="cd-col-ctx">
                    <PanelContexto
                        v-if="!panelPlegado"
                        :anteriores="anteriores.lista.value"
                        :cargando="anteriores.cargando.value"
                        :fallo="anteriores.fallo.value"
                        :ultima-receta="recetaAnterior"
                        :historicos="historicalDiagnoses"
                        @plegar="panelPlegado = true"
                        @ficha="fichaAbierta = true"
                        @anteriores="anterioresAbierto = true"
                        @recetas="recetasAbierto = true"
                        @reintentar="anteriores.cargar()"
                    />
                    <button v-else type="button" class="cd-desplegar" aria-label="Mostrar lo último del paciente" title="Mostrar lo último del paciente" @click="panelPlegado = false">
                        <v-icon icon="mdi-chevron-left" size="18" />
                        <v-icon icon="mdi-card-account-details-outline" size="18" />
                    </button>
                </div>
            </div>
        </div>

        <!-- Teléfono: índice y resumen como hojas -->
        <v-bottom-sheet v-model="hojaIndice" :inset="modo === 'dos'">
            <v-card rounded="t-xl" class="pa-5 cd-raiz">
                <IndiceNota :apartados="indice" :avance="avance" @ir="ir" @pantalla-anterior="pantallaAnterior" />
            </v-card>
        </v-bottom-sheet>
        <v-bottom-sheet v-model="hojaResumen" :inset="modo === 'dos'" scrollable>
            <v-card rounded="t-xl" class="pa-3 cd-raiz">
                <PanelContexto
                    :anteriores="anteriores.lista.value"
                    :cargando="anteriores.cargando.value"
                    :fallo="anteriores.fallo.value"
                    :ultima-receta="recetaAnterior"
                    :historicos="historicalDiagnoses"
                    :plegable="false"
                    @ficha="hojaResumen = false; fichaAbierta = true"
                    @anteriores="hojaResumen = false; anterioresAbierto = true"
                    @recetas="hojaResumen = false; recetasAbierto = true"
                    @reintentar="anteriores.cargar()"
                />
            </v-card>
        </v-bottom-sheet>

        <!-- Ficha, antecedentes, consultas anteriores e histórico de recetas: los componentes de siempre -->
        <v-dialog v-model="fichaAbierta" max-width="560" scrollable :fullscreen="modo === 'una'">
            <v-card rounded="xl">
                <v-card-title class="d-flex align-center pa-4">
                    <span class="text-h6">Ficha del paciente</span>
                    <v-spacer />
                    <v-btn icon="mdi-close" variant="text" aria-label="Cerrar" @click="fichaAbierta = false" />
                </v-card-title>
                <v-card-text v-if="selectedPatient" class="d-flex flex-column ga-3 pa-4 pt-0">
                    <PatientProfileCard :patient="selectedPatient" size="full" />
                    <div class="text-center">
                        <v-btn variant="tonal" size="small" prepend-icon="mdi-account-edit" @click="patientEditOpen = true">Editar datos</v-btn>
                    </div>
                    <PatientAntecedentsCard :patient="selectedPatient" @updated="refreshPatientAntecedents" />
                </v-card-text>
                <v-card-text v-else class="pa-4">Cargando los datos del paciente…</v-card-text>
            </v-card>
        </v-dialog>
        <PatientQuickEditDialog v-if="selectedPatient" v-model="patientEditOpen" :patient="selectedPatient" @saved="refreshPatientAntecedents" />

        <v-dialog v-model="anterioresAbierto" max-width="560" scrollable :fullscreen="modo === 'una'">
            <v-card rounded="xl">
                <v-card-title class="d-flex align-center pa-4">
                    <span class="text-h6">Consultas anteriores</span>
                    <v-spacer />
                    <v-btn icon="mdi-close" variant="text" aria-label="Cerrar" @click="anterioresAbierto = false" />
                </v-card-title>
                <v-card-text class="pa-4 pt-0">
                    <PreviousConsultationsCard v-if="anterioresAbierto && form.patient_id" :patient-id="form.patient_id" />
                </v-card-text>
            </v-card>
        </v-dialog>

        <v-dialog v-model="recetasAbierto" max-width="760" scrollable :fullscreen="modo === 'una'">
            <v-card rounded="xl">
                <v-card-title class="d-flex align-center pa-4">
                    <span class="text-h6">Histórico de recetas</span>
                    <v-spacer />
                    <v-btn icon="mdi-close" variant="text" aria-label="Cerrar" @click="recetasAbierto = false" />
                </v-card-title>
                <v-card-text class="pa-0">
                    <PrescriptionsTab v-if="selectedPatient" :patient="selectedPatient" />
                </v-card-text>
            </v-card>
        </v-dialog>

        <v-snackbar v-model="avisoVisible" color="error" :timeout="6000" location="bottom center">
            {{ aviso }}
            <template #actions><v-btn variant="text" @click="avisoVisible = false">Cerrar</v-btn></template>
        </v-snackbar>
    </LayoutV2>
</template>

<style scoped>
.cd-raiz {
    --cd-tinta: rgb(var(--v-theme-on-surface));
    --cd-suave: rgba(var(--v-theme-on-surface), .68);
    --cd-tenue: rgba(var(--v-theme-on-surface), .5);
    --cd-punto: rgba(var(--v-theme-on-surface), .3);
    --cd-linea: rgba(var(--v-theme-on-surface), .1);
    --cd-campo: rgba(var(--v-theme-on-surface), .045);
    --cd-fondo: rgb(var(--v-theme-surface));
    --cd-barra-fondo: rgba(var(--v-theme-background), .94);
    --cd-acento: rgb(var(--v-theme-primary));
    --cd-acento-fuerte: color-mix(in srgb, rgb(var(--v-theme-primary)) 82%, rgb(var(--v-theme-on-surface)));
    --cd-acento-suave: rgba(var(--v-theme-primary), .1);
    --cd-sub: rgba(var(--v-theme-primary), .45);
    --cd-alerta: rgb(var(--v-theme-error));
    --cd-alerta-suave: rgb(var(--v-theme-error-container));
    --cd-alerta-tinta: rgb(var(--v-theme-on-error-container));
    --cd-mov: 200ms cubic-bezier(.2, .7, .2, 1);
    color: var(--cd-tinta);
    max-width: 1240px;
    margin: 0 auto;
}
@media (prefers-reduced-motion: reduce) { .cd-raiz { --cd-mov: 0ms; } }

.cd-raiz :deep(button) { font: inherit; }
/* Botones con texto normal, como la muestra (Vuetify los pone en mayúsculas por omisión). */
.cd-raiz :deep(.v-btn) { text-transform: none; letter-spacing: 0; }

.cd-cuerpo { display: grid; gap: 32px; align-items: start; }
.cd-modo-tres .cd-cuerpo { grid-template-columns: 160px minmax(0, 1fr) 272px; }
.cd-modo-tres .cd-cuerpo.is-plegado { grid-template-columns: 160px minmax(0, 1fr) 44px; }
.cd-modo-dos .cd-cuerpo { grid-template-columns: 150px minmax(0, 1fr); gap: 28px; }
.cd-modo-una .cd-cuerpo { grid-template-columns: minmax(0, 1fr); }
.cd-col-indice,
.cd-col-ctx { position: sticky; top: calc(var(--v-layout-top, 64px) + 84px); }
.cd-hoja { max-width: 700px; width: 100%; min-width: 0; }

.cd-cab h1 { margin: 0; font-size: 26px; line-height: 1.2; letter-spacing: -.02em; font-weight: 650; }
.cd-modo-una .cd-cab h1 { font-size: 22px; }

.cd-error { margin: 2px 0 0; font-size: 13px; color: var(--cd-alerta); }
.cd-nota-suave { margin: 4px 0; font-size: 14px; color: var(--cd-suave); }

/* AllergyStatusPanel tal cual, sin marco ni título propio: el apartado ya lo titula. */
.cd-alergias > :deep(.v-card) { border: 0 !important; }
.cd-alergias > :deep(.v-card > .v-card-title) { display: none !important; }
.cd-alergias > :deep(.v-card > .v-card-text) { padding: 4px 0 0; }

.cd-mas { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; padding: 16px 0; border-top: 1px solid var(--cd-linea); color: var(--cd-tenue); font-size: 13px; }
.cd-mas button {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 6px 12px;
    border-radius: 999px;
    border: 1px solid var(--cd-linea);
    color: var(--cd-suave);
    font-size: 13.5px;
    transition: border-color var(--cd-mov), color var(--cd-mov), background var(--cd-mov);
}
.cd-mas button:hover { border-color: var(--cd-acento); color: var(--cd-acento-fuerte); }
.cd-mas button:focus-visible,
.cd-pie button:focus-visible,
.cd-desplegar:focus-visible { outline: 2px solid var(--cd-acento); outline-offset: 2px; }

.cd-pie { margin: 22px 0 40px; color: var(--cd-tenue); font-size: 13px; }
.cd-pie button { color: var(--cd-suave); text-decoration: underline; text-underline-offset: 3px; font-size: 13px; }
.cd-pie button:hover { color: var(--cd-tinta); }

.cd-desplegar { display: flex; flex-direction: column; align-items: center; gap: 4px; width: 44px; padding: 10px 0; border: 1px solid var(--cd-linea); border-radius: 14px; color: var(--cd-suave); }
.cd-desplegar:hover { color: var(--cd-tinta); background: var(--cd-campo); }

/* Un apartado que entra aparece con una transición breve; con movimiento reducido, sin transición. */
.cd-apt-enter-active { transition: opacity 320ms cubic-bezier(.2, .7, .2, 1), transform 320ms cubic-bezier(.2, .7, .2, 1); }
.cd-apt-leave-active { transition: opacity 140ms ease; position: absolute; width: 100%; }
.cd-apt-enter-from { opacity: 0; transform: translateY(8px); }
.cd-apt-leave-to { opacity: 0; }
.cd-apt-move { transition: transform 260ms cubic-bezier(.2, .7, .2, 1); }
.cd-apartados { position: relative; }
@media (prefers-reduced-motion: reduce) {
    .cd-apt-enter-active, .cd-apt-leave-active, .cd-apt-move { transition: none; }
}
</style>

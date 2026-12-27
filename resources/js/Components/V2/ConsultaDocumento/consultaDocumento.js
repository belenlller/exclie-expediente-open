// Lógica pura de la pantalla nueva de captura de consulta («la nota como documento»).
// Sin Vue, sin navegador y sin alias de Vite: se prueba con `node --test tests/js/consultaDocumento.test.mjs`.
// Lo que aquí se decide (qué apartados se ven, el avance, repetir receta, sugerencias) no toca el servidor:
// la pantalla guarda por la misma ruta y con el mismo formulario que Pages/V2/Consultations/Create.vue.

// ── Formulario ────────────────────────────────────────────────────────────────

/**
 * Mismo formulario que Create.vue (mismas llaves y mismos valores iniciales), para que el servidor no
 * note la diferencia. Si alguien agrega un campo en Create.vue, la prueba de node lo detecta.
 */
import { tr, trEn } from '../../../i18n/interfaz/index.js';
export function formularioInicial(props = {}, ahora = new Date()) {
    const p2 = (n) => String(n).padStart(2, '0');
    const localIso = `${ahora.getFullYear()}-${p2(ahora.getMonth() + 1)}-${p2(ahora.getDate())}T${p2(ahora.getHours())}:${p2(ahora.getMinutes())}`;

    return {
        patient_id: props.preselected_patient_id ? Number(props.preselected_patient_id) : null,
        doctor_id: null,
        consulted_at: localIso,
        visit_kind: props.is_first_time_prop === false ? 'SUBSECUENTE' : 'PRIMERA_VEZ',
        service_id: null,
        clinic_or_hospital: '',
        consult_charge: null,

        diagnoses: [],
        prescriptions: [],
        medical_order: {
            laboratory_studies: [],
            cabinet_studies: [],
            indications: '',
            internal_notes: '',
        },
        vaccines: [],
        surgical_note: {
            surgeon: '',
            anesthesiologist: '',
            assistants: '',
            diagnosis_pre_op: '',
            diagnosis_post_op: '',
            surgery_time: null,
            findings: '',
            procedure_description: '',
        },
        specialty_code: props.initialSpecialtyCode || '',
        specialty_data: props.initialSpecialtyData || {},
        specialty_visual_data: {},

        invitation_token: props.invitationToken || null,

        pulse: null,
        bp_systolic: null,
        bp_diastolic: null,
        respiratory_rate: null,
        temperature_c: null, // sin valor por defecto, como en Create.vue (auditoría 2026-10-02)
        oxygen_saturation: null,
        glucose_mg_dl: null,
        weight_kg: null,
        height_m: null,
        bmi: null,

        allergy_status: null,
        allergies: [],

        reason: '',
        subjective: '',
        objective: '',
        assessment: '',
        plan: '',
        extra_notes: '',
        review_of_systems: '',
        physical_exam: '',
        medical_notes: '',
        photos: [],
        external_pacs_link: '',
        virtual_doctor_notes: '',
    };
}

// ── Utilidades de contenido ───────────────────────────────────────────────────

/** Texto con contenido real (quita etiquetas HTML de Quill, igual que ConsultationCompletenessDialog). */
export function textoLleno(v) {
    return String(v ?? '').replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim() !== '';
}

export function hayValor(v) {
    return v !== null && v !== undefined && String(v).trim() !== '';
}

/** Algún dato capturado en un objeto o arreglo (specialty_data tiene formas anidadas y viejas). */
export function objetoConDatos(v) {
    if (v === null || v === undefined) return false;
    if (Array.isArray(v)) return v.some(objetoConDatos);
    if (typeof v === 'object') return Object.values(v).some(objetoConDatos);
    if (typeof v === 'boolean') return v;
    return String(v).trim() !== '';
}

export const VITALES = ['bp_systolic', 'bp_diastolic', 'pulse', 'respiratory_rate', 'temperature_c', 'oxygen_saturation',
    'glucose_mg_dl', 'weight_kg', 'height_m'];

/** IMC con el mismo redondeo que ConsultationFormV2 (un decimal). */
export function calcularImc(pesoKg, tallaM) {
    const w = Number(pesoKg);
    const h = Number(tallaM);
    if (pesoKg && tallaM && h > 0 && Number.isFinite(w) && Number.isFinite(h)) {
        return Math.round((w / (h * h)) * 10) / 10;
    }
    return null;
}

export function categoriaImc(imc) {
    if (!imc) return null;
    if (imc < 18.5) return tr('Bajo peso');
    if (imc < 25) return tr('Normal');
    if (imc < 30) return tr('Sobrepeso');
    return tr('Obesidad');
}

const QUIRURGICA_EN_USO = ['surgeon', 'anesthesiologist', 'assistants', 'findings', 'procedure_description', 'diagnosis_post_op'];

/** Misma regla que ConsultationFormV2.copyDiagnosesToSurgicalNote para saber si la nota quirúrgica está en uso. */
export function quirurgicaEnUso(sn) {
    const nota = sn || {};
    return QUIRURGICA_EN_USO.some((f) => String(nota[f] || '').trim() !== '') || !!nota.surgery_time;
}

/**
 * Copia de diagnósticos a «diagnóstico preoperatorio», idéntica a ConsultationFormV2:
 * solo si la nota quirúrgica ya está en uso y el preoperatorio está vacío. Devuelve la nota nueva o null.
 */
export function notaQuirurgicaConDiagnosticos(sn, diagnoses) {
    const nota = sn || {};
    if (!quirurgicaEnUso(nota)) return null;
    if (!Array.isArray(diagnoses) || diagnoses.length === 0 || nota.diagnosis_pre_op) return null;
    const texto = diagnoses.map((d) => `${d.code ? d.code + ' - ' : ''}${d.description}`).join(', ');
    return { ...nota, diagnosis_pre_op: texto };
}

// ── Apartados ─────────────────────────────────────────────────────────────────

export const ESENCIALES = [
    { id: 'motivo', etiqueta: 'Motivo' },
    { id: 'exploracion', etiqueta: 'Exploración física' },
    { id: 'diagnostico', etiqueta: 'Diagnóstico' },
    { id: 'plan', etiqueta: 'Plan' },
];

/** Lo que está siempre en la nota (salvo en cuestionarios, que no llevan nota médica). */
export const SIEMPRE = [
    { id: 'signos', etiqueta: 'Signos' },
    { id: 'alergias', etiqueta: 'Alergias' },
    { id: 'motivo', etiqueta: 'Motivo' },
    { id: 'padecimiento', etiqueta: 'Padecimiento actual' },
    { id: 'exploracion', etiqueta: 'Exploración física' },
    { id: 'diagnostico', etiqueta: 'Diagnóstico' },
    { id: 'plan', etiqueta: 'Plan' },
    { id: 'receta', etiqueta: 'Receta' },
];

/** Lo que entra con «Agregar apartado», en el orden en que se ofrece. */
export const OPCIONALES = [
    { id: 'revision', etiqueta: 'Revisión por sistemas' },
    { id: 'examen', etiqueta: 'Examen físico detallado' },
    { id: 'especialidad', etiqueta: 'Especialidad' },
    { id: 'ordenes', etiqueta: 'Órdenes' },
    { id: 'vacunas', etiqueta: 'Vacunas' },
    { id: 'quirurgica', etiqueta: 'Nota quirúrgica' },
    { id: 'notas', etiqueta: 'Notas adicionales' },
    { id: 'ia', etiqueta: 'Asistente IA' },
];

/**
 * Orden de lectura de la nota: el de la consulta. Cada opcional tiene su lugar fijo, así al agregarlo
 * aparece donde corresponde y no al final.
 */
const ORDEN_DOCUMENTO = ['signos', 'alergias', 'motivo', 'padecimiento', 'revision', 'exploracion', 'examen',
    'especialidad', 'diagnostico', 'plan', 'receta', 'ordenes', 'vacunas', 'quirurgica', 'notas', 'ia'];

/** ¿Tiene contenido el apartado? (punto lleno en el índice). */
export function contenidoApartado(id, form) {
    const f = form || {};
    switch (id) {
        case 'signos': return VITALES.some((k) => hayValor(f[k]));
        case 'alergias': return f.allergy_status === 'denied' || f.allergy_status === 'present';
        case 'motivo': return textoLleno(f.reason);
        case 'padecimiento': return textoLleno(f.subjective);
        case 'revision': return textoLleno(f.review_of_systems);
        case 'exploracion': return textoLleno(f.objective);
        case 'examen': return textoLleno(f.physical_exam);
        case 'diagnostico': return (Array.isArray(f.diagnoses) && f.diagnoses.length > 0) || textoLleno(f.assessment);
        case 'plan': return textoLleno(f.plan);
        case 'receta': return Array.isArray(f.prescriptions) && f.prescriptions.length > 0;
        case 'notas': return textoLleno(f.extra_notes);
        case 'ordenes': return textoLleno(f.medical_order?.content);
        case 'vacunas': return Array.isArray(f.vaccines) && f.vaccines.length > 0;
        case 'quirurgica': return quirurgicaEnUso(f.surgical_note) || textoLleno(f.surgical_note?.diagnosis_pre_op);
        case 'especialidad': return !!f.specialty_code && objetoConDatos(f.specialty_data);
        case 'ia': return textoLleno(f.virtual_doctor_notes);
        default: return false;
    }
}

/**
 * Avance de los cuatro esenciales. Misma regla que ConsultationCompletenessDialog (diagnóstico codificado,
 * exploración u examen detallado, plan) más el motivo. En cuestionarios no aplica.
 */
export function avanceEsenciales(form, { esCuestionario = false } = {}) {
    const f = form || {};
    if (esCuestionario) return { aplica: false, total: 0, hechos: [], faltan: [] };
    const lleno = {
        motivo: textoLleno(f.reason),
        exploracion: textoLleno(f.objective) || textoLleno(f.physical_exam),
        diagnostico: Array.isArray(f.diagnoses) && f.diagnoses.length > 0,
        plan: textoLleno(f.plan),
    };
    return {
        aplica: true,
        total: ESENCIALES.length,
        hechos: ESENCIALES.filter((e) => lleno[e.id]).map((e) => e.id),
        faltan: ESENCIALES.filter((e) => !lleno[e.id]),
    };
}

/** Apartados opcionales que se ofrecen a este médico con esta especialidad. */
export function opcionalesDisponibles({ esCuestionario = false, ocultarRevision = false } = {}) {
    if (esCuestionario) return OPCIONALES.filter((o) => o.id === 'especialidad');
    return OPCIONALES.filter((o) => !(ocultarRevision && o.id === 'revision'));
}

/**
 * Opcionales que abren solos. Regla de paridad con la pantalla de hoy: un formulario de especialidad se monta solo
 * cuando la de hoy también lo monta (cuestionario, «especialidad primero» o selector de tipo gineco-obstétrico),
 * porque algunos escriben datos al montarse (ObForm y GyneObForm copian la FUM previa y calculan semanas y FPP). En
 * la de hoy viven en una pestaña perezosa (ConsultationFormV2, pestaña «Especialidad»): si el médico no la abre, se
 * manda `specialty_data: {}`. Aquí igual: si no la abre con «Agregar apartado», no viaja nada que no escribió.
 * Los demás opcionales abren si ya traen contenido.
 */
export function opcionalesAbiertosAlInicio(form, ctx = {}) {
    const disponibles = opcionalesDisponibles(ctx).map((o) => o.id);
    const abiertos = new Set();
    for (const id of disponibles) {
        if (id !== 'especialidad' && contenidoApartado(id, form)) abiertos.add(id);
    }
    if (ctx.montarEspecialidad && disponibles.includes('especialidad')) abiertos.add('especialidad');
    return abiertos;
}

/**
 * Apartados a pintar, en orden. `especialidadPrimero`: la nota de especialidad va antes del motivo
 * (diseño «especialidad primero» y tipo de consulta gineco-obstétrica, como hoy).
 */
export function apartadosVisibles(abiertos, ctx = {}) {
    const { esCuestionario = false, especialidadPrimero = false } = ctx;
    const disponibles = new Set(opcionalesDisponibles(ctx).map((o) => o.id));
    const fijos = esCuestionario ? [] : SIEMPRE.map((s) => s.id);
    const abiertosValidos = [...(abiertos || [])].filter((id) => disponibles.has(id));
    const todos = new Set([...fijos, ...abiertosValidos]);

    let orden = ORDEN_DOCUMENTO.filter((id) => todos.has(id));
    if (especialidadPrimero && todos.has('especialidad')) {
        orden = orden.filter((id) => id !== 'especialidad');
        const despuesDe = orden.indexOf('alergias');
        orden.splice(despuesDe >= 0 ? despuesDe + 1 : 0, 0, 'especialidad');
    }
    return orden;
}

export function etiquetaApartado(id, { etiquetaExamen } = {}) {
    if (id === 'examen' && etiquetaExamen) return etiquetaExamen;
    return trEn(contextoDeEtiqueta(id))([...SIEMPRE, ...OPCIONALES].find((a) => a.id === id)?.etiqueta ?? id);
}

// «Plan» del apartado y del campo `plan` es la P de la nota SOAP (contexto soap: 治療計画, no la プラン de suscripción o
// de dieta). Lo demás, con el contexto de la consulta. En español las dos dan lo mismo.
function contextoDeEtiqueta(clave) {
    return clave === 'plan' ? 'soap' : 'consulta';
}

// ── Errores del servidor ──────────────────────────────────────────────────────

const ERROR_A_APARTADO = {
    reason: 'motivo', subjective: 'padecimiento', objective: 'exploracion', physical_exam: 'examen',
    review_of_systems: 'revision', assessment: 'diagnostico', diagnoses: 'diagnostico', plan: 'plan',
    extra_notes: 'notas', prescriptions: 'receta', medical_order: 'ordenes', vaccines: 'vacunas',
    surgical_note: 'quirurgica', specialty_code: 'especialidad', specialty_data: 'especialidad',
    specialty_visual_data: 'especialidad', allergies: 'alergias', allergy_status: 'alergias',
    virtual_doctor_notes: 'ia', study_orders: 'ordenes',
    pulse: 'signos', bp_systolic: 'signos', bp_diastolic: 'signos', respiratory_rate: 'signos',
    temperature_c: 'signos', oxygen_saturation: 'signos', glucose_mg_dl: 'signos', weight_kg: 'signos',
    height_m: 'signos', bmi: 'signos',
};

/** Apartado al que pertenece un error de validación (`prescriptions.0.medication` → receta). */
export function apartadoDeError(clave) {
    const raiz = String(clave || '').split('.')[0];
    return ERROR_A_APARTADO[raiz] ?? 'datos';
}

const ETIQUETA_CAMPO = {
    patient_id: 'Paciente', consulted_at: 'Fecha de la consulta', visit_kind: 'Tipo de visita',
    service_id: 'Servicio', consult_charge: 'Costo', doctor_id: 'Médico', clinic_or_hospital: 'Clínica u hospital',
    invitation_token: 'Invitación del cuestionario', medical_notes: 'Notas fijas del paciente', appointment_id: 'Cita',
    pulse: 'Pulso', bp_systolic: 'Presión sistólica', bp_diastolic: 'Presión diastólica', respiratory_rate: 'Frecuencia respiratoria',
    temperature_c: 'Temperatura', oxygen_saturation: 'Saturación de oxígeno', glucose_mg_dl: 'Glucosa', weight_kg: 'Peso',
    height_m: 'Talla', bmi: 'IMC', reason: 'Motivo', subjective: 'Padecimiento actual', objective: 'Exploración física',
    physical_exam: 'Examen físico detallado', review_of_systems: 'Revisión por sistemas', assessment: 'Análisis',
    plan: 'Plan', extra_notes: 'Notas adicionales', virtual_doctor_notes: 'Asistente IA', specialty_code: 'Especialidad',
    specialty_data: 'Datos de especialidad', allergy_status: 'Alergias',
};

const ETIQUETA_LISTA = {
    diagnoses: 'Diagnóstico', prescriptions: 'Medicamento', vaccines: 'Vacuna', allergies: 'Alergia',
    study_orders: 'Estudio', medical_order: 'Orden', surgical_note: 'Nota quirúrgica', photos: 'Foto', files: 'Archivo',
};

/** Etiqueta legible de una llave de error: `prescriptions.1.medication` → «Medicamento 2». */
export function etiquetaError(clave) {
    const partes = String(clave || '').split('.');
    if (ETIQUETA_CAMPO[partes[0]] && partes.length === 1) return trEn(contextoDeEtiqueta(partes[0]))(ETIQUETA_CAMPO[partes[0]]);
    if (ETIQUETA_LISTA[partes[0]]) {
        const n = /^\d+$/.test(partes[1] ?? '') ? ` ${Number(partes[1]) + 1}` : '';
        return `${trEn('consulta')(ETIQUETA_LISTA[partes[0]])}${n}`;
    }
    return trEn('consulta')(ETIQUETA_CAMPO[partes[0]] ?? clave);
}

/** Lista de errores para el aviso de la pantalla, en el orden de la nota. */
export function resumenErrores(errors) {
    const orden = ['datos', ...ORDEN_DOCUMENTO];
    return Object.entries(errors || {})
        .map(([clave, mensaje]) => ({
            clave,
            apartado: apartadoDeError(clave),
            etiqueta: etiquetaError(clave),
            mensaje: Array.isArray(mensaje) ? mensaje.join(' ') : String(mensaje ?? ''),
        }))
        .sort((a, b) => orden.indexOf(a.apartado) - orden.indexOf(b.apartado));
}

/** Tipo de falla al guardar según el estado HTTP (0 o sin estado: sin red). */
export function clasificarFallo(status) {
    if (!status) return 'red';
    if (status === 419 || status === 401) return 'sesion';
    if (status === 403) return 'permiso';
    if (status === 413) return 'tamano';
    return 'servidor';
}

/**
 * ¿El envío terminó redirigido fuera de las consultas? Con Laravel 13 el POST del navegador pasa la protección
 * CSRF por origen (Sec-Fetch-Site), así que una sesión vencida no da 419: `auth` redirige al inicio de sesión
 * (o un middleware a cambiar contraseña) y el XHR sigue la redirección. Éxito (/v2/consultations/{id}) y error de
 * validación (de vuelta a create-documento) se quedan bajo /v2/consultations/. Devuelve 'sesion', 'cuenta' o null.
 */
export function redireccionInesperada(urlFinal, prefijo = '/v2/consultations/') {
    if (!urlFinal) return null;
    let ruta;
    try { ruta = new URL(urlFinal, 'http://x').pathname; } catch { return null; }
    if (ruta.startsWith(prefijo)) return null;
    return /^\/login\b/.test(ruta) ? 'sesion' : 'cuenta';
}

/** Motivo del servidor contra el escrito, sin importar espacios ni mayúsculas. «Consultas anteriores» lo recorta
 * con Str::limit(…, 140), que deja el inicio (sin espacios al final) y agrega «...». */
export function motivoCoincide(delServidor, escrito) {
    const a = normalizarTexto(escrito);
    const b = normalizarTexto(delServidor);
    if (a === b) return true;
    if (!b.endsWith('...')) return false;
    const inicio = b.slice(0, -3).trim();
    return inicio.length > 0 && a.startsWith(inicio);
}

const mismoNumero = (x, y) => {
    const a = hayValor(x) && Number.isFinite(Number(x)) ? Number(x) : null;
    const b = hayValor(y) && Number.isFinite(Number(y)) ? Number(y) : null;
    return a === b || (a !== null && b !== null && Math.abs(a - b) < 1e-6);
};

/**
 * Tras un 5xx o una caída de red la consulta pudo haberse guardado (el servidor guarda en una transacción y
 * después escribe bitácora, notas de IA e invitación). Se busca en «consultas anteriores» SOLO entre las que no
 * existían antes de mandar (`idsPrevios`), sin los borradores del Dictado abiertos desde esta pantalla (`excluir`),
 * con la misma fecha y hora, el mismo motivo y los mismos signos. Así no se confunde con una consulta anterior del
 * mismo paciente ni con un borrador vacío.
 */
export function coincideConsultaGuardada(recientes, form, { idsPrevios = null, excluir = [] } = {}) {
    const minuto = String(form?.consulted_at || '').replace(' ', 'T').slice(0, 16);
    if (minuto.length < 16) return null;
    const previos = idsPrevios ? new Set([...idsPrevios].map(Number)) : null;
    const fuera = new Set([...(excluir || [])].map(Number));
    return (Array.isArray(recientes) ? recientes : []).find((c) => {
        const id = Number(c.id);
        if (fuera.has(id) || (previos && previos.has(id))) return false;
        if (String(c.consulted_at || '').replace(' ', 'T').slice(0, 16) !== minuto) return false;
        if (!motivoCoincide(c.reason, form?.reason)) return false;
        return [...VITALES, 'bmi'].every((k) => mismoNumero(c[k], form?.[k]));
    }) ?? null;
}

function normalizarTexto(t) {
    return String(t ?? '').replace(/\s+/g, ' ').trim().toLocaleLowerCase('es-MX');
}

/** Id de la consulta si la URL es la de verla (`/v2/consultations/123`): el servidor ya la aceptó. */
export function consultaDeUrl(url) {
    if (!url) return null;
    let ruta;
    try { ruta = new URL(url, 'http://x').pathname; } catch { return null; }
    const m = ruta.match(/^\/v2\/consultations\/(\d+)\/?$/);
    return m ? Number(m[1]) : null;
}

/** ¿Esta petición de axios es el envío de la consulta? (para que el interceptor no toque ninguna otra). */
export function esEnvioDeConsulta(config, urlGuardado) {
    if (!config || String(config.method || '').toLowerCase() !== 'post') return false;
    try {
        return new URL(config.url, 'http://x').pathname === new URL(urlGuardado, 'http://x').pathname;
    } catch {
        return false;
    }
}

export function mensajeFallo(tipo, status) {
    switch (tipo) {
        case 'sesion':
            return tr('Tu sesión venció y la consulta no se guardó. Todo lo que escribiste sigue aquí: inicia sesión en otra pestaña y después pulsa «Reintentar».');
        case 'red':
            return tr('No hubo conexión con el servidor y la consulta no se guardó. Lo que escribiste sigue aquí: revisa la red y pulsa «Reintentar».');
        case 'permiso':
            return tr('El servidor no te dejó guardar esta consulta (error 403). Lo que escribiste sigue aquí.');
        case 'tamano':
            return tr('La consulta es demasiado grande para enviarse (error 413). Lo que escribiste sigue aquí.');
        case 'cuenta':
            return tr('Exclie pidió completar un paso de tu cuenta antes de guardar y la consulta no se guardó. Lo que escribiste sigue aquí: abre Exclie en otra pestaña, resuelve lo que pida y pulsa «Reintentar».');
        default:
            return tr`El servidor no pudo guardar la consulta${status ? tr` (error ${status})` : ''}. Lo que escribiste sigue aquí: pulsa «Reintentar»; si se repite, avisa a soporte.`;
    }
}

// ── Lo que el sistema ya sabe ─────────────────────────────────────────────────

const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

/** Fecha de pared tal cual llega (sin zona): «2026-11-26T10:30:00» → «26 nov 2026». */
export function fechaCorta(valor, { conAnio = true, conHora = false } = {}) {
    const m = String(valor || '').match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/);
    if (!m) return '';
    const base = `${Number(m[3])} ${MESES[Number(m[2]) - 1]}${conAnio ? ` ${m[1]}` : ''}`;
    return conHora && m[4] ? `${base}, ${m[4]}:${m[5]}` : base;
}

export function edad(nacimiento, hoy = new Date()) {
    const m = String(nacimiento || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!m) return null;
    let anios = hoy.getFullYear() - Number(m[1]);
    const mes = hoy.getMonth() + 1;
    if (mes < Number(m[2]) || (mes === Number(m[2]) && hoy.getDate() < Number(m[3]))) anios -= 1;
    return anios >= 0 ? anios : null;
}

const num = (v) => (hayValor(v) && Number.isFinite(Number(v)) ? Number(v) : null);

/**
 * Último valor conocido de cada signo, de la consulta más reciente que lo tenga. `consultas` es la lista de
 * «consultas anteriores» (ConsultationQuickViewService::recent), de la más nueva a la más vieja.
 */
export function ultimosSignos(consultas) {
    const out = {};
    const lista = Array.isArray(consultas) ? consultas : [];
    const poner = (llave, valor, c) => {
        if (out[llave] === undefined && valor !== null) out[llave] = { valor, fecha: c.consulted_at };
    };
    for (const c of lista) {
        const s = num(c.bp_systolic);
        const d = num(c.bp_diastolic);
        if (s !== null && d !== null) poner('presion', `${s}/${d}`, c);
        poner('pulse', num(c.pulse), c);
        poner('respiratory_rate', num(c.respiratory_rate), c);
        poner('temperature_c', num(c.temperature_c), c);
        poner('oxygen_saturation', num(c.oxygen_saturation), c);
        poner('glucose_mg_dl', num(c.glucose_mg_dl), c);
        poner('weight_kg', num(c.weight_kg), c);
        poner('height_m', num(c.height_m), c);
        poner('bmi', num(c.bmi), c);
    }
    return out;
}

/** La toma más reciente que tiene algún signo, para el panel derecho. */
export function ultimaToma(consultas) {
    const lista = Array.isArray(consultas) ? consultas : [];
    const c = lista.find((x) => VITALES.some((k) => num(x[k]) !== null) || num(x.bmi) !== null);
    if (!c) return null;
    const valores = [];
    const s = num(c.bp_systolic);
    const d = num(c.bp_diastolic);
    if (s !== null && d !== null) valores.push({ etiqueta: tr('Presión'), valor: `${s}/${d}` });
    if (num(c.weight_kg) !== null) valores.push({ etiqueta: tr('Peso'), valor: `${num(c.weight_kg)} kg` });
    if (num(c.bmi) !== null) valores.push({ etiqueta: tr('IMC'), valor: String(num(c.bmi)) });
    if (num(c.pulse) !== null) valores.push({ etiqueta: tr('Pulso'), valor: String(num(c.pulse)) });
    if (num(c.temperature_c) !== null) valores.push({ etiqueta: tr('Temp.'), valor: `${num(c.temperature_c)} °C` });
    if (num(c.oxygen_saturation) !== null) valores.push({ etiqueta: 'SpO₂', valor: `${num(c.oxygen_saturation)} %` });
    if (num(c.glucose_mg_dl) !== null) valores.push({ etiqueta: tr('Glucosa'), valor: String(num(c.glucose_mg_dl)) });
    return { consultaId: c.id, fecha: c.consulted_at, valores };
}

const normalizar = (t) => String(t ?? '').trim().toLocaleLowerCase('es-MX').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/\s+/g, ' ');

/** code_system de consultation_diagnoses → tipo de medical_catalogs (inverso de mapCodeSystem del servidor). */
export function tipoCatalogo(codeSystem) {
    return { icd10: 'CIE10', icd11: 'CIE11', custom: 'PERSONAL' }[codeSystem] ?? 'CIE10';
}

/**
 * Diagnósticos que el paciente ya tiene, como sugerencias de un toque. Lee `name` y `date`, que es lo que
 * manda Patient::allDiagnoses() (la tarjeta «Diagnósticos previos» de hoy lee `description` y `consulted_at`,
 * que no existen); tolera las dos formas. Quita los que ya están elegidos.
 */
export function sugerenciasDiagnostico(historicos, elegidos, limite = 6) {
    const yaElegidos = (Array.isArray(elegidos) ? elegidos : []).map((d) => ({
        desc: normalizar(d.description),
        code: normalizar(d.code),
        tipo: d.type,
    }));
    const vistos = new Set();
    const out = [];
    for (const h of Array.isArray(historicos) ? historicos : []) {
        const descripcion = String(h.name ?? h.description ?? '').trim();
        if (!descripcion) continue;
        const codigo = String(h.code ?? '').trim();
        const tipo = tipoCatalogo(h.code_system);
        const clave = normalizar(descripcion);
        if (vistos.has(clave)) continue;
        const elegido = yaElegidos.some((e) => e.desc === clave
            || (tipo !== 'PERSONAL' && codigo && e.code === normalizar(codigo) && (!e.tipo || e.tipo === tipo)));
        if (elegido) continue;
        vistos.add(clave);
        out.push({ clave, codigo, descripcion, tipo, fecha: h.date ?? h.consulted_at ?? null });
        if (out.length >= limite) break;
    }
    return out;
}

/** Del resultado de búsqueda del catálogo, la entrada que es exactamente esa sugerencia (o null). */
export function elegirDelCatalogo(resultados, sugerencia) {
    const lista = Array.isArray(resultados) ? resultados : [];
    if (sugerencia.tipo === 'PERSONAL') {
        return lista.find((r) => r.type === 'PERSONAL' && normalizar(r.description) === sugerencia.clave) ?? null;
    }
    return lista.find((r) => r.type === sugerencia.tipo && normalizar(r.code) === normalizar(sugerencia.codigo)) ?? null;
}

/**
 * Diagnóstico para `form.diagnoses`: la entrada del catálogo si se encontró (igual que elegirla en
 * DiagnosisManager) o, si no, código y descripción, que el servidor guarda sin catálogo
 * (SaveConsultationRelationshipsAction, rama «sin catálogo»).
 */
export function diagnosticoParaFormulario(sugerencia, catalogo = null) {
    if (catalogo) {
        // eslint-disable-next-line no-unused-vars
        const { _mine, uses, ...limpio } = catalogo;
        return limpio;
    }
    return {
        id: null,
        code: sugerencia.tipo === 'PERSONAL' ? (sugerencia.codigo || 'PERSONAL') : sugerencia.codigo,
        description: sugerencia.descripcion.slice(0, 255),
        type: sugerencia.tipo,
    };
}

const fechaOrden = (v) => String(v || '').replace(' ', 'T');

/** Última consulta con receta (de `patient.consultations`, que el servidor ya trae con sus recetas). */
export function ultimaReceta(consultas) {
    const lista = (Array.isArray(consultas) ? consultas : [])
        .filter((c) => Array.isArray(c.prescriptions) && c.prescriptions.length > 0)
        .slice()
        .sort((a, b) => fechaOrden(b.consulted_at).localeCompare(fechaOrden(a.consulted_at)));
    const c = lista[0];
    if (!c) return null;
    return { consultaId: c.id, fecha: c.consulted_at, renglones: c.prescriptions };
}

/** Renglón con la misma forma que agrega PrescriptionManager. */
export function renglonParaFormulario(p) {
    return {
        medication: String(p.medication ?? '').trim(),
        medication_id: p.medication_id ?? null,
        dosage: p.dosage ?? '',
        frequency: p.frequency ?? '',
        duration: p.duration ?? '',
        notes: p.notes ?? '',
        route: p.route ?? '',
        generic_name: p.generic_name ?? null,
        presentation: p.presentation ?? '',
        controlled_group: p.controlled_group ? p.controlled_group : null,
    };
}

const claveRenglon = (r) => [r.medication, r.dosage, r.frequency].map(normalizar).join('|');

/**
 * «Repetir la última receta»: copia los renglones a esta captura (no crea otra consulta) y no duplica
 * los que ya están con el mismo medicamento, dosis y frecuencia.
 */
export function repetirReceta(actuales, renglones) {
    const lista = Array.isArray(actuales) ? [...actuales] : [];
    const presentes = new Set(lista.map(claveRenglon));
    let agregados = 0;
    let repetidos = 0;
    for (const p of Array.isArray(renglones) ? renglones : []) {
        const r = renglonParaFormulario(p);
        if (!r.medication) continue;
        const k = claveRenglon(r);
        if (presentes.has(k)) { repetidos += 1; continue; }
        presentes.add(k);
        lista.push(r);
        agregados += 1;
    }
    return { lista, agregados, repetidos };
}

/** Texto corto de un renglón de receta: «1 tableta · cada 12 h · 90 días». */
export function detalleRenglon(p) {
    return [p.dosage, p.frequency, p.duration].map((x) => String(x ?? '').trim()).filter(Boolean).join(' · ');
}

// El texto del Médico Virtual se sanea con markdownSeguro de @/Utils/htmlSeguro (módulo común del repo).

// ── Navegación, preferencia y marcas ──────────────────────────────────────────

/** URL de destino conservando los parámetros de la actual (`?patient=…&invitation=…`). */
export function urlConParametros(base, search) {
    const params = new URLSearchParams(String(search || '').replace(/^\?/, ''));
    if ([...params.keys()].length === 0) return base;
    const [ruta, propia = ''] = String(base).split('?');
    const union = new URLSearchParams(propia);
    for (const [k, v] of params) union.append(k, v);
    return `${ruta}?${union.toString()}`;
}

/** ¿Pedir confirmación antes de una visita de Inertia? Solo navegaciones GET completas con cambios sin guardar. */
export function debeAvisarAlSalir(visit, { sucio = false, permitido = false, urlActual = null } = {}) {
    if (!sucio || permitido || !visit) return false;
    if (String(visit.method || 'get').toLowerCase() !== 'get') return false;
    if (Array.isArray(visit.only) && visit.only.length > 0) return false;
    if (Array.isArray(visit.except) && visit.except.length > 0) return false;
    if (visit.prefetch) return false;
    // Recargar la misma pantalla conservando el estado (router.reload) no se lleva lo escrito.
    if (urlActual && visit.preserveState) {
        const destino = String(visit.url?.href ?? visit.url ?? '').split('#')[0];
        if (destino === String(urlActual).split('#')[0]) return false;
    }
    return true;
}

export function esAtajoGuardar(e) {
    return Boolean(e && (e.ctrlKey || e.metaKey) && !e.altKey && String(e.key || '').toLowerCase() === 's');
}

export const PREFIJO_PREFERENCIA = 'exclie.consultaNueva.activa';
export const CLAVE_CIERRE = 'exclie.consultaNueva.cierre';
export const CLAVE_REDIRECCION = 'exclie.consultaNueva.redirigida';
const VENTANA_CIERRE_MS = 120000;
const VENTANA_REDIRECCION_MS = 15000;

export function clavePreferencia(userId) {
    return `${PREFIJO_PREFERENCIA}.${userId ?? 'anon'}`;
}

/** El almacenamiento puede no existir o lanzar (ventana privada, sitio bloqueado): nunca rompe la pantalla. */
export function leerPreferencia(storage, userId) {
    try { return storage?.getItem(clavePreferencia(userId)) === '1'; } catch { return false; }
}

export function guardarPreferencia(storage, userId, activa) {
    try {
        if (activa) storage?.setItem(clavePreferencia(userId), '1');
        else storage?.removeItem(clavePreferencia(userId));
        return true;
    } catch { return false; }
}

/** Marca sin datos clínicos: solo la hora en que se mandó a guardar desde la pantalla nueva. */
export function marcarCierre(storage, ahora = Date.now()) {
    try { storage?.setItem(CLAVE_CIERRE, String(ahora)); } catch { /* sin almacenamiento: no hay hoja de cierre */ }
}

export function quitarCierre(storage) {
    try { storage?.removeItem(CLAVE_CIERRE); } catch { /* nada */ }
}

/** ¿Mostrar la hoja de cierre? Se consume una sola vez y caduca a los dos minutos. */
export function tomarCierre(storage, ahora = Date.now()) {
    let valor = null;
    try { valor = storage?.getItem(CLAVE_CIERRE); storage?.removeItem(CLAVE_CIERRE); } catch { return false; }
    const t = Number(valor);
    return Number.isFinite(t) && t > 0 && ahora - t >= 0 && ahora - t <= VENTANA_CIERRE_MS;
}

/**
 * Evita el rebote: si hace menos de 15 s ya se intentó abrir la pantalla nueva y se volvió a la de hoy
 * (falló o el médico regresó con «Atrás»), no se redirige otra vez.
 */
export function debeRedirigir(storage, ahora = Date.now()) {
    try {
        const t = Number(storage?.getItem(CLAVE_REDIRECCION));
        if (Number.isFinite(t) && t > 0 && ahora - t >= 0 && ahora - t < VENTANA_REDIRECCION_MS) return false;
        storage?.setItem(CLAVE_REDIRECCION, String(ahora));
        return true;
    } catch {
        return true;
    }
}

export function limpiarRedireccion(storage) {
    try { storage?.removeItem(CLAVE_REDIRECCION); } catch { /* nada */ }
}

/** Resumen de lo que quedó en una consulta guardada, para la hoja de cierre. */
export function resumenCierre(consulta) {
    const c = consulta || {};
    const avance = avanceEsenciales(c, { esCuestionario: c.specialty_code === 'questionnaires' });
    const partes = [];
    if (avance.aplica) {
        partes.push(avance.faltan.length === 0
            ? tr('Nota completa')
            : tr`Nota con ${avance.hechos.length} de ${avance.total} apartados esenciales`);
    } else {
        partes.push(tr('Cuestionario guardado'));
    }
    const n = (x) => (Array.isArray(x) ? x.length : 0);
    const recetas = n(c.prescriptions);
    if (recetas) partes.push(tr`Receta con ${recetas} ${recetas === 1 ? tr('medicamento') : tr('medicamentos')}`);
    if (n(c.orders) || n(c.study_orders)) partes.push(tr('Órdenes'));
    if (n(c.vaccines)) partes.push(`${n(c.vaccines)} ${n(c.vaccines) === 1 ? 'vacuna' : 'vacunas'}`);
    if (c.surgical_note) partes.push(tr('Nota quirúrgica'));
    return { texto: partes.join(' · '), conReceta: recetas > 0, faltan: avance.faltan.map((f) => f.etiqueta) };
}

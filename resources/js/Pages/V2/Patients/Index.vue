<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { Head, useForm, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch, nextTick, onMounted } from 'vue';
import { useGooglePlaces } from '@/composables/useGooglePlaces';
import { useLocale } from '@/composables/useLocale';
import { useSnackbar } from '@/composables/useSnackbar';
import CurpValidator from '@/Components/V2/CurpValidator.vue';
import { SUFIJO_BORRADOR } from '@/Utils/curp';
import PacienteFila from '@/Components/V2/Pacientes/PacienteFila.vue';
import { normalizePhoneForWhatsApp } from '@/Utils/whatsapp';

const snackbar = useSnackbar();
const { tr } = useLocale();

const props = defineProps({
    patients: { type: Object, required: true },
    prospects: { type: Array, default: () => [] },
    states: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    create: { type: Boolean, default: false },
    // snake_case como los manda el servidor (Inertia no los convierte).
    search_truncated: { type: Boolean, default: false },
    search_limit: { type: Number, default: 300 },
});

const page = usePage();
const isSuperAdmin = computed(() => {
    const roles = page.props?.auth?.user?.roles || [];
    return Array.isArray(roles) && roles.includes('Super Admin');
});

// La lista ya no tiene buscador propio: el término llega por la URL desde la barra superior (decisión del 28-nov).
const search = computed(() => props.filters.search || '');
const sexFilter = computed(() => props.filters.sex || null);
const ageFilter = computed(() => props.filters.age_group || null);
const hasFilters = computed(() => !!(sexFilter.value || ageFilter.value));
const isDayMode = computed(() => !search.value && !hasFilters.value);

const SEX_OPTIONS = [
    { value: 'F', label: tr('Mujeres') },
    { value: 'M', label: tr('Hombres') },
];
const AGE_OPTIONS = [
    { value: 'pediatric', label: tr('Menores de 18') },
    { value: 'adult', label: tr('De 18 a 64') },
    { value: 'senior', label: tr('65 o más') },
];
const sexLabel = computed(() => SEX_OPTIONS.find((o) => o.value === sexFilter.value)?.label || tr('Sexo'));
const ageLabel = computed(() => AGE_OPTIONS.find((o) => o.value === ageFilter.value)?.label || tr('Edad'));

// Navega conservando término y filtros; `changes` con null quita ese parámetro.
function visitList(changes = {}) {
    const params = { search: search.value, sex: sexFilter.value, age_group: ageFilter.value, ...changes };
    Object.keys(params).forEach((k) => {
        if (params[k] === null || params[k] === '' || params[k] === undefined) delete params[k];
    });
    router.get(route('v2.patients.index'), params);
}

function clearSearch() {
    visitList({ search: null, page: null });
}
function setSexFilter(value) {
    visitList({ sex: value, page: null });
}
function setAgeFilter(value) {
    visitList({ age_group: value, page: null });
}
function clearFilters() {
    visitList({ sex: null, age_group: null, page: null });
}
function goToPage(p) {
    visitList({ page: p > 1 ? p : null });
}

const totalPatients = computed(() => Number(props.patients.total) || 0);
const countText = computed(() => {
    const n = totalPatients.value;
    if (search.value) {
        if (n === 0) return '';
        return n === 1 ? tr('1 resultado · Enter abre el expediente') : tr`${n} resultados`;
    }
    if (hasFilters.value) return n === 1 ? tr('1 paciente') : tr`${n} pacientes`;
    return n === 1 ? tr('1 paciente con cita hoy') : tr`${n} pacientes con cita hoy`;
});

function newConsultation(patient) {
    router.visit(route('v2.patients.consultations.create', { patient: patient.id }));
}

// Sin resultados: «¿Quieres darlo de alta?» abre el alta con lo que se buscó (nombre, teléfono o fecha).
function openCreateFromSearch() {
    openCreate();
    const term = String(search.value || '').trim();
    if (!term) return;
    let rest = [];
    term.split(/\s+/).forEach((token) => {
        const date = parseSearchDate(token);
        if (date && !form.birth_date) {
            form.birth_date = date;
            birthDateText.value = formatDate(`${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`);
        } else {
            rest.push(token);
        }
    });
    const text = rest.join(' ');
    const digits = text.replace(/\D+/g, '');
    if (/^\+?[\d\s\-().]+$/.test(text) && digits.length >= 7) {
        form.mobile_phone = digits;
    } else if (text && !/\d/.test(text)) {
        const { first_name, paternal, maternal } = splitProspectName(text);
        form.first_name = first_name;
        form.paternal_last_name = paternal;
        form.maternal_last_name = maternal;
    }
}

// Mismos formatos que el servidor (PatientSearchService::parseBirthDate).
function parseSearchDate(token) {
    let m = token.match(/^(\d{4})[/\-.](\d{1,2})[/\-.](\d{1,2})$/);
    let y, mo, d;
    let twoDigitYear = false;
    if (m) {
        [y, mo, d] = [Number(m[1]), Number(m[2]), Number(m[3])];
    } else {
        m = token.match(/^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{2}|\d{4})$/);
        if (!m) return null;
        [d, mo, y] = [Number(m[1]), Number(m[2]), Number(m[3])];
        if (m[3].length === 2) {
            twoDigitYear = true;
            y += 2000;
        }
    }
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const build = (year) => {
        const date = new Date(year, mo - 1, d);
        return date.getFullYear() === year && date.getMonth() === mo - 1 && date.getDate() === d ? date : null;
    };
    let date = build(y);
    // Una fecha de nacimiento nunca es futura: con año corto se toma el siglo anterior.
    if (twoDigitYear && (!date || date > today)) date = build(y - 100);
    return date && date <= today && date.getFullYear() >= 1880 ? date : null;
}

// Auto-open create modal if create=true query param is present
onMounted(() => {
    if (props.create) {
        nextTick(() => {
            openCreate();
        });
    }
});

const maritalStatusOptions = [
    { label: tr('Soltero(a)'), value: 'SOLTERO' },
    { label: tr('Casado(a)'), value: 'CASADO' },
    { label: tr('Divorciado(a)'), value: 'DIVORCIADO' },
    { label: tr('Viudo(a)'), value: 'VIUDO' },
    { label: tr('Unión Libre'), value: 'UNION_LIBRE' },
];

const bloodTypeOptions = [
    { label: 'A+', value: 'A+' },
    { label: 'A-', value: 'A-' },
    { label: 'B+', value: 'B+' },
    { label: 'B-', value: 'B-' },
    { label: 'AB+', value: 'AB+' },
    { label: 'AB-', value: 'AB-' },
    { label: 'O+', value: 'O+' },
    { label: 'O-', value: 'O-' },
];

const pageTitle = computed(() => {
    if (search.value) return tr('Pacientes · búsqueda');
    return isDayMode.value ? tr('Pacientes del día') : tr('Pacientes');
});

function openPatientRecord(patientId) {
    window.location.assign(route('v2.patients.show', patientId));
}

function openWhatsAppChat(patient) {
    const phone = normalizePhoneForWhatsApp(patient?.mobile_phone);
    if (!phone) return;
    const fullName = [patient?.first_name, patient?.paternal_last_name, patient?.maternal_last_name]
        .filter(Boolean)
        .join(' ');
    const text = encodeURIComponent(`Hola ${fullName || ''}, te contactamos de Exclie.`.trim());
    window.open(`https://wa.me/${phone}?text=${text}`, '_blank', 'noopener,noreferrer');
}

/**
 * Parsea un string de fecha evitando la interpretación UTC.
 * Acepta varios formatos del backend:
 *   "1978-07-22"                       → ok
 *   "1978-07-22T00:00:00.000000Z"      → extrae "1978-07-22" (Laravel cast date)
 *   "1978-07-22 00:00:00"              → extrae "1978-07-22"
 * En todos los casos forzamos T00:00:00 SIN zona horaria para que el navegador
 * lo interprete como medianoche local — evita que un usuario en CDT (-6) vea
 * "1978-07-21" cuando la fecha real es 22.
 */
const parseDateLocal = (dateString) => {
    if (!dateString) return null;
    const s = String(dateString);
    const datePart = s.length >= 10 ? s.slice(0, 10) : s;
    const d = new Date(datePart + 'T00:00:00');
    return isNaN(d.getTime()) ? null : d;
};

const formatDate = (dateString) => {
    if (!dateString) return '';
    const date = parseDateLocal(dateString);
    if (!date || isNaN(date.getTime())) return '';
    const day = String(date.getDate()).padStart(2, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const year = date.getFullYear();
    return `${day}/${month}/${year}`;
};

const dialogOpen = ref(false);
const editing = ref(null);
const calculatedAge = ref(null);
const birthDateText = ref('');

// Google Places Autocomplete (headless — UI controlado por Vuetify)
const places = useGooglePlaces();

function findStateIdByName(stateName) {
    if (!stateName || !props.states?.length) return null;
    const normalized = stateName.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    return props.states.find(s => {
        const sNorm = s.name.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        return sNorm === normalized || sNorm.includes(normalized) || normalized.includes(sNorm);
    })?.id ?? null;
}

function onStreetInput(value) {
    places.fetchSuggestions(value);
}

function dismissPlacesSuggestions() {
    window.setTimeout(() => places.dismiss(), 200);
}

async function onPlaceSuggestionSelected(suggestion) {
    const parsed = await places.selectSuggestion(suggestion);
    if (!parsed) return;
    form.address_street = parsed.street || form.address_street;
    form.address_ext_number = parsed.streetNumber || form.address_ext_number;
    form.address_neighborhood = parsed.neighborhood || form.address_neighborhood;
    form.address_postal_code = parsed.postalCode || form.address_postal_code;
    const stateId = findStateIdByName(parsed.state);
    if (stateId) form.address_state_id = stateId;
}

watch(dialogOpen, async (open) => {
    if (open) {
        places.init();
    } else {
        places.destroy();
    }
});

const form = useForm({
    profile_photo: null,
    first_name: '',
    paternal_last_name: '',
    maternal_last_name: '',
    sex: 'F',
    birth_date: null,
    birth_state_id: null,
    curp: '',
    email: '',
    mobile_phone: '',
    home_phone: '',
    marital_status: null,
    blood_type: null,
    occupation: '',
    referred_by: '',
    dependency: '',
    address_street: '',
    address_ext_number: '',
    address_int_number: '',
    address_neighborhood: '',
    address_postal_code: '',
    // ⚠️ Debe declararse aquí aunque solo se llene desde Google Places:
    // Inertia serializa ÚNICAMENTE las claves presentes en el useForm inicial.
    // Sin esto, `form.address_state_id = ...` en runtime nunca llegaba al backend
    // y el estado quedaba NULL aunque el domicilio sí se guardara.
    address_state_id: null,
});

const photoPreview = ref(null);
const photoInput = ref(null);

function selectPhoto() {
    photoInput.value?.click();
}

function updatePhotoPreview(event) {
    const file = event.target.files[0];
    if (!file) return;

    form.profile_photo = file;

    const reader = new FileReader();
    reader.onload = (e) => {
        photoPreview.value = e.target.result;
    };
    reader.readAsDataURL(file);
}

function deletePhoto() {
    form.profile_photo = null;
    photoPreview.value = null;
    if (photoInput.value) {
        photoInput.value.value = '';
    }
}

// Sync text input with calendar
watch(() => birthDateText.value, (newText) => {
    if (!newText || newText.includes('_')) return;

    // Parse DD/MM/YYYY
    const parts = newText.split('/');
    if (parts.length === 3) {
        const day = parseInt(parts[0]);
        const month = parseInt(parts[1]) - 1;
        const year = parseInt(parts[2]);

        if (!isNaN(day) && !isNaN(month) && !isNaN(year)) {
            const date = new Date(year, month, day);
            if (date.getDate() === day && date.getMonth() === month) {
                form.birth_date = date;
            }
        }
    }
});

// Calculate age when birth_date changes
watch(() => form.birth_date, (newDate) => {
    if (!newDate) {
        calculatedAge.value = null;
        return;
    }

    // Ensure newDate is a Date object
    const birthDate = newDate instanceof Date ? newDate : new Date(newDate);
    if (isNaN(birthDate.getTime())) {
        calculatedAge.value = null;
        return;
    }

    const today = new Date();
    let age = today.getFullYear() - birthDate.getFullYear();
    const monthDiff = today.getMonth() - birthDate.getMonth();

    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
        age--;
    }

    calculatedAge.value = age >= 0 ? age : null;
});

// Generate CURP draft when relevant fields change
watch(
    [
        () => form.first_name,
        () => form.paternal_last_name,
        () => form.maternal_last_name,
        () => form.sex,
        () => form.birth_date,
        () => form.birth_state_id,
    ],
    () => {
        if (
            form.first_name &&
            form.paternal_last_name &&
            form.sex &&
            form.birth_date &&
            form.birth_state_id
        ) {
            const curpDraft = generateCurpDraft();
            if (curpDraft && (!form.curp || form.curp.length < 18)) {
                form.curp = curpDraft;
            }
        }
    }
);

function generateCurpDraft() {
    try {
        const state = props.states.find(s => Number(s.id) === Number(form.birth_state_id));
        if (!state || !state.curp_code) return null;

        // Ensure birthDate is a Date object, usando parseDateLocal para evitar
        // que "YYYY-MM-DD" se interprete como UTC medianoche (mostraría día -1 en CST).
        const birthDate = form.birth_date instanceof Date ? form.birth_date : parseDateLocal(form.birth_date);
        if (isNaN(birthDate.getTime())) return null;

        const normalizeForCurp = (value) => {
            return String(value || '')
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .toUpperCase()
                .replace(/[^A-Z]/g, '');
        };

        const firstLetter = (value) => normalizeForCurp(value).charAt(0) || 'X';
        const firstInternalVowel = (value) => {
            const normalized = normalizeForCurp(value);
            const match = normalized.slice(1).match(/[AEIOU]/);
            return match ? match[0] : 'X';
        };
        const firstInternalConsonant = (value) => {
            const normalized = normalizeForCurp(value);
            const match = normalized.slice(1).match(/[BCDFGHJKLMNPQRSTVWXYZ]/);
            return match ? match[0] : 'X';
        };

        // Initials
        const paternalInitial = firstLetter(form.paternal_last_name);
        const paternalVowel = firstInternalVowel(form.paternal_last_name);
        const maternalInitial = firstLetter(form.maternal_last_name || 'X');
        const firstNameInitial = firstLetter(form.first_name);

        // Format date
        const year = birthDate.getFullYear().toString().slice(-2);
        const month = String(birthDate.getMonth() + 1).padStart(2, '0');
        const day = String(birthDate.getDate()).padStart(2, '0');

        // Sex (CURP standard: H hombre, M mujer)
        const sexLetter = form.sex === 'M' ? 'H' : 'M';

        // Internal consonants
        const paternalConsonant = firstInternalConsonant(form.paternal_last_name);
        const maternalConsonant = firstInternalConsonant(form.maternal_last_name || 'X');
        const firstNameConsonant = firstInternalConsonant(form.first_name);

        // Borrador (18): las 16 posiciones + «XX» en homoclave y dígito. La posición 18 de una CURP real siempre es
        // dígito: con XX el borrador no puede pasar por completa (con «00» a veces cuadraba por azar). Se guarda
        // «por confirmar» (CurpValidator::isDraft) y la recepción la completa después.
        const curp = `${paternalInitial}${paternalVowel}${maternalInitial}${firstNameInitial}${year}${month}${day}${sexLetter}${state.curp_code}${paternalConsonant}${maternalConsonant}${firstNameConsonant}${SUFIJO_BORRADOR}`;

        return curp.toUpperCase();
    } catch (e) {
        return null;
    }
}

function openCreate() {
    editing.value = null;
    form.reset();
    calculatedAge.value = null;
    birthDateText.value = '';
    photoPreview.value = null;
    dialogOpen.value = true;
}

/**
 * Divide un nombre completo "Juan Pérez García" en first/paternal/maternal.
 * Heurística mexicana: 4+ palabras → primeras N-2 = first_name; última = maternal.
 */
function splitProspectName(fullName) {
    const parts = String(fullName || '').trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return { first_name: '', paternal: '', maternal: '' };
    if (parts.length === 1) return { first_name: parts[0], paternal: '', maternal: '' };
    if (parts.length === 2) return { first_name: parts[0], paternal: parts[1], maternal: '' };
    if (parts.length === 3) return { first_name: parts[0], paternal: parts[1], maternal: parts[2] };
    return {
        first_name: parts.slice(0, parts.length - 2).join(' '),
        paternal: parts[parts.length - 2],
        maternal: parts[parts.length - 1],
    };
}

function registerProspect(prospect) {
    editing.value = null;
    form.reset();
    const { first_name, paternal, maternal } = splitProspectName(prospect.name);
    form.first_name = first_name;
    form.paternal_last_name = paternal;
    form.maternal_last_name = maternal;
    if (prospect.phone) {
        form.mobile_phone = prospect.phone;
    }
    calculatedAge.value = null;
    birthDateText.value = '';
    photoPreview.value = null;
    dialogOpen.value = true;
}

function openEdit(row) {
    editing.value = row;
    form.first_name = row.first_name || '';
    form.paternal_last_name = row.paternal_last_name || '';
    form.maternal_last_name = row.maternal_last_name || '';
    form.sex = row.sex || 'M';
    // Usar parseDateLocal para evitar que "YYYY-MM-DD" se interprete como UTC medianoche
    form.birth_date = row.birth_date ? parseDateLocal(row.birth_date) : null;
    form.birth_state_id = row.birth_state_id || null;
    form.curp = row.curp || '';
    form.email = row.email || '';
    form.mobile_phone = row.mobile_phone || '';
    form.home_phone = row.home_phone || '';
    form.marital_status = row.marital_status || null;
    form.blood_type = row.blood_type || null;
    form.occupation = row.occupation || '';
    form.referred_by = row.referred_by || '';
    form.dependency = row.dependency || '';
    form.address_street = row.address_street || '';
    form.address_ext_number = row.address_ext_number || '';
    form.address_int_number = row.address_int_number || '';
    form.address_neighborhood = row.address_neighborhood || '';
    form.address_postal_code = row.address_postal_code || '';
    form.address_state_id = row.address_state_id || null;

    // Lo que el diálogo mostró al abrir, para mandar después solo lo que cambió.
    editOriginal = Object.fromEntries(EDIT_OPTIONAL_FIELDS.map((k) => [k, form[k]]));
    editOriginal.birth_date = row.birth_date || null;

    // Set birth date text for display
    if (row.birth_date) {
        birthDateText.value = formatDate(row.birth_date);
    }

    dialogOpen.value = true;
}

// La fila del listado solo trae nombre, sexo, nacimiento, CURP, correo y celular: el resto de los campos llega
// vacío al diálogo. Mandarlos así borraba en el servidor domicilio, tipo de sangre, ocupación, teléfono de casa…
// (2026-11-09). Igual que PatientQuickEditDialog: al editar, los campos opcionales solo viajan si cambiaron.
const EDIT_OPTIONAL_FIELDS = [
    'maternal_last_name', 'birth_state_id', 'curp', 'email', 'mobile_phone', 'home_phone', 'marital_status',
    'blood_type', 'occupation', 'referred_by', 'dependency', 'address_street', 'address_ext_number',
    'address_int_number', 'address_neighborhood', 'address_postal_code', 'address_state_id',
];
let editOriginal = {};

function sameEditValue(a, b) {
    return String(a ?? '') === String(b ?? '');
}

/**
 * Traduce el primer error de validación a algo que el médico entienda.
 * El caso más frecuente es el CURP duplicado, que llegaba como el mensaje crudo
 * de MariaDB ("Duplicate entry '1-LODA860104...' for key uq_patients_org_curp").
 */
function firstErrorMessage(errors) {
    const raw = String(Object.values(errors || {})[0] || '');

    if (/duplicate entry/i.test(raw) || /uq_patients_org_curp/i.test(raw)) {
        return tr('Ya existe un paciente registrado con ese CURP.');
    }

    return raw || tr('No se pudo guardar. Revisa los datos marcados en rojo.');
}

function submit() {
    // Convert birth_date to ISO format before submitting.
    // Usamos los métodos locales (getFullYear/getMonth/getDate) para evitar
    // que toISOString() convierta a UTC y pueda cambiar el día en zonas -UTC.
    let birthDateISO = null;
    if (form.birth_date) {
        const dateObj = form.birth_date instanceof Date ? form.birth_date : parseDateLocal(form.birth_date);
        if (dateObj && !isNaN(dateObj.getTime())) {
            const y = dateObj.getFullYear();
            const m = String(dateObj.getMonth() + 1).padStart(2, '0');
            const d = String(dateObj.getDate()).padStart(2, '0');
            birthDateISO = `${y}-${m}-${d}`;
        }
    }

    // Temporarily update the form data
    const originalBirthDate = form.birth_date;
    form.birth_date = birthDateISO;

    const isUpdate = !!editing.value;

    const options = {
        onSuccess: () => {
            dialogOpen.value = false;
            form.reset();
            birthDateText.value = '';
            calculatedAge.value = null;
            photoPreview.value = null;
            snackbar.showSuccess(isUpdate ? tr('Paciente actualizado') : tr('Paciente registrado'));
        },
        onError: (errors) => {
            form.birth_date = originalBirthDate;
            // Sin esto el diálogo se quedaba abierto sin señal alguna: varios
            // campos usan `hide-details` y el error nunca se veía.
            snackbar.showError(firstErrorMessage(errors));
        },
    };

    if (!editing.value) {
        // Reset transform: si se editó antes en esta misma sesión, el form
        // recuerda transform({_method:'PUT'}) y mandaría POST con _method=PUT
        // a /v2/patients (sin id) → 405. transform identidad limpia eso.
        form.transform((data) => data).post(route('v2.patients.store'), options);
    } else {
        // For updates with file uploads, we need to use POST with _method=PUT
        form.transform((data) => {
            const payload = { ...data, _method: 'PUT' };
            if (!payload.profile_photo) delete payload.profile_photo;
            Object.keys(editOriginal).forEach((k) => {
                if (sameEditValue(payload[k], editOriginal[k])) delete payload[k];
            });
            return payload;
        }).post(route('v2.patients.update', editing.value.id), {
            ...options,
            forceFormData: true,
            preserveScroll: true,
        });
    }
}

const confirmDialogOpen = ref(false);
const confirmDialogMessage = ref('');
const confirmDialogHeader = ref('');
const confirmDialogAccept = ref(null);

function showConfirm({ message, header, accept }) {
    confirmDialogMessage.value = message;
    confirmDialogHeader.value = header || tr('Confirmar');
    confirmDialogAccept.value = accept;
    confirmDialogOpen.value = true;
}

function acceptConfirm() {
    if (confirmDialogAccept.value) confirmDialogAccept.value();
    confirmDialogOpen.value = false;
}

function destroyRow(row) {
    if (!isSuperAdmin.value) return;
    showConfirm({
        message: tr`¿Eliminar paciente "${`${row.first_name} ${row.paternal_last_name}`}"?`,
        header: tr('Confirmar'),
        accept: () => form.delete(route('v2.patients.destroy', row.id)),
    });
}

const isAssigning = ref(false);
const assignedCredentials = ref(null);
const showCredentialsDialog = ref(false);

function copyActivationLink() {
    navigator.clipboard?.writeText(assignedCredentials.value?.activationUrl || '');
    snackbar.showSuccess(tr('Enlace copiado'));
}

function assignAccount(row) {
    if (isAssigning.value) return;
    showConfirm({
        message: tr`¿Dar acceso al portal a ${row.first_name}? Se abrirá WhatsApp con un enlace de un solo uso para que cree su contraseña.`,
        header: tr('Asignar Cuenta Portal'),
        accept: () => {
            isAssigning.value = true;
            import('axios').then(axios => {
                axios.default.post(route('clinical.patients.assign-account', row.id))
                .then(response => {
                    // Show credentials dialog so doctor can see them
                    if (response.data.credentials) {
                        assignedCredentials.value = {
                            patientName: row.first_name + ' ' + (row.paternal_last_name || ''),
                            email: response.data.credentials.email,
                            activationUrl: response.data.credentials.activation_url,
                        };
                        showCredentialsDialog.value = true;
                    }
                    if (response.data.whatsapp_url) {
                        window.open(response.data.whatsapp_url, '_blank');
                    }
                })
                .catch(error => {
                    console.error(error);
                    snackbar.showError(error.response?.data?.message || tr('Error al asignar cuenta'));
                })
                .finally(() => {
                    isAssigning.value = false;
                });
            });
        },
    });
}

// ============ TELECONSULTA ============
const teleconsultDialogOpen = ref(false);
const teleconsultPatient = ref(null);
const teleconsultLoading = ref(false);
const teleconsultMeetLink = ref(null);

function startTeleconsultation(patient) {
    teleconsultPatient.value = patient;
    teleconsultMeetLink.value = null;
    teleconsultDialogOpen.value = true;
}

async function createTeleconsultMeet() {
    if (!teleconsultPatient.value) return;

    teleconsultLoading.value = true;

    try {
        const axios = (await import('axios')).default;

        const response = await axios.post(route('telemedicine.instant', teleconsultPatient.value.id));

        if (response.data.success && response.data.meet_link) {
            teleconsultMeetLink.value = response.data.meet_link;
        } else {
            snackbar.showError(response.data.message || tr('No se pudo crear la teleconsulta'));
        }
    } catch (error) {
        console.error('Error al crear teleconsulta:', error);
        const msg = error.response?.data?.message || tr('Error al crear la videollamada.');
        if (error.response?.status === 403 || msg.includes('Google')) {
            snackbar.showWarning('Debes conectar Google Calendar primero. Ve a Mi Perfil > Cuentas.');
        } else {
            snackbar.showError(msg);
        }
    } finally {
        teleconsultLoading.value = false;
    }
}

function openTeleconsultMeet() {
    if (teleconsultMeetLink.value) {
        window.open(teleconsultMeetLink.value, '_blank');
    }
}

function copyTeleconsultLink() {
    if (teleconsultMeetLink.value) {
        navigator.clipboard.writeText(teleconsultMeetLink.value)
            .then(() => snackbar.showSuccess(tr('Enlace copiado al portapapeles')))
            .catch(() => snackbar.showError(tr('No se pudo copiar el enlace')));
    }
}
</script>

<template>
    <Head :title="pageTitle" />

    <LayoutV2 title="Pacientes">
        <div class="pacientes-lista">
            <div class="cabeza">
                <div>
                    <h1 class="text-h5 font-weight-bold text-high-emphasis">Pacientes</h1>
                    <p class="text-body-2 text-medium-emphasis mt-1">
                        Busca por nombre, teléfono o CURP desde la barra de arriba.
                    </p>
                </div>
                <v-btn color="primary" variant="flat" rounded="pill" class="text-none" prepend-icon="mdi-plus" @click="openCreate">
                    Nuevo paciente
                </v-btn>
            </div>

            <!-- Término que llegó de la barra superior, con forma clara de quitarlo -->
            <div v-if="search" class="termino">
                <span class="text-body-1 text-medium-emphasis">Resultados para</span>
                <span class="text-body-1 font-weight-medium text-high-emphasis termino-valor">«{{ search }}»</span>
                <v-btn variant="tonal" size="small" rounded="pill" class="text-none" prepend-icon="mdi-close" @click="clearSearch">
                    Quitar búsqueda
                </v-btn>
            </div>

            <!-- Filtros con respaldo en el servidor: sexo y grupo de edad -->
            <div class="filtros">
                <v-menu location="bottom start">
                    <template #activator="{ props: menuProps }">
                        <v-chip
                            v-bind="menuProps"
                            :variant="sexFilter ? 'tonal' : 'outlined'"
                            :color="sexFilter ? 'primary' : undefined"
                            append-icon="mdi-chevron-down"
                            :class="{ 'font-weight-medium': sexFilter }"
                        >{{ sexLabel }}</v-chip>
                    </template>
                    <v-list density="compact" min-width="180">
                        <v-list-item
                            v-for="o in SEX_OPTIONS"
                            :key="o.value"
                            :title="o.label"
                            :active="sexFilter === o.value"
                            color="primary"
                            @click="setSexFilter(o.value)"
                        />
                        <v-list-item v-if="sexFilter" title="Todos" @click="setSexFilter(null)" />
                    </v-list>
                </v-menu>

                <v-menu location="bottom start">
                    <template #activator="{ props: menuProps }">
                        <v-chip
                            v-bind="menuProps"
                            :variant="ageFilter ? 'tonal' : 'outlined'"
                            :color="ageFilter ? 'primary' : undefined"
                            append-icon="mdi-chevron-down"
                            :class="{ 'font-weight-medium': ageFilter }"
                        >{{ ageLabel }}</v-chip>
                    </template>
                    <v-list density="compact" min-width="180">
                        <v-list-item
                            v-for="o in AGE_OPTIONS"
                            :key="o.value"
                            :title="o.label"
                            :active="ageFilter === o.value"
                            color="primary"
                            @click="setAgeFilter(o.value)"
                        />
                        <v-list-item v-if="ageFilter" title="Todas las edades" @click="setAgeFilter(null)" />
                    </v-list>
                </v-menu>

                <v-btn v-if="hasFilters" variant="text" size="small" class="text-none" @click="clearFilters">Quitar filtros</v-btn>
            </div>

            <p v-if="countText" class="text-body-2 text-medium-emphasis cuenta">{{ countText }}</p>
            <p v-if="search_truncated" class="text-body-2 text-medium-emphasis cuenta">
                Se muestran los primeros {{ search_limit }}. Escribe más del nombre o agrega la fecha de nacimiento para afinar.
            </p>

            <v-card v-if="patients.data.length" variant="flat" border rounded="lg" class="lista">
                <PacienteFila
                    v-for="p in patients.data"
                    :key="p.id"
                    :patient="p"
                    :show-time="isDayMode"
                    :can-delete="isSuperAdmin"
                    :autofocus="!!search && patients.data.length === 1"
                    @open="openPatientRecord(p.id)"
                    @new-consultation="newConsultation"
                    @edit="openEdit"
                    @whatsapp="openWhatsAppChat"
                    @teleconsult="startTeleconsultation"
                    @invite-portal="assignAccount"
                    @delete="destroyRow"
                />
            </v-card>

            <!-- Estados vacíos que orientan -->
            <v-card v-else variant="flat" border rounded="lg" class="vacio">
                <v-avatar size="56" color="primary" variant="tonal" class="mb-4">
                    <v-icon size="28">{{ search ? 'mdi-account-search-outline' : 'mdi-account-multiple-outline' }}</v-icon>
                </v-avatar>
                <template v-if="search">
                    <div class="text-h6 text-high-emphasis">Sin resultados. ¿Quieres darlo de alta?</div>
                    <p class="text-body-2 text-medium-emphasis mt-1 mb-4">
                        No encontramos a «{{ search }}» entre tus pacientes{{ hasFilters ? ' con estos filtros' : '' }}.
                    </p>
                    <div class="d-flex flex-wrap ga-2 justify-center">
                        <v-btn color="primary" variant="flat" rounded="pill" class="text-none" prepend-icon="mdi-account-plus" @click="openCreateFromSearch">
                            Dar de alta
                        </v-btn>
                        <v-btn v-if="hasFilters" variant="text" class="text-none" @click="clearFilters">Quitar filtros</v-btn>
                        <v-btn variant="text" class="text-none" @click="clearSearch">Quitar búsqueda</v-btn>
                    </div>
                </template>
                <template v-else-if="hasFilters">
                    <div class="text-h6 text-high-emphasis">Ningún paciente cumple estos filtros</div>
                    <p class="text-body-2 text-medium-emphasis mt-1 mb-4">Prueba con otro filtro o quítalos.</p>
                    <v-btn variant="tonal" color="primary" rounded="pill" class="text-none" @click="clearFilters">Quitar filtros</v-btn>
                </template>
                <template v-else>
                    <div class="text-h6 text-high-emphasis">Hoy no hay pacientes con cita</div>
                    <p class="text-body-2 text-medium-emphasis mt-1">
                        Busca a cualquier paciente desde la barra de arriba, o elige un filtro para ver a tus pacientes.
                    </p>
                </template>
            </v-card>

            <div v-if="patients.last_page > 1" class="paginacion">
                <span class="text-body-2 text-medium-emphasis">
                    {{ patients.from }} a {{ patients.to }} de {{ patients.total }}
                </span>
                <v-pagination
                    :model-value="patients.current_page"
                    :length="patients.last_page"
                    :total-visible="5"
                    density="comfortable"
                    rounded="circle"
                    active-color="primary"
                    @update:model-value="goToPage"
                />
            </div>

            <!-- Citas de hoy cuyo paciente aún no tiene expediente (prospectos) -->
            <section v-if="isDayMode && prospects.length > 0" class="mt-8">
                <h2 class="text-subtitle-1 font-weight-medium text-high-emphasis">Citas de hoy sin expediente ({{ prospects.length }})</h2>
                <p class="text-body-2 text-medium-emphasis mb-3">El paciente tiene cita pero todavía no se ha capturado.</p>
                <v-card variant="flat" border rounded="lg" class="lista">
                    <div v-for="item in prospects" :key="item.appointment_id" class="prospecto">
                        <div class="text-body-2 font-weight-medium text-high-emphasis">{{ item.start || '--:--' }}</div>
                        <div class="nombre-prospecto">
                            <div class="text-body-1 font-weight-medium text-high-emphasis text-truncate">{{ item.name }}</div>
                            <div class="text-body-2 text-medium-emphasis">{{ item.phone || 'Sin teléfono' }}</div>
                        </div>
                        <v-btn variant="text" color="primary" class="text-none" prepend-icon="mdi-account-plus" @click="registerProspect(item)">
                            Registrar paciente
                        </v-btn>
                    </div>
                </v-card>
            </section>

            <!-- Dialog Modal para Crear/Editar Paciente -->
            <v-dialog v-model="dialogOpen" max-width="896">
                <v-card>
                    <v-card-title>{{ editing ? 'Editar Paciente' : 'Nuevo Paciente' }}</v-card-title>
                    <v-card-text>
                        <div class="space-y-4">
                            <!-- Photo Upload Section -->
                            <div class="rounded-lg border border-surface-200 dark:border-surface-700 p-4 bg-surface-0 dark:bg-surface-900">
                                <h3 class="mb-3 text-sm font-semibold text-surface-700 dark:text-surface-300">Foto de Perfil</h3>
                                <div class="flex items-center gap-4">
                                    <div class="flex-shrink-0">
                                        <div v-if="photoPreview" class="relative">
                                            <img :src="photoPreview" alt="Preview" class="h-24 w-24 rounded-full object-cover border-2 border-surface-200 dark:border-surface-700" />
                                            <button
                                                type="button"
                                                @click="deletePhoto"
                                                class="absolute -top-1 -right-1 rounded-full bg-red-500 p-1 text-white hover:bg-red-600 transition-colors"
                                            >
                                                <v-icon size="small">mdi-close</v-icon>
                                            </button>
                                        </div>
                                        <div v-else class="h-24 w-24 rounded-full bg-surface-100 dark:bg-surface-800 flex items-center justify-center border-2 border-dashed border-surface-300 dark:border-surface-600">
                                            <v-icon size="48" color="grey">mdi-account</v-icon>
                                        </div>
                                    </div>

                                    <div class="flex-1">
                                        <input
                                            ref="photoInput"
                                            type="file"
                                            accept="image/*"
                                            class="hidden"
                                            @change="updatePhotoPreview"
                                        />
                                        <v-btn variant="flat" color="secondary" prepend-icon="mdi-upload" size="small" @click="selectPhoto">Seleccionar Foto</v-btn>
                                        <p class="mt-2 text-xs text-surface-500 dark:text-surface-400">
                                            JPG, PNG o GIF. Máximo 2MB.
                                        </p>
                                        <small v-if="form.errors.profile_photo" class="text-red-600 block mt-1">{{ form.errors.profile_photo }}</small>
                                    </div>
                                </div>
                            </div>

                            <!-- Datos Personales -->
                            <div class="rounded-lg border border-surface-200 dark:border-surface-700 p-4 bg-surface-0 dark:bg-surface-900">
                                <h3 class="mb-3 text-sm font-semibold text-surface-700 dark:text-surface-300">Datos Personales</h3>
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Nombre(s) *</label>
                                        <v-text-field v-model="form.first_name" variant="outlined" density="compact" :hide-details="!form.errors.first_name" :error-messages="form.errors.first_name" class="mt-1 w-full" placeholder="Ingrese el nombre" />
                                        <small v-if="form.errors.first_name" class="text-red-600">{{ form.errors.first_name }}</small>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Apellido Paterno *</label>
                                        <v-text-field v-model="form.paternal_last_name" variant="outlined" density="compact" :hide-details="!form.errors.paternal_last_name" :error-messages="form.errors.paternal_last_name" class="mt-1 w-full" placeholder="Ingrese apellido paterno" />
                                        <small v-if="form.errors.paternal_last_name" class="text-red-600">{{ form.errors.paternal_last_name }}</small>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Apellido Materno</label>
                                        <v-text-field v-model="form.maternal_last_name" variant="outlined" density="compact" :hide-details="!form.errors.maternal_last_name" :error-messages="form.errors.maternal_last_name" class="mt-1 w-full" placeholder="Ingrese apellido materno" />
                                        <small v-if="form.errors.maternal_last_name" class="text-red-600">{{ form.errors.maternal_last_name }}</small>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Sexo *</label>
                                        <v-radio-group
                                            v-model="form.sex"
                                            inline
                                            hide-details
                                            density="compact"
                                            class="mt-1"
                                            :error="!!form.errors.sex"
                                        >
                                            <v-radio value="M">
                                                <template #label>
                                                    <v-icon class="mr-1" size="small">mdi-gender-male</v-icon>
                                                    Masculino
                                                </template>
                                            </v-radio>
                                            <v-radio value="F">
                                                <template #label>
                                                    <v-icon class="mr-1" size="small">mdi-gender-female</v-icon>
                                                    Femenino
                                                </template>
                                            </v-radio>
                                        </v-radio-group>
                                        <small v-if="form.errors.sex" class="text-red-600">{{ form.errors.sex }}</small>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Fecha de Nacimiento *</label>
                                        <v-text-field
                                            v-model="birthDateText"
                                            variant="outlined"
                                            density="compact"
                                            hide-details
                                            placeholder="DD/MM/AAAA"
                                            class="mt-1 w-full"
                                            :error="!!form.errors.birth_date"
                                        />
                                        <small v-if="calculatedAge !== null" class="text-xs text-indigo-600 dark:text-indigo-400 font-medium block">
                                            Edad: {{ calculatedAge }} años
                                        </small>
                                        <small v-if="form.errors.birth_date" class="text-red-600">{{ form.errors.birth_date }}</small>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Estado de Nacimiento</label>
                                        <v-autocomplete
                                            v-model="form.birth_state_id"
                                            :items="states"
                                            item-title="name"
                                            item-value="id"
                                            placeholder="Selecciona estado"
                                            variant="outlined"
                                            density="compact"
                                            hide-details
                                            class="mt-1 w-full"
                                            :error="!!form.errors.birth_state_id"
                                        />
                                        <small v-if="form.errors.birth_state_id" class="text-red-600">{{ form.errors.birth_state_id }}</small>
                                    </div>
                                </div>
                            </div>

                            <!-- CURP y Datos Clínicos -->
                            <div class="rounded-lg border border-surface-200 dark:border-surface-700 p-4 bg-surface-0 dark:bg-surface-900">
                                <h3 class="mb-3 text-sm font-semibold text-surface-700 dark:text-surface-300">Identificación y Datos Clínicos</h3>
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <div class="sm:col-span-3">
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300 mb-1 d-block">CURP</label>
                                        <CurpValidator
                                            v-model="form.curp"
                                            :error-message="form.errors.curp"
                                            :current-data="{
                                                first_name: form.first_name,
                                                paternal_last_name: form.paternal_last_name,
                                                maternal_last_name: form.maternal_last_name,
                                                sex: form.sex,
                                                birth_date: form.birth_date,
                                            }"
                                            @apply-renapo="(data) => {
                                                if (data.first_name) form.first_name = data.first_name;
                                                if (data.paternal_last_name) form.paternal_last_name = data.paternal_last_name;
                                                if (data.maternal_last_name) form.maternal_last_name = data.maternal_last_name;
                                                if (data.sex) form.sex = data.sex;
                                                if (data.birth_date) form.birth_date = data.birth_date;
                                            }"
                                        />
                                        <small class="text-xs text-surface-500 dark:text-surface-400 block mt-1">
                                            Se genera un <strong>candidato</strong> a partir de los datos capturados. Los últimos 2 dígitos (homoclave) son oficiales de RENAPO y no pueden calcularse localmente. Captura el CURP real del INE del paciente y presiona <strong>Validar RENAPO</strong>.
                                        </small>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Tipo de Sangre</label>
                                        <v-select
                                            v-model="form.blood_type"
                                            :items="bloodTypeOptions"
                                            item-title="label"
                                            item-value="value"
                                            placeholder="Selecciona"
                                            variant="outlined"
                                            density="compact"
                                            hide-details
                                            class="mt-1 w-full"
                                        />
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Estado Civil</label>
                                        <v-select
                                            v-model="form.marital_status"
                                            :items="maritalStatusOptions"
                                            item-title="label"
                                            item-value="value"
                                            placeholder="Selecciona"
                                            variant="outlined"
                                            density="compact"
                                            hide-details
                                            class="mt-1 w-full"
                                        />
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Ocupación</label>
                                        <v-text-field v-model="form.occupation" variant="outlined" density="compact" :hide-details="!form.errors.occupation" :error-messages="form.errors.occupation" class="mt-1 w-full" placeholder="Ej: Ingeniero" />
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Dependencia</label>
                                        <v-text-field v-model="form.dependency" variant="outlined" density="compact" :hide-details="!form.errors.dependency" :error-messages="form.errors.dependency" class="mt-1 w-full" placeholder="Ej: IMSS, ISSSTE" />
                                    </div>
                                </div>
                            </div>

                            <!-- Dirección -->
                            <div class="rounded-lg border border-surface-200 dark:border-surface-700 p-4 bg-surface-0 dark:bg-surface-900">
                                <h3 class="mb-3 text-sm font-semibold text-surface-700 dark:text-surface-300">Dirección</h3>
                                <div class="grid gap-3 sm:grid-cols-4">
                                    <div class="sm:col-span-2" style="position: relative;">
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">
                                            Calle
                                            <v-icon v-if="places.isLoaded.value" size="14" color="success" class="ml-1">mdi-map-marker-check</v-icon>
                                        </label>
                                        <v-text-field
                                            v-model="form.address_street"
                                            variant="outlined"
                                            density="compact"
                                            :hide-details="!form.errors.address_street"
                                            :error-messages="form.errors.address_street"
                                            class="mt-1 w-full"
                                            placeholder="Escribe para buscar dirección..."
                                            @update:model-value="onStreetInput"
                                            @blur="dismissPlacesSuggestions"
                                        />
                                        <v-card
                                            v-if="places.showSuggestions.value && places.suggestions.value.length"
                                            style="position: absolute; top: 100%; left: 0; right: 0; z-index: 100; max-height: 240px; overflow-y: auto;"
                                            elevation="8"
                                            rounded="lg"
                                        >
                                            <v-list density="compact">
                                                <v-list-item
                                                    v-for="(s, i) in places.suggestions.value"
                                                    :key="i"
                                                    @mousedown.prevent="onPlaceSuggestionSelected(s)"
                                                    style="cursor: pointer;"
                                                >
                                                    <template #prepend>
                                                        <v-icon size="18" color="primary">mdi-map-marker</v-icon>
                                                    </template>
                                                    <v-list-item-title class="text-body-2">{{ s.text }}</v-list-item-title>
                                                </v-list-item>
                                            </v-list>
                                        </v-card>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Núm. Ext.</label>
                                        <v-text-field v-model="form.address_ext_number" variant="outlined" density="compact" :hide-details="!form.errors.address_ext_number" :error-messages="form.errors.address_ext_number" class="mt-1 w-full" />
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Núm. Int.</label>
                                        <v-text-field v-model="form.address_int_number" variant="outlined" density="compact" :hide-details="!form.errors.address_int_number" :error-messages="form.errors.address_int_number" class="mt-1 w-full" />
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Colonia</label>
                                        <v-text-field v-model="form.address_neighborhood" variant="outlined" density="compact" :hide-details="!form.errors.address_neighborhood" :error-messages="form.errors.address_neighborhood" class="mt-1 w-full" />
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Código Postal</label>
                                        <v-text-field v-model="form.address_postal_code" variant="outlined" density="compact" :hide-details="!form.errors.address_postal_code" :error-messages="form.errors.address_postal_code" placeholder="00000" maxlength="5" class="mt-1 w-full" />
                                        <small v-if="form.errors.address_postal_code" class="text-red-600">{{ form.errors.address_postal_code }}</small>
                                    </div>
                                </div>
                            </div>

                            <!-- Contacto -->
                            <div class="rounded-lg border border-surface-200 dark:border-surface-700 p-4 bg-surface-0 dark:bg-surface-900">
                                <h3 class="mb-3 text-sm font-semibold text-surface-700 dark:text-surface-300">Información de Contacto</h3>
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Email</label>
                                        <v-text-field v-model="form.email" type="email" variant="outlined" density="compact" :hide-details="!form.errors.email" :error-messages="form.errors.email" class="mt-1 w-full" />
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Teléfono Móvil</label>
                                        <v-text-field v-model="form.mobile_phone" variant="outlined" density="compact" :hide-details="!form.errors.mobile_phone" :error-messages="form.errors.mobile_phone" class="mt-1 w-full" placeholder="10 dígitos" />
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Teléfono Casa</label>
                                        <v-text-field v-model="form.home_phone" variant="outlined" density="compact" :hide-details="!form.errors.home_phone" :error-messages="form.errors.home_phone" class="mt-1 w-full" />
                                    </div>
                                    <div class="sm:col-span-3">
                                        <label class="text-xs font-medium text-surface-700 dark:text-surface-300">Referido por</label>
                                        <v-text-field v-model="form.referred_by" variant="outlined" density="compact" :hide-details="!form.errors.referred_by" :error-messages="form.errors.referred_by" class="mt-1 w-full" placeholder="¿Quién refirió al paciente?" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </v-card-text>
                    <v-card-actions class="justify-end">
                        <v-btn variant="text" @click="dialogOpen = false">Cancelar</v-btn>
                        <v-btn variant="flat" color="primary" prepend-icon="mdi-check" :loading="form.processing" @click="submit">Guardar</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>

            <!-- Dialog de Teleconsulta -->
            <v-dialog v-model="teleconsultDialogOpen" max-width="450">
                <v-card>
                    <v-card-title>Teleconsulta</v-card-title>
                    <v-card-text>
                        <div class="space-y-4">
                            <div v-if="teleconsultPatient" class="flex items-center gap-4 p-4 bg-surface-50 dark:bg-surface-700 rounded-lg">
                                <div class="w-12 h-12 rounded-full bg-primary-100 dark:bg-primary-900/30 flex items-center justify-center">
                                    <v-icon size="x-large" color="primary">mdi-account</v-icon>
                                </div>
                                <div>
                                    <div class="font-semibold text-surface-900 dark:text-surface-0">
                                        {{ teleconsultPatient.first_name }} {{ teleconsultPatient.paternal_last_name }}
                                    </div>
                                    <div class="text-sm text-surface-500">
                                        {{ teleconsultPatient.mobile_phone || 'Sin teléfono' }}
                                    </div>
                                </div>
                            </div>

                            <div v-if="!teleconsultMeetLink" class="text-center py-6">
                                <v-icon size="x-large" color="purple">mdi-video</v-icon>
                                <p class="text-surface-600 dark:text-surface-400 mb-4">
                                    Genere un enlace de Google Meet para iniciar la teleconsulta con este paciente.
                                </p>
                                <v-btn variant="flat" color="purple" prepend-icon="mdi-plus" :loading="teleconsultLoading" @click="createTeleconsultMeet">Generar Enlace de Meet</v-btn>
                            </div>

                            <div v-else class="space-y-4">
                                <div class="p-4 bg-green-50 dark:bg-green-900/20 rounded-lg border border-green-200 dark:border-green-800">
                                    <div class="flex items-center gap-2 mb-2">
                                        <v-icon color="green">mdi-check-circle</v-icon>
                                        <span class="font-semibold text-green-700 dark:text-green-400">Enlace Generado</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <input
                                            type="text"
                                            :value="teleconsultMeetLink"
                                            readonly
                                            class="flex-1 p-2 text-sm rounded border bg-white dark:bg-surface-800 text-surface-900 dark:text-surface-0"
                                        />
                                        <v-btn icon="mdi-content-copy" variant="text" color="secondary" @click="copyTeleconsultLink" title="Copiar enlace" />
                                    </div>
                                </div>

                                <div class="flex flex-col gap-2">
                                    <v-btn variant="flat" color="success" prepend-icon="mdi-open-in-new" class="w-full" @click="openTeleconsultMeet">Abrir Google Meet</v-btn>
                                    <p class="text-xs text-surface-500 text-center">
                                        Comparta el enlace con el paciente vía WhatsApp o email.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </v-card-text>
                </v-card>
            </v-dialog>

            <v-dialog v-model="confirmDialogOpen" max-width="450">
                <v-card>
                    <v-card-title>{{ confirmDialogHeader }}</v-card-title>
                    <v-card-text>{{ confirmDialogMessage }}</v-card-text>
                    <v-card-actions class="justify-end">
                        <v-btn variant="text" @click="confirmDialogOpen = false">Cancelar</v-btn>
                        <v-btn color="error" variant="flat" @click="acceptConfirm">Confirmar</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>

            <!-- Dialog: Credenciales provisionales asignadas -->
            <v-dialog v-model="showCredentialsDialog" max-width="500" persistent>
                <v-card>
                    <v-card-title class="d-flex align-center ga-2">
                        <v-icon color="success">mdi-check-circle</v-icon>
                        Acceso al portal
                    </v-card-title>
                    <v-card-text v-if="assignedCredentials">
                        <v-alert type="info" variant="tonal" class="mb-4">
                            Se abrió WhatsApp con el enlace de activación. Si no se envió, puedes copiarlo:
                        </v-alert>
                        <div class="mb-3">
                            <div class="text-caption text-medium-emphasis">Paciente</div>
                            <div class="text-body-1 font-weight-medium">{{ assignedCredentials.patientName }}</div>
                        </div>
                        <div class="mb-3">
                            <div class="text-caption text-medium-emphasis">Usuario</div>
                            <div class="text-body-1 font-weight-medium">{{ assignedCredentials.email }}</div>
                        </div>
                        <v-text-field
                            :model-value="assignedCredentials.activationUrl"
                            label="Enlace de activación"
                            readonly
                            variant="outlined"
                            density="compact"
                            append-inner-icon="mdi-content-copy"
                            @click:append-inner="copyActivationLink"
                        />
                        <v-alert type="warning" variant="tonal" density="compact" class="mt-2">
                            Es de un solo uso y vence en 72 horas. Envíalo solo al paciente; con él crea su propia contraseña.
                        </v-alert>
                    </v-card-text>
                    <v-card-actions class="justify-end">
                        <v-btn variant="flat" color="primary" @click="showCredentialsDialog = false">Entendido</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>
        </div>
    </LayoutV2>
</template>

<style scoped>
.pacientes-lista {
    /* Ancho común de las vistas (exclie-tema.css), centrado como las demás. */
    max-width: var(--exclie-ancho-vista);
    margin-inline: auto;
    /* Aire para el botón flotante del Residente, que vive abajo a la derecha. */
    padding-bottom: 88px;
}
.cabeza {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    align-items: flex-start;
    justify-content: space-between;
    margin-bottom: 20px;
}
.cabeza h1 {
    line-height: 1.2;
}
.termino {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-bottom: 12px;
}
.termino-valor {
    overflow-wrap: anywhere;
}
.filtros {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-bottom: 14px;
}
.cuenta {
    margin-bottom: 10px;
}
.lista {
    overflow: visible;
}
.vacio {
    padding: 40px 20px;
    text-align: center;
}
.paginacion {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-start;
    gap: 8px;
    margin-top: 12px;
}
.prospecto {
    display: grid;
    grid-template-columns: 52px minmax(0, 1fr) auto;
    gap: 12px;
    align-items: center;
    padding: 12px 18px;
    border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.prospecto:first-child {
    border-top: 0;
}
.nombre-prospecto {
    min-width: 0;
}
@media (max-width: 600px) {
    .prospecto {
        grid-template-columns: 44px minmax(0, 1fr);
        padding: 12px 14px;
    }
    .prospecto .v-btn {
        grid-column: 2;
        justify-self: start;
        margin-left: -12px;
    }
}
</style>

<script setup>
import { ref, nextTick } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import axios from 'axios';
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import ContentCard from '@/Components/Sakai/ContentCard.vue';
import CurpValidator from '@/Components/V2/CurpValidator.vue';
import IneCaptureCard from '@/Components/V2/IneCaptureCard.vue';
import { useRandomEntry } from '@/composables/useRandomEntry';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    states: { type: Array, default: () => [] },
});

// Animaciones
const headerAnimation = useRandomEntry();
const formAnimation = useRandomEntry();

// Opciones para dropdowns
const sexOptions = [
    { label: tr('Masculino'), value: 'M' },
    { label: tr('Femenino'), value: 'F' },
];

const maritalStatusOptions = [
    { label: tr('Soltero/a'), value: 'Soltero/a' },
    { label: tr('Casado/a'), value: 'Casado/a' },
    { label: tr('Divorciado/a'), value: 'Divorciado/a' },
    { label: tr('Viudo/a'), value: 'Viudo/a' },
    { label: tr('Unión Libre'), value: 'Unión Libre' },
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

const relationshipOptions = [
    { label: tr('Padre'), value: 'Padre' },
    { label: tr('Madre'), value: 'Madre' },
    { label: tr('Esposo/a'), value: 'Esposo/a' },
    { label: tr('Hijo/a'), value: 'Hijo/a' },
    { label: tr('Hermano/a'), value: 'Hermano/a' },
    { label: tr('Abuelo/a'), value: 'Abuelo/a' },
    { label: tr('Tío/a'), value: 'Tío/a' },
    { label: tr('Primo/a'), value: 'Primo/a' },
    { label: tr('Amigo/a'), value: 'Amigo/a' },
    { label: tr('Otro'), value: 'Otro' },
];

const educationLevelOptions = [
    { label: tr('Sin estudios'), value: 'Sin estudios' },
    { label: tr('Primaria'), value: 'Primaria' },
    { label: tr('Secundaria'), value: 'Secundaria' },
    { label: tr('Preparatoria'), value: 'Preparatoria' },
    { label: tr('Técnico'), value: 'Técnico' },
    { label: tr('Licenciatura'), value: 'Licenciatura' },
    { label: tr('Maestría'), value: 'Maestría' },
    { label: tr('Doctorado'), value: 'Doctorado' },
];

// Form
const form = useForm({
    // Datos personales
    first_name: '',
    paternal_last_name: '',
    maternal_last_name: '',
    sex: 'F',
    birth_date: null,
    birth_place: '',
    birth_state_id: null,
    nationality: 'Mexicana',
    preferred_language: 'es',

    // Identificadores
    curp: '',
    rfc: '',
    nss: '',
    passport_number: '',

    // Contacto
    email: '',
    mobile_phone: '',
    home_phone: '',

    // Contacto de emergencia
    emergency_contact_name: '',
    emergency_phone: '',
    emergency_contact_relationship: null,

    // Sociodemográficos
    marital_status: null,
    blood_type: null,
    occupation: '',
    education_level: null,
    religion: '',

    // Dirección
    address_street: '',
    address_ext_number: '',
    address_int_number: '',
    address_neighborhood: '',
    address_postal_code: '',
    address_state_id: null,
    address_reference: '',

    // Administrativo
    referred_by: '',
    affiliation: '',
    dependency: '',
    medical_notes: '',
});

// Captura INE → prellenado del formulario
const curpValidatorRef = ref(null);

function applyIneData(payload) {
    const data = payload?.data || {};

    // Solo se llenan campos que la IA leyó; nada se borra.
    for (const [key, value] of Object.entries(data)) {
        if (value !== null && value !== undefined && key in form.data()) {
            form[key] = value;
        }
    }

    // Doble verificación: si hay CURP leída, validarla contra RENAPO de inmediato.
    if (data.curp) {
        nextTick(() => curpValidatorRef.value?.validate?.());
    }
}

// Aviso de posible duplicado: antes de guardar se busca en la organización por nombre + apellidos +
// fecha de nacimiento (normalizados) o CURP. Si hay coincidencias se pregunta; "Crear de todos modos"
// guarda sin volver a preguntar. Si la verificación falla, no se bloquea el alta.
const duplicateDialog = ref(false);
const duplicates = ref({ visibles: [], ocultos: 0 });
const checkingDuplicates = ref(false);

async function submit() {
    checkingDuplicates.value = true;
    try {
        const { data } = await axios.post(route('v2.patients.check-duplicates'), {
            first_name: form.first_name,
            paternal_last_name: form.paternal_last_name,
            maternal_last_name: form.maternal_last_name,
            birth_date: form.birth_date,
            curp: form.curp,
        });
        if ((data?.visibles?.length || 0) + (data?.ocultos || 0) > 0) {
            duplicates.value = data;
            duplicateDialog.value = true;
            return;
        }
    } catch (e) {
        // Sin aviso si la verificación no responde: el alta no depende de ella.
    } finally {
        checkingDuplicates.value = false;
    }
    save();
}

function createAnyway() {
    duplicateDialog.value = false;
    save();
}

function openExisting(id) {
    duplicateDialog.value = false;
    router.visit(route('v2.patients.show', id));
}

function save() {
    form.post(route('v2.patients.store'), {
        preserveScroll: true,
        onSuccess: () => {
            // Redirect handled by controller
        },
    });
}

function cancel() {
    router.visit(route('v2.patients.index'));
}
</script>

<template>
    <Head title="Nuevo Paciente" />
    <LayoutV2 title="Nuevo Paciente">
        <div class="space-y-6">
            <!-- Header -->
            <div
                v-motion
                :initial="headerAnimation.initial"
                :enter="headerAnimation.enter"
            >
                <h1 class="text-2xl font-bold">
                    Nuevo Paciente
                </h1>
                <p class="text-muted-color">
                    Expediente Clínico NOM-024 - Registro completo de paciente
                </p>
            </div>

            <!-- Form -->
            <ContentCard>
                <form @submit.prevent="submit" class="space-y-8">
                    <!-- Llenado rápido con INE (extracción IA, la imagen no se guarda) -->
                    <IneCaptureCard @extracted="applyIneData" />

                    <!-- Sección A: Datos Personales -->
                    <div>
                        <h2 class="text-lg font-bold text-surface-900 mb-4">
                            Datos Personales
                        </h2>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <!-- Nombre -->
                            <div>
                                <label for="first_name" class="block text-sm font-medium mb-2">
                                    Nombre(s) <span class="text-red-500">*</span>
                                </label>
                                <v-text-field variant="outlined"
                                    id="first_name"
                                    v-model="form.first_name"
                                    :error="!!form.errors.first_name"
                                    class="w-full"
                                    placeholder="Juan Carlos"
                                />
                                <small v-if="form.errors.first_name" class="text-red-500">
                                    {{ form.errors.first_name }}
                                </small>
                            </div>

                            <!-- Apellido Paterno -->
                            <div>
                                <label for="paternal_last_name" class="block text-sm font-medium mb-2">
                                    Apellido Paterno <span class="text-red-500">*</span>
                                </label>
                                <v-text-field variant="outlined"
                                    id="paternal_last_name"
                                    v-model="form.paternal_last_name"
                                    :error="!!form.errors.paternal_last_name"
                                    class="w-full"
                                    placeholder="Pérez"
                                />
                                <small v-if="form.errors.paternal_last_name" class="text-red-500">
                                    {{ form.errors.paternal_last_name }}
                                </small>
                            </div>

                            <!-- Apellido Materno -->
                            <div>
                                <label for="maternal_last_name" class="block text-sm font-medium mb-2">
                                    Apellido Materno
                                </label>
                                <v-text-field variant="outlined"
                                    id="maternal_last_name"
                                    v-model="form.maternal_last_name"
                                    :error="!!form.errors.maternal_last_name"
                                    class="w-full"
                                    placeholder="García"
                                />
                                <small v-if="form.errors.maternal_last_name" class="text-red-500">
                                    {{ form.errors.maternal_last_name }}
                                </small>
                            </div>

                            <!-- Fecha de Nacimiento -->
                            <div>
                                <label for="birth_date" class="block text-sm font-medium mb-2">
                                    Fecha de Nacimiento
                                </label>
                                <v-text-field
                                    id="birth_date"
                                    v-model="form.birth_date"
                                    type="date"
                                    variant="outlined"
                                    :error="!!form.errors.birth_date"
                                    class="w-full"
                                    :max="new Date().toISOString().slice(0, 10)"
                                />
                                <small v-if="form.errors.birth_date" class="text-red-500">
                                    {{ form.errors.birth_date }}
                                </small>
                            </div>

                            <!-- Sexo -->
                            <div>
                                <label class="block text-sm font-medium mb-2">
                                    Sexo <span class="text-red-500">*</span>
                                </label>
                                <v-radio-group
                                    v-model="form.sex"
                                    inline
                                    hide-details
                                    :error="!!form.errors.sex"
                                >
                                    <v-radio label="Masculino" value="M">
                                        <template #label>
                                            <v-icon class="mr-1" size="small">mdi-gender-male</v-icon>
                                            Masculino
                                        </template>
                                    </v-radio>
                                    <v-radio label="Femenino" value="F">
                                        <template #label>
                                            <v-icon class="mr-1" size="small">mdi-gender-female</v-icon>
                                            Femenino
                                        </template>
                                    </v-radio>
                                </v-radio-group>
                                <small v-if="form.errors.sex" class="text-red-500">
                                    {{ form.errors.sex }}
                                </small>
                            </div>

                            <!-- Lugar de Nacimiento -->
                            <div>
                                <label for="birth_place" class="block text-sm font-medium mb-2">
                                    Lugar de Nacimiento
                                </label>
                                <v-text-field variant="outlined"
                                    id="birth_place"
                                    v-model="form.birth_place"
                                    :error="!!form.errors.birth_place"
                                    class="w-full"
                                    placeholder="Ciudad, Municipio"
                                />
                                <small v-if="form.errors.birth_place" class="text-red-500">
                                    {{ form.errors.birth_place }}
                                </small>
                            </div>

                            <!-- Estado Civil -->
                            <div>
                                <label for="marital_status" class="block text-sm font-medium mb-2">
                                    Estado Civil
                                </label>
                                <v-select
                                    id="marital_status"
                                    v-model="form.marital_status"
                                    :items="maritalStatusOptions"
                                    item-title="label"
                                    item-value="value"
                                    :error="!!form.errors.marital_status"
                                    variant="outlined"
                                    class="w-full"
                                    placeholder="Seleccionar"
                                />
                                <small v-if="form.errors.marital_status" class="text-red-500">
                                    {{ form.errors.marital_status }}
                                </small>
                            </div>

                            <!-- Tipo de Sangre -->
                            <div>
                                <label for="blood_type" class="block text-sm font-medium mb-2">
                                    Tipo de Sangre
                                </label>
                                <v-select
                                    id="blood_type"
                                    v-model="form.blood_type"
                                    :items="bloodTypeOptions"
                                    item-title="label"
                                    item-value="value"
                                    :error="!!form.errors.blood_type"
                                    variant="outlined"
                                    class="w-full"
                                    placeholder="Seleccionar"
                                />
                                <small v-if="form.errors.blood_type" class="text-red-500">
                                    {{ form.errors.blood_type }}
                                </small>
                            </div>

                            <!-- Ocupación -->
                            <div>
                                <label for="occupation" class="block text-sm font-medium mb-2">
                                    Ocupación
                                </label>
                                <v-text-field variant="outlined"
                                    id="occupation"
                                    v-model="form.occupation"
                                    :error="!!form.errors.occupation"
                                    class="w-full"
                                    placeholder="Ingeniero, Estudiante, etc."
                                />
                                <small v-if="form.errors.occupation" class="text-red-500">
                                    {{ form.errors.occupation }}
                                </small>
                            </div>

                            <!-- Escolaridad -->
                            <div>
                                <label for="education_level" class="block text-sm font-medium mb-2">
                                    Escolaridad
                                </label>
                                <v-select
                                    id="education_level"
                                    v-model="form.education_level"
                                    :items="educationLevelOptions"
                                    item-title="label"
                                    item-value="value"
                                    :error="!!form.errors.education_level"
                                    variant="outlined"
                                    class="w-full"
                                    placeholder="Seleccionar"
                                />
                                <small v-if="form.errors.education_level" class="text-red-500">
                                    {{ form.errors.education_level }}
                                </small>
                            </div>

                            <!-- Religión -->
                            <div>
                                <label for="religion" class="block text-sm font-medium mb-2">
                                    Religión
                                </label>
                                <v-text-field variant="outlined"
                                    id="religion"
                                    v-model="form.religion"
                                    :error="!!form.errors.religion"
                                    class="w-full"
                                    placeholder="Católica, Cristiana, etc."
                                />
                                <small v-if="form.errors.religion" class="text-red-500">
                                    {{ form.errors.religion }}
                                </small>
                            </div>
                        </div>
                    </div>

                    <!-- Sección B: Identificación y Fiscal -->
                    <div>
                        <h2 class="text-lg font-bold text-surface-900 mb-4">
                            Identificación y Fiscal
                        </h2>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <!-- CURP + Validador RENAPO -->
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium mb-2">CURP</label>
                                <CurpValidator
                                    ref="curpValidatorRef"
                                    v-model="form.curp"
                                    :error-message="form.errors.curp"
                                    :current-data="{
                                        first_name: form.first_name,
                                        paternal_last_name: form.paternal_last_name,
                                        maternal_last_name: form.maternal_last_name,
                                        sex: form.sex,
                                        birth_date: form.birth_date,
                                        nationality: form.nationality,
                                    }"
                                    @apply-renapo="(data) => {
                                        if (data.first_name) form.first_name = data.first_name;
                                        if (data.paternal_last_name) form.paternal_last_name = data.paternal_last_name;
                                        if (data.maternal_last_name) form.maternal_last_name = data.maternal_last_name;
                                        if (data.sex) form.sex = data.sex;
                                        if (data.birth_date) form.birth_date = data.birth_date;
                                        if (data.nationality) form.nationality = data.nationality;
                                    }"
                                />
                            </div>

                            <!-- RFC -->
                            <div>
                                <label for="rfc" class="block text-sm font-medium mb-2">
                                    RFC <span class="text-blue-500 text-xs">(Facturación)</span>
                                </label>
                                <v-text-field variant="outlined"
                                    id="rfc"
                                    v-model="form.rfc"
                                    :error="!!form.errors.rfc"
                                    class="w-full uppercase"
                                    placeholder="PEGJ900115ABC"
                                    maxlength="13"
                                />
                                <small v-if="form.errors.rfc" class="text-red-500">
                                    {{ form.errors.rfc }}
                                </small>
                            </div>

                            <!-- NSS -->
                            <div>
                                <label for="nss" class="block text-sm font-medium mb-2">
                                    NSS <span class="text-blue-500 text-xs">(IMSS/ISSSTE)</span>
                                </label>
                                <v-text-field
                                    id="nss"
                                    v-model="form.nss"
                                    variant="outlined"
                                    :error="!!form.errors.nss"
                                    class="w-full"
                                    placeholder="12345678901"
                                    maxlength="11"
                                />
                                <small v-if="form.errors.nss" class="text-red-500">
                                    {{ form.errors.nss }}
                                </small>
                            </div>

                            <!-- Nacionalidad -->
                            <div>
                                <label for="nationality" class="block text-sm font-medium mb-2">
                                    Nacionalidad
                                </label>
                                <v-text-field variant="outlined"
                                    id="nationality"
                                    v-model="form.nationality"
                                    :error="!!form.errors.nationality"
                                    class="w-full"
                                    placeholder="Mexicana"
                                />
                                <small v-if="form.errors.nationality" class="text-red-500">
                                    {{ form.errors.nationality }}
                                </small>
                            </div>

                            <!-- Pasaporte -->
                            <div>
                                <label for="passport_number" class="block text-sm font-medium mb-2">
                                    Pasaporte <span class="text-blue-500 text-xs">(Extranjeros)</span>
                                </label>
                                <v-text-field variant="outlined"
                                    id="passport_number"
                                    v-model="form.passport_number"
                                    :error="!!form.errors.passport_number"
                                    class="w-full uppercase"
                                    placeholder="G12345678"
                                />
                                <small v-if="form.errors.passport_number" class="text-red-500">
                                    {{ form.errors.passport_number }}
                                </small>
                            </div>
                        </div>
                    </div>

                    <!-- Sección C: Contacto y Emergencia -->
                    <div>
                        <h2 class="text-lg font-bold text-surface-900 mb-4">
                            Contacto y Emergencia
                        </h2>

                        <!-- Contacto Personal -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                            <!-- Celular -->
                            <div>
                                <label for="mobile_phone" class="block text-sm font-medium mb-2">
                                    Celular
                                </label>
                                <v-text-field
                                    id="mobile_phone"
                                    v-model="form.mobile_phone"
                                    variant="outlined"
                                    :error="!!form.errors.mobile_phone"
                                    class="w-full"
                                    placeholder="(614) 123-4567"
                                />
                                <small v-if="form.errors.mobile_phone" class="text-red-500">
                                    {{ form.errors.mobile_phone }}
                                </small>
                            </div>

                            <!-- Email -->
                            <div>
                                <label for="email" class="block text-sm font-medium mb-2">
                                    Email
                                </label>
                                <v-text-field variant="outlined"
                                    id="email"
                                    v-model="form.email"
                                    type="email"
                                    :error="!!form.errors.email"
                                    class="w-full"
                                    placeholder="paciente@ejemplo.com"
                                />
                                <small v-if="form.errors.email" class="text-red-500">
                                    {{ form.errors.email }}
                                </small>
                            </div>

                            <!-- Teléfono Fijo -->
                            <div>
                                <label for="home_phone" class="block text-sm font-medium mb-2">
                                    Teléfono Fijo
                                </label>
                                <v-text-field
                                    id="home_phone"
                                    v-model="form.home_phone"
                                    variant="outlined"
                                    :error="!!form.errors.home_phone"
                                    class="w-full"
                                    placeholder="(614) 123-4567"
                                />
                                <small v-if="form.errors.home_phone" class="text-red-500">
                                    {{ form.errors.home_phone }}
                                </small>
                            </div>
                        </div>

                        <!-- Separador visual -->
                        <div class="border-t border-surface-200 my-6"></div>

                        <!-- Contacto de Emergencia -->
                        <div class="bg-orange-50 dark:bg-orange-900/20 p-4 rounded-lg mb-4">
                            <div class="flex items-center gap-2 mb-3">
                                <v-icon color="orange">mdi-alert</v-icon>
                                <h3 class="font-semibold text-orange-900 dark:text-orange-100">
                                    Contacto de Emergencia
                                </h3>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <!-- Nombre Contacto -->
                                <div>
                                    <label for="emergency_contact_name" class="block text-sm font-medium mb-2">
                                        Nombre Completo
                                    </label>
                                    <v-text-field variant="outlined"
                                        id="emergency_contact_name"
                                        v-model="form.emergency_contact_name"
                                        :error="!!form.errors.emergency_contact_name"
                                        class="w-full"
                                        placeholder="María Pérez García"
                                    />
                                    <small v-if="form.errors.emergency_contact_name" class="text-red-500">
                                        {{ form.errors.emergency_contact_name }}
                                    </small>
                                </div>

                                <!-- Relación -->
                                <div>
                                    <label for="emergency_contact_relationship" class="block text-sm font-medium mb-2">
                                        Relación
                                    </label>
                                    <v-select
                                        id="emergency_contact_relationship"
                                        v-model="form.emergency_contact_relationship"
                                        :items="relationshipOptions"
                                        item-title="label"
                                        item-value="value"
                                        :error="!!form.errors.emergency_contact_relationship"
                                        variant="outlined"
                                        class="w-full"
                                        placeholder="Seleccionar"
                                    />
                                    <small v-if="form.errors.emergency_contact_relationship" class="text-red-500">
                                        {{ form.errors.emergency_contact_relationship }}
                                    </small>
                                </div>

                                <!-- Teléfono Emergencia -->
                                <div>
                                    <label for="emergency_phone" class="block text-sm font-medium mb-2">
                                        Teléfono
                                    </label>
                                    <v-text-field
                                        id="emergency_phone"
                                        v-model="form.emergency_phone"
                                        variant="outlined"
                                        :error="!!form.errors.emergency_phone"
                                        class="w-full"
                                        placeholder="(614) 123-4567"
                                    />
                                    <small v-if="form.errors.emergency_phone" class="text-red-500">
                                        {{ form.errors.emergency_phone }}
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Sección D: Domicilio -->
                    <div>
                        <h2 class="text-lg font-bold text-surface-900 mb-4">
                            Domicilio
                        </h2>
                        <div class="space-y-4">
                            <!-- Fila 1: Calle, Núm Ext, Colonia, CP -->
                            <div class="grid grid-cols-12 gap-4">
                                <div class="col-span-4">
                                    <label for="address_street" class="block text-sm font-medium mb-2">
                                        Calle
                                    </label>
                                    <v-text-field variant="outlined"
                                        id="address_street"
                                        v-model="form.address_street"
                                        :error="!!form.errors.address_street"
                                        class="w-full"
                                        placeholder="Av. Juárez"
                                    />
                                    <small v-if="form.errors.address_street" class="text-red-500">
                                        {{ form.errors.address_street }}
                                    </small>
                                </div>

                                <div class="col-span-2">
                                    <label for="address_ext_number" class="block text-sm font-medium mb-2">
                                        Núm. Ext
                                    </label>
                                    <v-text-field variant="outlined"
                                        id="address_ext_number"
                                        v-model="form.address_ext_number"
                                        :error="!!form.errors.address_ext_number"
                                        class="w-full"
                                        placeholder="123"
                                    />
                                    <small v-if="form.errors.address_ext_number" class="text-red-500">
                                        {{ form.errors.address_ext_number }}
                                    </small>
                                </div>

                                <div class="col-span-3">
                                    <label for="address_neighborhood" class="block text-sm font-medium mb-2">
                                        Colonia
                                    </label>
                                    <v-text-field variant="outlined"
                                        id="address_neighborhood"
                                        v-model="form.address_neighborhood"
                                        :error="!!form.errors.address_neighborhood"
                                        class="w-full"
                                        placeholder="Centro"
                                    />
                                    <small v-if="form.errors.address_neighborhood" class="text-red-500">
                                        {{ form.errors.address_neighborhood }}
                                    </small>
                                </div>

                                <div class="col-span-3">
                                    <label for="address_postal_code" class="block text-sm font-medium mb-2">
                                        Código Postal
                                    </label>
                                    <v-text-field
                                        id="address_postal_code"
                                        v-model="form.address_postal_code"
                                        variant="outlined"
                                        :error="!!form.errors.address_postal_code"
                                        class="w-full"
                                        placeholder="31000"
                                        maxlength="5"
                                    />
                                    <small v-if="form.errors.address_postal_code" class="text-red-500">
                                        {{ form.errors.address_postal_code }}
                                    </small>
                                </div>
                            </div>

                            <!-- Fila 2: Estado -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="address_state_id" class="block text-sm font-medium mb-2" v-contexto:entidad>
                                        Estado
                                    </label>
                                    <v-autocomplete
                                        id="address_state_id"
                                        v-model="form.address_state_id"
                                        :items="states"
                                        item-title="name"
                                        item-value="id"
                                        :error="!!form.errors.address_state_id"
                                        variant="outlined"
                                        class="w-full"
                                        placeholder="Seleccionar estado"
                                    />
                                    <small v-if="form.errors.address_state_id" class="text-red-500">
                                        {{ form.errors.address_state_id }}
                                    </small>
                                </div>

                                <div>
                                    <label for="address_reference" class="block text-sm font-medium mb-2">
                                        Referencias
                                    </label>
                                    <v-text-field variant="outlined"
                                        id="address_reference"
                                        v-model="form.address_reference"
                                        :error="!!form.errors.address_reference"
                                        class="w-full"
                                        placeholder="Entre calle X y Y"
                                    />
                                    <small v-if="form.errors.address_reference" class="text-red-500">
                                        {{ form.errors.address_reference }}
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Sección E: Información Administrativa (Opcional) -->
                    <div>
                        <h2 class="text-lg font-bold text-surface-900 mb-4">
                            Información Administrativa <span class="text-sm font-normal text-muted-color">(Opcional)</span>
                        </h2>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <!-- Referido por -->
                            <div>
                                <label for="referred_by" class="block text-sm font-medium mb-2">
                                    Referido por
                                </label>
                                <v-text-field variant="outlined"
                                    id="referred_by"
                                    v-model="form.referred_by"
                                    :error="!!form.errors.referred_by"
                                    class="w-full"
                                    placeholder="Dr. Juan Pérez"
                                />
                                <small v-if="form.errors.referred_by" class="text-red-500">
                                    {{ form.errors.referred_by }}
                                </small>
                            </div>

                            <!-- Afiliación -->
                            <div>
                                <label for="affiliation" class="block text-sm font-medium mb-2">
                                    Afiliación
                                </label>
                                <v-text-field variant="outlined"
                                    id="affiliation"
                                    v-model="form.affiliation"
                                    :error="!!form.errors.affiliation"
                                    class="w-full"
                                    placeholder="IMSS, ISSSTE, Particular"
                                />
                                <small v-if="form.errors.affiliation" class="text-red-500">
                                    {{ form.errors.affiliation }}
                                </small>
                            </div>

                            <!-- Dependencia -->
                            <div>
                                <label for="dependency" class="block text-sm font-medium mb-2">
                                    Dependencia
                                </label>
                                <v-text-field variant="outlined"
                                    id="dependency"
                                    v-model="form.dependency"
                                    :error="!!form.errors.dependency"
                                    class="w-full"
                                    placeholder="Gobierno, Empresa, etc."
                                />
                                <small v-if="form.errors.dependency" class="text-red-500">
                                    {{ form.errors.dependency }}
                                </small>
                            </div>
                        </div>

                        <!-- Notas Médicas -->
                        <div class="mt-4">
                            <label for="medical_notes" class="block text-sm font-medium mb-2">
                                Notas Médicas Generales
                            </label>
                            <v-textarea
                                id="medical_notes"
                                v-model="form.medical_notes"
                                :error="!!form.errors.medical_notes"
                                variant="outlined"
                                class="w-full"
                                rows="3"
                                placeholder="Observaciones generales sobre el paciente..."
                            />
                            <small v-if="form.errors.medical_notes" class="text-red-500">
                                {{ form.errors.medical_notes }}
                            </small>
                        </div>
                    </div>

                    <!-- Botonera -->
                    <div class="flex justify-end gap-3 pt-6 border-t border-surface-200">
                        <v-btn type="button" variant="outlined" @click="cancel" :disabled="form.processing">Cancelar</v-btn>
                        <v-btn type="submit" variant="flat" color="primary" prepend-icon="mdi-content-save" :loading="form.processing || checkingDuplicates">Guardar Paciente</v-btn>
                    </div>
                </form>
            </ContentCard>
        </div>

        <!-- Aviso de posible duplicado -->
        <v-dialog v-model="duplicateDialog" max-width="560" persistent>
            <v-card rounded="xl">
                <v-card-item>
                    <template #prepend>
                        <v-icon icon="mdi-account-multiple-outline" color="warning" size="28" />
                    </template>
                    <v-card-title class="text-h6">Posible duplicado</v-card-title>
                    <v-card-subtitle>Ya existe un expediente con estos datos en tu organización.</v-card-subtitle>
                </v-card-item>
                <v-card-text>
                    <v-list v-if="duplicates.visibles.length" lines="two" bg-color="surface-container" rounded="lg" class="mb-3">
                        <v-list-item v-for="p in duplicates.visibles" :key="p.id" :title="p.nombre">
                            <v-list-item-subtitle>
                                Nacimiento: {{ p.fecha_nacimiento || 'sin dato' }} ·
                                Coincide por {{ p.coincide_por === 'curp' ? 'CURP' : 'nombre y fecha de nacimiento' }}
                            </v-list-item-subtitle>
                            <template #append>
                                <v-btn variant="tonal" color="primary" size="small" prepend-icon="mdi-folder-open-outline" @click="openExisting(p.id)">
                                    Abrir expediente
                                </v-btn>
                            </template>
                        </v-list-item>
                    </v-list>
                    <p v-if="duplicates.ocultos > 0" class="text-body-2 text-medium-emphasis">
                        {{ duplicates.ocultos === 1 ? 'Hay 1 expediente coincidente' : `Hay ${duplicates.ocultos} expedientes coincidentes` }}
                        de otro médico de la organización al que no tienes acceso. Si es el mismo paciente, pide que te lo compartan
                        en lugar de crear uno nuevo.
                    </p>
                </v-card-text>
                <v-card-actions class="px-6 pb-4">
                    <v-spacer />
                    <v-btn variant="text" @click="duplicateDialog = false">Revisar datos</v-btn>
                    <v-btn variant="flat" color="warning" @click="createAnyway">Crear de todos modos</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </LayoutV2>
</template>

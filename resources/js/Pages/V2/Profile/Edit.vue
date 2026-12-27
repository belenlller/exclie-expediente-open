<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { Head, useForm, usePage, router } from '@inertiajs/vue3'
import { ref, computed } from 'vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    mustVerifyEmail: { type: Boolean, default: false },
    status: { type: String, default: null },
    profileData: { type: Object, default: () => ({}) },
    patientData: { type: Object, default: null },
    states: { type: Array, default: () => [] },
})

const snackbar = useSnackbar()
const confirmDialog = useConfirmDialog()
const page = usePage()
const authUser = page.props.auth.user
// Merge: profileData tiene los campos completos desde el controlador
const user = { ...authUser, ...props.profileData }

const userRoles = computed(() => page.props.auth?.user?.roles || [])
const isPaciente = computed(() => userRoles.value.includes('Paciente'))

const activeTab = ref('personal')

// ── Logo state ──
const logoUrl = computed(() => page.props.logo_url)
const logoPreview = ref(null)
const logoFile = ref(null)
const uploadingLogo = ref(false)
const fileInput = ref(null)

function onLogoSelected(event) {
    const file = event.target.files[0]
    if (!file) return
    logoFile.value = file
    const reader = new FileReader()
    reader.onload = (e) => { logoPreview.value = e.target.result }
    reader.readAsDataURL(file)
}

function uploadLogo() {
    if (!logoFile.value) return
    uploadingLogo.value = true
    router.post(route('profile.logo.upload'), { logo: logoFile.value }, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            logoFile.value = null
            logoPreview.value = null
            snackbar.showSuccess(tr('Logo actualizado'))
        },
        onError: () => snackbar.showError(tr('Error al subir logo')),
        onFinish: () => { uploadingLogo.value = false },
    })
}

function removeLogo() {
    router.delete(route('profile.logo.delete'), {
        preserveScroll: true,
        onSuccess: () => {
            logoPreview.value = null
            logoFile.value = null
            snackbar.showSuccess(tr('Logo eliminado'))
        },
    })
}

// ── Tab 1: Personal Info ──
const titleOptions = ['Dr.', 'Dra.', 'Lic.', 'Mtro.', 'Mtra.', 'Psic.', 'Nutr.']

// ── Horario de consultorio ──
// Define el rango de horas que muestra la agenda (slotMinTime/slotMaxTime).
// Opciones cada 30 min, etiqueta en 12h para el médico, valor en 24h para el backend.
const officeHourOptions = Array.from({ length: 48 }, (_, i) => {
    const h = Math.floor(i / 2)
    const m = i % 2 === 0 ? '00' : '30'
    const h12 = h % 12 === 0 ? 12 : h % 12
    return {
        title: `${h12}:${m} ${h < 12 ? 'a.m.' : 'p.m.'}`,
        value: `${String(h).padStart(2, '0')}:${m}`,
    }
})

// La columna es TIME ('08:00:00'); el select trabaja con 'HH:MM'.
const toHourMinute = (value) => (value ? String(value).slice(0, 5) : null)

const profileForm = useForm({
    professional_title: user.professional_title || 'Dr.',
    name: user.name || '',
    email: user.email || '',
    first_name: user.first_name || '',
    last_name_paternal: user.last_name_paternal || '',
    last_name_maternal: user.last_name_maternal || '',
    professional_license: user.professional_license || '',
    specialty_license: user.specialty_license || '',
    specialty: user.specialty || '',
    ssa_registry: user.ssa_registry || '',
    university: user.university || '',
    institution: user.institution || '',
    office_hours_start: toHourMinute(user.office_hours_start),
    office_hours_end: toHourMinute(user.office_hours_end),
    professional_statement: user.professional_statement || '',
})

// ── Form Paciente (replica de Patients/Create.vue) ──
const sexOptions = [
    { label: tr('Masculino'), value: 'M' },
    { label: tr('Femenino'), value: 'F' },
]

const maritalStatusOptions = [
    { label: tr('Soltero/a'), value: 'Soltero/a' },
    { label: tr('Casado/a'), value: 'Casado/a' },
    { label: tr('Divorciado/a'), value: 'Divorciado/a' },
    { label: tr('Viudo/a'), value: 'Viudo/a' },
    { label: tr('Unión Libre'), value: 'Unión Libre' },
]

const bloodTypeOptions = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'].map(v => ({ label: v, value: v }))

const relationshipOptions = ['Padre','Madre','Esposo/a','Hijo/a','Hermano/a','Abuelo/a','Tío/a','Primo/a','Amigo/a','Otro']
    .map(v => ({ label: tr(v), value: v }))

const educationLevelOptions = ['Sin estudios','Primaria','Secundaria','Preparatoria','Técnico','Licenciatura','Maestría','Doctorado']
    .map(v => ({ label: tr(v), value: v }))

const pd = props.patientData || {}
const patientForm = useForm({
    first_name: pd.first_name || '',
    paternal_last_name: pd.paternal_last_name || '',
    maternal_last_name: pd.maternal_last_name || '',
    sex: pd.sex || 'F',
    birth_date: pd.birth_date || null,
    birth_place: pd.birth_place || '',
    birth_state_id: pd.birth_state_id || null,
    nationality: pd.nationality || 'Mexicana',

    curp: pd.curp || '',
    rfc: pd.rfc || '',
    nss: pd.nss || '',
    passport_number: pd.passport_number || '',

    email: pd.email || '',
    mobile_phone: pd.mobile_phone || '',
    home_phone: pd.home_phone || '',

    emergency_contact_name: pd.emergency_contact_name || '',
    emergency_phone: pd.emergency_phone || '',
    emergency_contact_relationship: pd.emergency_contact_relationship || null,

    marital_status: pd.marital_status || null,
    blood_type: pd.blood_type || null,
    occupation: pd.occupation || '',
    education_level: pd.education_level || null,
    religion: pd.religion || '',

    address_street: pd.address_street || '',
    address_ext_number: pd.address_ext_number || '',
    address_int_number: pd.address_int_number || '',
    address_neighborhood: pd.address_neighborhood || '',
    address_postal_code: pd.address_postal_code || '',
    address_state_id: pd.address_state_id || null,
    address_reference: pd.address_reference || '',

    referred_by: pd.referred_by || '',
    affiliation: pd.affiliation || '',
    dependency: pd.dependency || '',
})

function saveProfile() {
    if (isPaciente.value) {
        patientForm.patch(route('v2.profile.patient-update'), {
            preserveScroll: true,
            onSuccess: () => snackbar.showSuccess('Perfil actualizado'),
            onError: (errors) => {
                const firstError = Object.values(errors)[0]
                snackbar.showError(firstError || tr('Error al guardar'))
            },
        })
        return
    }

    profileForm.patch(route('v2.profile.update'), {
        preserveScroll: true,
        onSuccess: () => snackbar.showSuccess('Perfil actualizado'),
        onError: (errors) => {
            const firstError = Object.values(errors)[0]
            snackbar.showError(firstError || tr('Error al guardar'))
        },
    })
}

// ── Tab 2: Password ──
const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
})

function savePassword() {
    passwordForm.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset()
            snackbar.showSuccess(tr('Contrasena actualizada'))
        },
        onError: () => snackbar.showError(tr('Error al actualizar contrasena')),
    })
}

// ── Tab 3: Connected Accounts ──
// Identidad (entrar con Google) ≠ agenda (Google Calendar, solo personal clínico).
const isGoogleConnected = computed(() => !!user.google_linked)
const isCalendarConnected = computed(() => !!user.google_calendar_enabled)
const canConnectCalendar = computed(() => !!page.props.abilities?.accessClinical && !isPaciente.value)
const revokingGoogle = ref(false)

function revokeGoogle() {
    revokingGoogle.value = true
    router.post(route('auth.google.revoke'), {}, {
        preserveScroll: true,
        onSuccess: () => snackbar.showSuccess('Google desconectado'),
        onError: () => snackbar.showError(tr('Error al desconectar')),
        onFinish: () => { revokingGoogle.value = false },
    })
}

// ── Tab 4: Professional Info ──
const professionalForm = useForm({
    name: user.name,
    email: user.email,
    first_name: user.first_name || '',
    last_name_paternal: user.last_name_paternal || '',
    last_name_maternal: user.last_name_maternal || '',
    rfc: user.rfc || '',
    curp: user.curp || '',
    professional_license: user.professional_license || '',
    specialty_license: user.specialty_license || '',
    specialty: user.specialty || '',
    institution: user.institution || '',
    office_hours_start: toHourMinute(user.office_hours_start),
    office_hours_end: toHourMinute(user.office_hours_end),
    consultory_address: user.consultory_address || '',
    consultory_phone: user.consultory_phone || '',
    mobile_phone: user.mobile_phone || '',
    bank_name: user.bank_name || '',
    clabe: user.clabe || '',
})

function saveProfessional() {
    professionalForm.patch(route('v2.profile.update'), {
        preserveScroll: true,
        onSuccess: () => snackbar.showSuccess('Informacion profesional actualizada'),
        onError: (errors) => {
            const firstError = Object.values(errors)[0]
            snackbar.showError(firstError || tr('Error al guardar'))
        },
    })
}

// ── Tab 5: Delete Account ──
const deleteForm = useForm({ password: '' })

async function deleteAccount() {
    const ok = await confirmDialog.confirm({
        message: tr('Esta accion eliminara permanentemente tu cuenta. ¿Continuar?'),
    })
    if (!ok) return

    deleteForm.delete(route('v2.profile.destroy'), {
        preserveScroll: true,
        onError: () => snackbar.showError(tr('Error al eliminar cuenta')),
    })
}
</script>

<template>
    <Head title="Mi Perfil" />

    <LayoutV2 title="Mi Perfil">
        <div style="max-width: 900px; margin: 0 auto;">
            <v-tabs v-model="activeTab" color="primary" class="mb-6">
                <v-tab value="personal" prepend-icon="mdi-account" v-contexto:perfil>Personal</v-tab>
                <v-tab value="password" prepend-icon="mdi-lock">Contrasena</v-tab>
                <v-tab value="accounts" prepend-icon="mdi-link-variant">Cuentas</v-tab>
                <v-tab v-if="!isPaciente" value="professional" prepend-icon="mdi-briefcase">Profesional</v-tab>
                <v-tab v-if="!isPaciente" value="danger" prepend-icon="mdi-alert" color="error">Eliminar</v-tab>
            </v-tabs>

            <v-tabs-window v-model="activeTab">
                <!-- Tab 1: Personal Info -->
                <v-tabs-window-item value="personal">
                    <v-card rounded="xl" elevation="0" border class="pa-6">
                        <p class="text-h6 mb-1">{{ isPaciente ? 'Mi Informacion Personal' : 'Informacion del Perfil' }}</p>
                        <p class="text-body-2 text-medium-emphasis mb-6">
                            {{ isPaciente ? 'Actualiza tus datos personales y de contacto.' : 'Actualiza tu informacion personal y correo electronico.' }}
                        </p>

                        <!-- Foto / Logo -->
                        <div class="d-flex align-center ga-4 mb-6">
                            <v-avatar size="80" color="grey-lighten-3">
                                <v-img v-if="logoPreview || logoUrl" :src="logoPreview || logoUrl" />
                                <v-icon v-else size="40">mdi-account</v-icon>
                            </v-avatar>
                            <div>
                                <input ref="fileInput" type="file" accept="image/*" hidden @change="onLogoSelected" />
                                <v-btn size="small" variant="tonal" @click="fileInput?.click()">{{ isPaciente ? 'Cambiar Foto' : 'Cambiar logo' }}</v-btn>
                                <v-btn v-if="logoFile" size="small" variant="flat" color="primary" class="ml-2" :loading="uploadingLogo" @click="uploadLogo">Subir</v-btn>
                                <v-btn v-if="logoUrl && !logoFile" size="small" variant="text" color="error" class="ml-2" @click="removeLogo">Eliminar</v-btn>
                            </div>
                        </div>

                        <!-- Form Paciente -->
                        <div v-if="isPaciente">
                            <p class="text-overline mb-2">DATOS PERSONALES</p>
                            <v-row dense class="mb-4">
                                <v-col cols="12" sm="4">
                                    <v-text-field v-model="patientForm.first_name" label="Nombre(s)" variant="outlined" density="compact" :error-messages="patientForm.errors.first_name" />
                                </v-col>
                                <v-col cols="12" sm="4">
                                    <v-text-field v-model="patientForm.paternal_last_name" label="Apellido Paterno" variant="outlined" density="compact" :error-messages="patientForm.errors.paternal_last_name" />
                                </v-col>
                                <v-col cols="12" sm="4">
                                    <v-text-field v-model="patientForm.maternal_last_name" label="Apellido Materno" variant="outlined" density="compact" :error-messages="patientForm.errors.maternal_last_name" />
                                </v-col>
                                <v-col cols="12" sm="4">
                                    <v-radio-group v-model="patientForm.sex" inline hide-details :error="!!patientForm.errors.sex" label="Sexo">
                                        <v-radio label="Masculino" value="M" />
                                        <v-radio label="Femenino" value="F" />
                                    </v-radio-group>
                                </v-col>
                                <v-col cols="12" sm="4">
                                    <v-text-field v-model="patientForm.birth_date" label="Fecha de Nacimiento" type="date" variant="outlined" density="compact" :error-messages="patientForm.errors.birth_date" />
                                </v-col>
                                <v-col cols="12" sm="4">
                                    <v-autocomplete v-model="patientForm.birth_state_id" :items="states" item-title="name" item-value="id" label="Estado de Nacimiento" variant="outlined" density="compact" :error-messages="patientForm.errors.birth_state_id" />
                                </v-col>
                            </v-row>

                            <p class="text-overline mb-2">IDENTIFICACION</p>
                            <v-row dense class="mb-4">
                                <v-col cols="12" sm="6">
                                    <v-text-field v-model="patientForm.curp" label="CURP" variant="outlined" density="compact" maxlength="18" class="text-uppercase" :error-messages="patientForm.errors.curp" />
                                </v-col>
                                <v-col cols="12" sm="3">
                                    <v-select v-model="patientForm.blood_type" :items="bloodTypeOptions" item-title="label" item-value="value" label="Tipo de Sangre" variant="outlined" density="compact" />
                                </v-col>
                                <v-col cols="12" sm="3">
                                    <v-select v-model="patientForm.marital_status" :items="maritalStatusOptions" item-title="label" item-value="value" label="Estado Civil" variant="outlined" density="compact" />
                                </v-col>
                                <v-col cols="12" sm="6">
                                    <v-text-field v-model="patientForm.occupation" label="Ocupacion" variant="outlined" density="compact" />
                                </v-col>
                                <v-col cols="12" sm="6">
                                    <v-text-field v-model="patientForm.dependency" label="Dependencia" variant="outlined" density="compact" />
                                </v-col>
                            </v-row>

                            <p class="text-overline mb-2">DIRECCION</p>
                            <v-row dense class="mb-4">
                                <v-col cols="12" sm="5">
                                    <v-text-field v-model="patientForm.address_street" label="Calle" variant="outlined" density="compact" />
                                </v-col>
                                <v-col cols="6" sm="2">
                                    <v-text-field v-model="patientForm.address_ext_number" label="Num. Ext." variant="outlined" density="compact" />
                                </v-col>
                                <v-col cols="6" sm="2">
                                    <v-text-field v-model="patientForm.address_int_number" label="Num. Int." variant="outlined" density="compact" />
                                </v-col>
                                <v-col cols="12" sm="3">
                                    <v-text-field v-model="patientForm.address_postal_code" label="Codigo Postal" variant="outlined" density="compact" maxlength="5" :error-messages="patientForm.errors.address_postal_code" />
                                </v-col>
                                <v-col cols="12" sm="6">
                                    <v-text-field v-model="patientForm.address_neighborhood" label="Colonia" variant="outlined" density="compact" />
                                </v-col>
                                <v-col cols="12" sm="6">
                                    <v-autocomplete v-model="patientForm.address_state_id" :items="states" item-title="name" item-value="id" label="Estado" variant="outlined" density="compact" v-contexto:entidad />
                                </v-col>
                            </v-row>

                            <p class="text-overline mb-2">CONTACTO</p>
                            <v-row dense class="mb-4">
                                <v-col cols="12" sm="6">
                                    <v-text-field v-model="patientForm.email" label="Email" type="email" variant="outlined" density="compact" :error-messages="patientForm.errors.email" />
                                </v-col>
                                <v-col cols="12" sm="3">
                                    <v-text-field v-model="patientForm.mobile_phone" label="Telefono Movil" variant="outlined" density="compact" />
                                </v-col>
                                <v-col cols="12" sm="3">
                                    <v-text-field v-model="patientForm.home_phone" label="Telefono Casa" variant="outlined" density="compact" />
                                </v-col>
                                <v-col cols="12">
                                    <v-text-field v-model="patientForm.referred_by" label="Referido por" variant="outlined" density="compact" />
                                </v-col>
                            </v-row>
                        </div>

                        <!-- Form Médico (original) -->
                        <v-row v-else dense>
                            <v-col cols="12" sm="2">
                                <v-select v-model="profileForm.professional_title" label="Titulo" :items="titleOptions" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="5">
                                <v-text-field v-model="profileForm.name" label="Nombre de usuario" variant="outlined" density="compact" :error-messages="profileForm.errors.name" />
                            </v-col>
                            <v-col cols="12" sm="5">
                                <v-text-field v-model="profileForm.email" label="Email" type="email" variant="outlined" density="compact" :error-messages="profileForm.errors.email" />
                            </v-col>
                            <v-col cols="12" sm="4">
                                <v-text-field v-model="profileForm.first_name" label="Nombre(s)" variant="outlined" density="compact" :error-messages="profileForm.errors.first_name" />
                            </v-col>
                            <v-col cols="12" sm="4">
                                <v-text-field v-model="profileForm.last_name_paternal" label="Apellido Paterno" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="4">
                                <v-text-field v-model="profileForm.last_name_maternal" label="Apellido Materno" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-text-field v-model="profileForm.professional_license" label="Cedula Profesional" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-text-field v-model="profileForm.specialty_license" label="Cedula de Especialidad" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-text-field v-model="profileForm.specialty" label="Especialidad" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-text-field v-model="profileForm.ssa_registry" label="Registro SSA" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-text-field v-model="profileForm.university" label="Universidad" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-text-field v-model="profileForm.institution" label="Institucion" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-select
                                    v-model="profileForm.office_hours_start"
                                    :items="officeHourOptions"
                                    label="Horario de consultorio — Abre"
                                    variant="outlined"
                                    density="compact"
                                    clearable
                                    prepend-inner-icon="mdi-clock-start"
                                    :error-messages="profileForm.errors.office_hours_start"
                                    hint="Define el rango de horas que muestra tu agenda"
                                    persistent-hint
                                />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-select
                                    v-model="profileForm.office_hours_end"
                                    :items="officeHourOptions"
                                    label="Horario de consultorio — Cierra"
                                    variant="outlined"
                                    density="compact"
                                    clearable
                                    prepend-inner-icon="mdi-clock-end"
                                    :error-messages="profileForm.errors.office_hours_end"
                                    :hint="`Si lo dejas vacio se usa el rango por defecto (7:00 a.m. - 9:00 p.m.)`"
                                    persistent-hint
                                />
                            </v-col>
                            <v-col cols="12">
                                <v-textarea v-model="profileForm.professional_statement" label="Declaracion profesional" variant="outlined" density="compact" rows="3" />
                            </v-col>
                        </v-row>

                        <v-alert v-if="mustVerifyEmail && !user.email_verified_at" type="warning" variant="tonal" density="compact" class="mb-4">
                            Tu email no esta verificado.
                            <Link :href="route('verification.send')" method="post" as="button" class="text-decoration-underline font-weight-medium">
                                Reenviar verificacion
                            </Link>
                        </v-alert>

                        <v-alert v-if="status === 'verification-link-sent'" type="success" variant="tonal" density="compact" class="mb-4">
                            Se envio un enlace de verificacion a tu email.
                        </v-alert>

                        <div class="d-flex justify-end">
                            <v-btn color="primary" variant="flat" :loading="isPaciente ? patientForm.processing : profileForm.processing" @click="saveProfile">Guardar</v-btn>
                        </div>
                    </v-card>
                </v-tabs-window-item>

                <!-- Tab 2: Password -->
                <v-tabs-window-item value="password">
                    <v-card rounded="xl" elevation="0" border class="pa-6">
                        <p class="text-h6 mb-1">Actualizar Contrasena</p>
                        <p class="text-body-2 text-medium-emphasis mb-6">
                            Usa una contrasena larga y aleatoria para mantener tu cuenta segura.
                        </p>

                        <v-text-field v-model="passwordForm.current_password" label="Contrasena Actual" type="password" variant="outlined" density="compact" class="mb-3" :error-messages="passwordForm.errors.current_password" />
                        <v-text-field v-model="passwordForm.password" label="Nueva Contrasena" type="password" variant="outlined" density="compact" class="mb-3" :error-messages="passwordForm.errors.password" />
                        <v-text-field v-model="passwordForm.password_confirmation" label="Confirmar Contrasena" type="password" variant="outlined" density="compact" class="mb-3" />

                        <div class="d-flex justify-end">
                            <v-btn color="primary" variant="flat" :loading="passwordForm.processing" @click="savePassword">Actualizar Contrasena</v-btn>
                        </div>
                    </v-card>
                </v-tabs-window-item>

                <!-- Tab 3: Connected Accounts -->
                <v-tabs-window-item value="accounts">
                    <v-card rounded="xl" elevation="0" border class="pa-6">
                        <p class="text-h6 mb-1">Cuentas Conectadas</p>
                        <p class="text-body-2 text-medium-emphasis mb-6">
                            Gestiona integraciones con servicios externos.
                        </p>

                        <v-card variant="outlined" rounded="lg" class="pa-4">
                            <div class="d-flex align-center justify-space-between">
                                <div class="d-flex align-center ga-3">
                                    <v-avatar size="48" color="white" class="border">
                                        <svg width="24" height="24" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                                            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                                            <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                                            <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                                        </svg>
                                    </v-avatar>
                                    <div>
                                        <p class="text-subtitle-1 font-weight-medium">Google</p>
                                        <div class="d-flex flex-wrap ga-1 mt-1">
                                            <v-chip v-if="isGoogleConnected" color="success" size="x-small" variant="flat">Inicio de sesión con Google</v-chip>
                                            <v-chip v-else color="grey" size="x-small" variant="flat">No vinculado</v-chip>
                                            <v-chip v-if="canConnectCalendar && isCalendarConnected" color="success" size="x-small" variant="flat">Google Calendar conectado</v-chip>
                                        </div>
                                        <p v-if="isGoogleConnected" class="text-caption text-medium-emphasis mt-1">{{ user.google_email || user.email }}</p>
                                        <p v-if="canConnectCalendar && !isCalendarConnected" class="text-caption text-medium-emphasis mt-1">
                                            Conecta tu agenda para crear citas y videollamadas en Google Calendar.
                                        </p>
                                    </div>
                                </div>
                                <div class="d-flex flex-column ga-2">
                                    <v-btn v-if="canConnectCalendar && !isCalendarConnected" variant="outlined" size="small" class="text-none" :href="route('auth.google.connect')">Conectar Google Calendar</v-btn>
                                    <v-btn v-if="isGoogleConnected || isCalendarConnected" variant="tonal" color="error" size="small" class="text-none" :loading="revokingGoogle" @click="revokeGoogle">Desconectar</v-btn>
                                </div>
                            </div>
                        </v-card>
                    </v-card>
                </v-tabs-window-item>

                <!-- Tab 4: Professional Info -->
                <v-tabs-window-item value="professional">
                    <v-card rounded="xl" elevation="0" border class="pa-6">
                        <p class="text-h6 mb-1">Informacion Profesional y Facturacion</p>
                        <p class="text-body-2 text-medium-emphasis mb-6">
                            Datos profesionales para formatos de aseguradoras y documentos oficiales.
                        </p>

                        <p class="text-overline mb-2">IDENTIFICACION</p>
                        <v-row dense class="mb-4">
                            <v-col cols="12" sm="4">
                                <v-text-field v-model="professionalForm.first_name" label="Nombre(s)" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="4">
                                <v-text-field v-model="professionalForm.last_name_paternal" label="Apellido Paterno" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="4">
                                <v-text-field v-model="professionalForm.last_name_maternal" label="Apellido Materno" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="4">
                                <v-text-field v-model="professionalForm.rfc" label="RFC" variant="outlined" density="compact" maxlength="13" />
                            </v-col>
                            <v-col cols="12" sm="4">
                                <v-text-field :model-value="professionalForm.curp" label="CURP" variant="outlined" density="compact" maxlength="18"
                                    hint="Se usa como CURP del prestador en el reporte SINBA" :error-messages="professionalForm.errors.curp"
                                    @update:model-value="v => professionalForm.curp = (v || '').toUpperCase()" />
                            </v-col>
                            <v-col cols="12" sm="4">
                                <v-text-field v-model="professionalForm.professional_license" label="Cedula Profesional" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="4">
                                <v-text-field v-model="professionalForm.specialty_license" label="Cedula Especialidad" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-text-field v-model="professionalForm.specialty" label="Especialidad" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-text-field v-model="professionalForm.institution" label="Institucion" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-select
                                    v-model="professionalForm.office_hours_start"
                                    :items="officeHourOptions"
                                    label="Horario de consultorio — Abre"
                                    variant="outlined"
                                    density="compact"
                                    clearable
                                    prepend-inner-icon="mdi-clock-start"
                                    :error-messages="professionalForm.errors.office_hours_start"
                                    hint="Define el rango de horas que muestra tu agenda"
                                    persistent-hint
                                />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-select
                                    v-model="professionalForm.office_hours_end"
                                    :items="officeHourOptions"
                                    label="Horario de consultorio — Cierra"
                                    variant="outlined"
                                    density="compact"
                                    clearable
                                    prepend-inner-icon="mdi-clock-end"
                                    :error-messages="professionalForm.errors.office_hours_end"
                                    hint="Si lo dejas vacio se usa el rango por defecto (7:00 a.m. - 9:00 p.m.)"
                                    persistent-hint
                                />
                            </v-col>
                        </v-row>

                        <p class="text-overline mb-2">CONTACTO</p>
                        <v-row dense class="mb-4">
                            <v-col cols="12">
                                <v-text-field v-model="professionalForm.consultory_address" label="Direccion del Consultorio" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-text-field v-model="professionalForm.consultory_phone" label="Telefono Consultorio" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-text-field v-model="professionalForm.mobile_phone" label="Telefono Movil" variant="outlined" density="compact" />
                            </v-col>
                        </v-row>

                        <p class="text-overline mb-2">DATOS BANCARIOS</p>
                        <v-row dense class="mb-4">
                            <v-col cols="12" sm="6">
                                <v-text-field v-model="professionalForm.bank_name" label="Banco" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-text-field v-model="professionalForm.clabe" label="CLABE Interbancaria" variant="outlined" density="compact" maxlength="18" />
                            </v-col>
                        </v-row>

                        <div class="d-flex justify-end">
                            <v-btn color="primary" variant="flat" :loading="professionalForm.processing" @click="saveProfessional">Guardar</v-btn>
                        </div>
                    </v-card>
                </v-tabs-window-item>

                <!-- Tab 5: Delete Account -->
                <v-tabs-window-item value="danger">
                    <v-card rounded="xl" elevation="0" border class="pa-6">
                        <p class="text-h6 mb-1 text-error">Eliminar Cuenta</p>
                        <p class="text-body-2 text-medium-emphasis mb-6">
                            Una vez eliminada tu cuenta, todos los recursos y datos seran borrados permanentemente.
                        </p>

                        <v-text-field v-model="deleteForm.password" label="Confirma tu contrasena" type="password" variant="outlined" density="compact" class="mb-4" :error-messages="deleteForm.errors.password" />

                        <v-btn color="error" variant="flat" :loading="deleteForm.processing" @click="deleteAccount">
                            Eliminar Cuenta
                        </v-btn>
                    </v-card>
                </v-tabs-window-item>
            </v-tabs-window>
        </div>
    </LayoutV2>
</template>

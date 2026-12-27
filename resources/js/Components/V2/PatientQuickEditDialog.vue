<script setup>
import { ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useSnackbar } from '@/composables/useSnackbar';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

// Editar foto, nombre y contacto de la paciente sin salir de la consulta o del expediente
// (comentario de una médica usuaria, 2026-10-20: "tengo que salirme del expediente para cambiar el teléfono").
// Usa la misma ruta que el editor de la lista de pacientes; solo manda estos campos.
const props = defineProps({
    modelValue: { type: Boolean, default: false },
    patient: { type: Object, required: true },
});
const emit = defineEmits(['update:modelValue', 'saved']);

const snackbar = useSnackbar();
const photoPreview = ref(null);
const photoInput = ref(null);

const form = useForm({
    profile_photo: null,
    first_name: '',
    paternal_last_name: '',
    maternal_last_name: '',
    sex: 'F',
    mobile_phone: '',
    home_phone: '',
    email: '',
    occupation: '',
    referred_by: '',
});

// Campos opcionales: solo viajan si cambiaron, para no vaciar un dato que la pantalla no traía cargado.
const OPTIONAL = ['maternal_last_name', 'mobile_phone', 'home_phone', 'email', 'occupation', 'referred_by'];
const original = {};

watch(() => props.modelValue, (open) => {
    if (!open) return;
    form.clearErrors();
    form.profile_photo = null;
    form.first_name = props.patient.first_name || '';
    form.paternal_last_name = props.patient.paternal_last_name || '';
    form.sex = props.patient.sex || 'F';
    OPTIONAL.forEach((k) => { form[k] = props.patient[k] || ''; original[k] = form[k]; });
    photoPreview.value = null;
}, { immediate: true });

function pickPhoto(event) {
    const file = event.target.files?.[0];
    if (!file) return;
    form.profile_photo = file;
    const reader = new FileReader();
    reader.onload = (e) => { photoPreview.value = e.target.result; };
    reader.readAsDataURL(file);
}

function close() {
    emit('update:modelValue', false);
}

function submit() {
    form.transform((data) => {
        const payload = { ...data, _method: 'PUT' };
        if (!payload.profile_photo) delete payload.profile_photo;
        OPTIONAL.forEach((k) => { if (payload[k] === original[k]) delete payload[k]; });
        return payload;
    }).post(route('v2.patients.update', props.patient.id), {
        forceFormData: true,
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            snackbar.show(tr('Datos de la paciente actualizados'), 'success');
            emit('saved');
            close();
        },
        onError: (errors) => snackbar.show(String(Object.values(errors)[0] || tr('No se pudo guardar')), 'error'),
    });
}
</script>

<template>
    <v-dialog :model-value="modelValue" max-width="560" persistent @update:model-value="emit('update:modelValue', $event)">
        <v-card rounded="xl">
            <v-card-title class="d-flex align-center pa-4">
                <span class="text-h6">Editar datos de la paciente</span>
                <v-spacer />
                <v-btn icon="mdi-close" variant="text" aria-label="Cerrar" @click="close" />
            </v-card-title>
            <v-divider />
            <v-card-text class="pa-4">
                <div class="d-flex align-center ga-4 mb-4">
                    <v-avatar size="72" color="surface-variant">
                        <v-img v-if="photoPreview || patient.profile_photo_path" :src="photoPreview || `/storage/${patient.profile_photo_path}`" cover />
                        <v-icon v-else icon="mdi-account" size="36" />
                    </v-avatar>
                    <div>
                        <v-btn variant="tonal" size="small" prepend-icon="mdi-camera" @click="photoInput?.click()">Cambiar foto</v-btn>
                        <input ref="photoInput" type="file" accept="image/*" class="d-none" @change="pickPhoto">
                        <div v-if="form.errors.profile_photo" class="text-caption text-error mt-1">{{ form.errors.profile_photo }}</div>
                    </div>
                </div>
                <v-row dense>
                    <v-col cols="12" sm="8">
                        <v-text-field v-model="form.first_name" label="Nombre(s)" variant="outlined" density="compact" :error-messages="form.errors.first_name" />
                    </v-col>
                    <v-col cols="12" sm="4">
                        <v-select v-model="form.sex" :items="[{ title: tr('Femenino'), value: 'F' }, { title: tr('Masculino'), value: 'M' }]" label="Sexo" variant="outlined" density="compact" :error-messages="form.errors.sex" />
                    </v-col>
                    <v-col cols="12" sm="6">
                        <v-text-field v-model="form.paternal_last_name" label="Apellido paterno" variant="outlined" density="compact" :error-messages="form.errors.paternal_last_name" />
                    </v-col>
                    <v-col cols="12" sm="6">
                        <v-text-field v-model="form.maternal_last_name" label="Apellido materno" variant="outlined" density="compact" :error-messages="form.errors.maternal_last_name" />
                    </v-col>
                    <v-col cols="12" sm="6">
                        <v-text-field v-model="form.mobile_phone" label="Celular" variant="outlined" density="compact" inputmode="tel" placeholder="10 dígitos" prepend-inner-icon="mdi-cellphone" :error-messages="form.errors.mobile_phone" />
                    </v-col>
                    <v-col cols="12" sm="6">
                        <v-text-field v-model="form.home_phone" label="Teléfono de casa" variant="outlined" density="compact" inputmode="tel" prepend-inner-icon="mdi-phone" :error-messages="form.errors.home_phone" />
                    </v-col>
                    <v-col cols="12">
                        <v-text-field v-model="form.email" label="Correo" type="email" variant="outlined" density="compact" prepend-inner-icon="mdi-email-outline" :error-messages="form.errors.email" />
                    </v-col>
                    <v-col cols="12" sm="6">
                        <v-text-field v-model="form.occupation" label="Ocupación" variant="outlined" density="compact" maxlength="100" prepend-inner-icon="mdi-briefcase-outline" :error-messages="form.errors.occupation" />
                    </v-col>
                    <v-col cols="12" sm="6">
                        <v-text-field v-model="form.referred_by" label="¿Quién la recomendó?" variant="outlined" density="compact" maxlength="100" prepend-inner-icon="mdi-account-heart-outline" :error-messages="form.errors.referred_by" />
                    </v-col>
                </v-row>
                <p class="text-caption text-medium-emphasis mb-0">Domicilio, CURP y demás datos: Pacientes → lápiz.</p>
            </v-card-text>
            <v-card-actions class="pa-4 pt-0">
                <v-spacer />
                <v-btn variant="text" @click="close">Cancelar</v-btn>
                <v-btn color="primary" variant="flat" :loading="form.processing" @click="submit">Guardar</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<script setup>
import { ref } from 'vue';
import { useBlockModel } from './useBlockModel.js';
import SignatureCanvas from './SignatureCanvas.vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['update:modelValue']);

const { get, set } = useBlockModel(props, emit);

const items = [
    {
        key: 'aviso_privacidad',
        label: tr('Aviso de privacidad'),
        optional: false,
    },
    {
        key: 'consentimiento_atencion',
        label: tr('Consentimiento de atención médica'),
        optional: false,
    },
    {
        key: 'consentimiento_farmacoterapia',
        label: tr('Consentimiento para farmacoterapia antiobesidad'),
        optional: true,
    },
    {
        key: 'consentimiento_cirugia',
        label: tr('Consentimiento para cirugía bariátrica/metabólica'),
        optional: true,
    },
    {
        key: 'consentimiento_estudios',
        label: tr('Consentimiento para estudios (laboratorio, imagen, sueño)'),
        optional: true,
    },
];

const defaultShape = () => ({
    accepted: false,
    accepted_at: null,
    signature_data: null,
    signed_at: null,
});

function getItem(key) {
    return { ...defaultShape(), ...(get(key, {}) || {}) };
}

function updateItem(key, patch) {
    const current = getItem(key);
    set(key, { ...current, ...patch });
}

function onAcceptedChange(key, value) {
    updateItem(key, {
        accepted: !!value,
        accepted_at: value ? new Date().toISOString() : null,
    });
}

function onSignatureChange(key, value) {
    updateItem(key, {
        signature_data: value,
        signed_at: value ? new Date().toISOString() : null,
    });
}

function clearSignature(key) {
    updateItem(key, { signature_data: null, signed_at: null });
}

const snackbar = ref(false);

function handleGeneratePdf() {
    snackbar.value = true;
}
</script>

<template>
    <div>
        <v-alert
            type="info"
            variant="tonal"
            density="compact"
            class="mb-4"
        >
            Los consentimientos firmados se almacenan en el expediente digital. Para generar PDF imprimible, use el botón al final de esta sección.
        </v-alert>

        <div
            v-for="item in items"
            :key="item.key"
            class="mb-6"
        >
            <v-checkbox
                :model-value="getItem(item.key).accepted"
                :label="item.optional ? `${item.label} (si aplica)` : item.label"
                density="compact"
                hide-details
                @update:model-value="onAcceptedChange(item.key, $event)"
            />

            <div v-if="getItem(item.key).accepted" class="ml-8 mt-2">
                <div v-if="getItem(item.key).signature_data" class="mb-2">
                    <div class="text-caption text-medium-emphasis mb-1">
                        Firma registrada
                    </div>
                    <v-img
                        :src="getItem(item.key).signature_data"
                        height="60"
                        contain
                        class="mb-2"
                        style="max-width: 400px; border: 1px solid #ccc; border-radius: 4px;"
                    />
                    <v-btn
                        variant="text"
                        size="small"
                        color="warning"
                        @click="clearSignature(item.key)"
                    >
                        Limpiar / Re-firmar
                    </v-btn>
                </div>
                <div v-else>
                    <div class="text-caption text-medium-emphasis mb-1">
                        Firma del paciente
                    </div>
                    <SignatureCanvas
                        :model-value="getItem(item.key).signature_data"
                        @update:model-value="onSignatureChange(item.key, $event)"
                    />
                </div>
            </div>
        </div>

        <div class="mt-6">
            <v-btn
                color="primary"
                variant="tonal"
                @click="handleGeneratePdf"
            >
                Generar PDF de Consentimientos
            </v-btn>
        </div>

        <v-snackbar v-model="snackbar" :timeout="3000">
            Función disponible próximamente
        </v-snackbar>
    </div>
</template>

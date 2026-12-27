<script setup>
import { ref, computed } from 'vue';
import axios from 'axios';
import { useSnackbar } from '@/composables/useSnackbar';
import { curpPorConfirmar } from '@/Utils/curp';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: String, default: '' },
    label: { type: String, default: 'CURP' },
    patientId: { type: [Number, String, null], default: null },
    userId: { type: [Number, String, null], default: null },
    verifiedAt: { type: [String, null], default: null },
    errorMessage: { type: String, default: '' },
    currentData: { type: Object, default: () => ({}) }, // { first_name, paternal_last_name, ... }
    autoApply: { type: Boolean, default: false }, // Si true, auto-aplica al form sin diff modal
});

const emit = defineEmits(['update:modelValue', 'verified', 'apply-renapo']);

const snackbar = useSnackbar();

const validating = ref(false);
const lastResult = ref(null); // { status, message, citizen, diff }
const showDiffDialog = ref(false);
const applying = ref(false);

// Borrador de la pantalla de alta (16 posiciones y «00»): se guarda y queda por confirmar; RENAPO no lo valida.
const porConfirmar = computed(() => !props.verifiedAt && curpPorConfirmar(props.modelValue));

const isVerified = computed(() =>
    Boolean(props.verifiedAt) || lastResult.value?.status === 'valid',
);

const statusColor = computed(() => {
    if (isVerified.value) return 'success';
    if (lastResult.value?.status === 'invalid') return 'error';
    if (lastResult.value?.status === 'error') return 'warning';
    return undefined;
});

const statusIcon = computed(() => {
    if (isVerified.value) return 'mdi-check-circle';
    if (lastResult.value?.status === 'invalid') return 'mdi-close-circle';
    if (lastResult.value?.status === 'error') return 'mdi-alert-circle';
    return null;
});

async function onValidate() {
    const curp = (props.modelValue || '').toUpperCase().trim();
    if (curp.length !== 18) {
        snackbar.error(tr('La CURP debe tener 18 caracteres'));
        return;
    }

    validating.value = true;
    try {
        const { data } = await axios.post(route('v2.identity.validate-curp'), {
            curp,
            patient_id: props.patientId || null,
            user_id: props.userId || null,
        });
        lastResult.value = data;

        if (data.status === 'valid') {
            if (data.cached) {
                snackbar.success(tr('CURP ya estaba verificada'));
                emit('verified', { curp, citizen: null });
                return;
            }
            emit('verified', { curp, citizen: data.citizen });

            if (props.autoApply) {
                applyRenapo();
                return;
            }

            const hasDiff = data.diff && Object.keys(data.diff).length > 0;
            const hasCurrent = Object.keys(props.currentData).length > 0;

            if (hasDiff || !hasCurrent) {
                showDiffDialog.value = true;
            } else {
                snackbar.success(tr('CURP validada. Datos coinciden con RENAPO'));
            }
        } else if (data.status === 'invalid') {
            snackbar.error(data.message || tr('CURP no válida en RENAPO'));
        } else {
            snackbar.warning(data.message || tr('No se pudo validar — puedes continuar'));
        }
    } catch (e) {
        lastResult.value = { status: 'error', message: tr('Error de conexión') };
        snackbar.warning(tr('No se pudo validar — puedes continuar'));
    } finally {
        validating.value = false;
    }
}

const diffEntries = computed(() => {
    const citizen = lastResult.value?.citizen;
    if (!citizen) return [];

    const fieldLabels = {
        first_name: tr('Nombres'),
        paternal_last_name: tr('Apellido paterno'),
        maternal_last_name: tr('Apellido materno'),
        sex: tr('Sexo'),
        birth_date: tr('Fecha de nacimiento'),
        nationality: tr('Nacionalidad'),
    };

    const entries = [];
    for (const key of Object.keys(fieldLabels)) {
        const current = props.currentData[key] ?? null;
        const renapo = citizen[key] ?? null;
        if (!renapo) continue;
        const different = String(current ?? '').trim().toLowerCase() !== String(renapo).trim().toLowerCase();
        entries.push({
            key,
            label: fieldLabels[key],
            current,
            renapo,
            different,
        });
    }
    return entries;
});

async function applyRenapo() {
    const citizen = lastResult.value?.citizen;
    if (!citizen) return;

    applying.value = true;
    try {
        // Solo persistir en BD si hay id de entidad existente
        if (props.patientId || props.userId) {
            await axios.post(route('v2.identity.apply-renapo'), {
                patient_id: props.patientId || null,
                user_id: props.userId || null,
                curp: (props.modelValue || '').toUpperCase().trim(),
                fields: citizen,
            });
        }

        emit('apply-renapo', citizen);
        showDiffDialog.value = false;
        snackbar.success(tr('Datos actualizados con información de RENAPO'));
    } catch (e) {
        snackbar.error(tr('No se pudo aplicar los datos'));
    } finally {
        applying.value = false;
    }
}

function onInput(v) {
    emit('update:modelValue', (v || '').toUpperCase());
    if (lastResult.value && lastResult.value.status === 'valid') {
        // Si el usuario edita la CURP después de validar, resetear estado
        lastResult.value = null;
    }
}

// Permite disparar la validación desde el padre (ej. tras capturar INE)
defineExpose({ validate: onValidate });
</script>

<template>
    <div>
        <v-text-field
            :model-value="modelValue"
            :label="label"
            variant="outlined"
            density="comfortable"
            placeholder="PEGJ900115HDFRRN09"
            maxlength="18"
            class="curp-input"
            :color="statusColor"
            :error="!!errorMessage || lastResult?.status === 'invalid'"
            :error-messages="errorMessage"
            :hint="isVerified ? 'CURP verificada ante RENAPO' : (porConfirmar ? 'Por confirmar: los dos últimos caracteres (homoclave y dígito verificador) son provisionales. Se guarda así y se completa después.' : undefined)"
            :persistent-hint="isVerified || porConfirmar"
            @update:model-value="onInput"
        >
            <template #append-inner>
                <v-icon v-if="statusIcon" :color="statusColor" size="small">
                    {{ statusIcon }}
                </v-icon>
            </template>
            <template #append>
                <v-btn
                    :color="isVerified ? 'success' : 'primary'"
                    :variant="isVerified ? 'tonal' : 'flat'"
                    size="small"
                    :loading="validating"
                    :disabled="(modelValue || '').length !== 18 || porConfirmar"
                    @click="onValidate"
                >
                    <v-icon start size="small">
                        {{ isVerified ? 'mdi-check-decagram' : 'mdi-shield-check' }}
                    </v-icon>
                    {{ isVerified ? 'Verificada' : 'Validar RENAPO' }}
                </v-btn>
            </template>
        </v-text-field>

        <!-- Feedback visible del resultado de la última validación -->
        <v-alert
            v-if="lastResult && lastResult.status === 'valid' && !showDiffDialog"
            type="success"
            variant="tonal"
            density="compact"
            class="mt-2"
            icon="mdi-check-decagram"
        >
            <div class="text-body-2 font-weight-medium">CURP verificada ante RENAPO</div>
            <div v-if="lastResult.citizen" class="text-caption mt-1">
                {{ lastResult.citizen.first_name }} {{ lastResult.citizen.paternal_last_name }} {{ lastResult.citizen.maternal_last_name }}
                · {{ lastResult.citizen.birth_date }} · {{ lastResult.citizen.birth_state }}
            </div>
        </v-alert>

        <v-alert
            v-if="lastResult && lastResult.status === 'invalid'"
            type="error"
            variant="tonal"
            density="compact"
            class="mt-2"
            icon="mdi-close-circle"
        >
            <div class="text-body-2 font-weight-medium">CURP no encontrada en RENAPO</div>
            <div class="text-caption mt-1">
                {{ lastResult.message || 'Verifica que la CURP esté escrita correctamente (18 caracteres, tal como aparece en el INE).' }}
            </div>
        </v-alert>

        <v-alert
            v-if="lastResult && lastResult.status === 'error'"
            type="warning"
            variant="tonal"
            density="compact"
            class="mt-2"
            icon="mdi-alert-circle"
        >
            <div class="text-body-2 font-weight-medium">No se pudo validar</div>
            <div class="text-caption mt-1">{{ lastResult.message }}. Puedes continuar sin verificar.</div>
        </v-alert>

        <!-- Modal de diff -->
        <v-dialog v-model="showDiffDialog" max-width="600">
            <v-card rounded="lg">
                <v-card-title class="d-flex align-center ga-2 pa-4">
                    <v-icon color="success">mdi-shield-check</v-icon>
                    <span>CURP validada ante RENAPO</span>
                </v-card-title>

                <v-divider />

                <v-card-text class="pa-4">
                    <p class="text-body-2 mb-4">
                        La CURP se validó correctamente. Puedes aplicar los datos oficiales al formulario:
                    </p>

                    <v-table density="compact" class="diff-table">
                        <thead>
                            <tr>
                                <th>Campo</th>
                                <th>Actual</th>
                                <th>RENAPO</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in diffEntries"
                                :key="row.key"
                                :class="{ 'diff-row': row.different }"
                            >
                                <td class="font-weight-medium">{{ row.label }}</td>
                                <td class="text-medium-emphasis">{{ row.current || '—' }}</td>
                                <td>
                                    <span :class="row.different ? 'text-success font-weight-medium' : ''">
                                        {{ row.renapo || '—' }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </v-table>
                </v-card-text>

                <v-divider />

                <v-card-actions class="pa-3">
                    <v-spacer />
                    <v-btn variant="text" @click="showDiffDialog = false">
                        Cerrar sin cambios
                    </v-btn>
                    <v-btn
                        color="primary"
                        variant="flat"
                        :loading="applying"
                        @click="applyRenapo"
                    >
                        Aplicar datos RENAPO
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
.curp-input :deep(input) {
    text-transform: uppercase;
}

.diff-table :deep(td),
.diff-table :deep(th) {
    padding: 8px 12px !important;
}

.diff-row {
    background: rgba(var(--v-theme-warning), 0.08);
}
</style>

<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { useSnackbar } from '@/composables/useSnackbar';
import EnviarCuestionarioDialog from '@/Components/V2/Expediente/EnviarCuestionarioDialog.vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

/**
 * Gestión de enlaces de cuestionario (magic link con caducidad) para un paciente.
 * El médico genera el enlace y lo comparte; el paciente/cuidador lo contesta sin login.
 */
const props = defineProps({
    patient: { type: Object, required: true },
    invitations: { type: Array, default: () => [] },
    instruments: { type: Array, default: () => [] },
});

const snackbar = useSnackbar();

// El diálogo para generar el enlace vive en EnviarCuestionarioDialog (también lo abre «Agregar al expediente»).
const dialogOpen = ref(false);

function openDialog() {
    dialogOpen.value = true;
}

async function copyLink(inv) {
    try {
        await navigator.clipboard.writeText(inv.url);
        snackbar.showSuccess('Enlace copiado. Compártelo por WhatsApp o como prefieras.');
    } catch (e) {
        snackbar.showError(tr('No se pudo copiar. Copia el enlace manualmente.'));
    }
}

function revoke(inv) {
    router.post(route('clinical.patients.questionnaire-invitations.revoke', [props.patient.id, inv.id]), {}, {
        preserveScroll: true,
    });
}

function regenerate(inv) {
    router.post(route('clinical.patients.questionnaire-invitations.regenerate', [props.patient.id, inv.id]), { days: 5 }, {
        preserveScroll: true,
    });
}

function createConsultation(inv) {
    router.visit(`/v2/consultations/create?invitation=${inv.token}`);
}

const STATUS = {
    pending: { label: tr('Sin abrir'), color: 'grey' },
    in_progress: { label: tr('En progreso'), color: 'info' },
    submitted: { label: tr('Enviado'), color: 'success' },
    expired: { label: tr('Caducado'), color: 'warning' },
    revoked: { label: tr('Cancelado'), color: 'error' },
};
function statusOf(s) { return STATUS[s] ?? { label: s, color: 'grey' }; }

function fmtDate(iso) {
    if (!iso) return '—';
    return new Date(iso).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
}

const hasInvitations = computed(() => props.invitations.length > 0);
</script>

<template>
    <div>
        <div class="d-flex align-center justify-space-between mb-4">
            <div>
                <div class="text-subtitle-1 font-weight-medium">Cuestionarios a distancia</div>
                <div class="text-caption text-medium-emphasis">
                    Genera un enlace para que el paciente o cuidador conteste sin necesidad de cuenta.
                    Caduca en pocos días y permite hasta 3 entradas.
                </div>
            </div>
            <v-btn color="primary" prepend-icon="mdi-link-plus" @click="openDialog">Enviar cuestionario</v-btn>
        </div>

        <v-alert
            v-if="!hasInvitations"
            type="info" variant="tonal" density="comfortable"
            text="Aún no has enviado cuestionarios a este paciente."
        />

        <v-table v-else density="comfortable">
            <thead>
                <tr>
                    <th>Instrumento</th>
                    <th v-contexto:estatus>Estado</th>
                    <th>Entradas</th>
                    <th>Caduca</th>
                    <th class="text-right">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="inv in invitations" :key="inv.id">
                    <td>{{ inv.instrument.name }}</td>
                    <td><v-chip size="small" :color="statusOf(inv.status).color" variant="tonal">{{ statusOf(inv.status).label }}</v-chip></td>
                    <td>{{ inv.opens_count }}/{{ inv.max_opens }}</td>
                    <td>{{ fmtDate(inv.expires_at) }}</td>
                    <td class="text-right">
                        <div class="d-flex justify-end ga-1">
                            <v-btn
                                v-if="inv.status === 'submitted' && !inv.consultation_id"
                                size="small" color="success" variant="flat"
                                prepend-icon="mdi-file-document-plus-outline"
                                @click="createConsultation(inv)"
                            >Crear consulta</v-btn>
                            <v-btn
                                v-if="inv.consultation_id"
                                size="small" variant="text"
                                prepend-icon="mdi-file-check-outline"
                                @click="router.visit(`/v2/consultations/${inv.consultation_id}`)"
                            >Ver consulta</v-btn>

                            <v-tooltip text="Copiar enlace" location="top">
                                <template #activator="{ props: tp }">
                                    <v-btn
                                        v-bind="tp" v-if="['pending', 'in_progress'].includes(inv.status)"
                                        size="small" variant="text" icon="mdi-content-copy"
                                        @click="copyLink(inv)"
                                    />
                                </template>
                            </v-tooltip>
                            <v-tooltip text="Regenerar enlace" location="top">
                                <template #activator="{ props: tp }">
                                    <v-btn
                                        v-bind="tp" v-if="['expired', 'revoked'].includes(inv.status)"
                                        size="small" variant="text" icon="mdi-refresh"
                                        @click="regenerate(inv)"
                                    />
                                </template>
                            </v-tooltip>
                            <v-tooltip text="Cancelar enlace" location="top">
                                <template #activator="{ props: tp }">
                                    <v-btn
                                        v-bind="tp" v-if="['pending', 'in_progress'].includes(inv.status)"
                                        size="small" variant="text" icon="mdi-link-off" color="error"
                                        @click="revoke(inv)"
                                    />
                                </template>
                            </v-tooltip>
                        </div>
                    </td>
                </tr>
            </tbody>
        </v-table>

        <!-- Diálogo: generar enlace -->
        <EnviarCuestionarioDialog v-model="dialogOpen" :patient-id="patient.id" :instruments="instruments" />
    </div>
</template>

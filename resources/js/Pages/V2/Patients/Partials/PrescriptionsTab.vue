<script setup>
import { computed, ref } from 'vue'
import axios from 'axios'
import EmptyState from '@/Components/V2/EmptyState.vue'
import PrintSheetDialog from '@/Components/V2/PrintSheetDialog.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    patient: { type: Object, required: true },
})

const consultationsWithPrescriptions = computed(() => {
    const list = props.patient?.consultations || []
    return list
        .filter(c => Array.isArray(c.prescriptions) && c.prescriptions.length > 0)
        .slice()
        .sort((a, b) => {
            const da = a.consulted_at ? new Date(a.consulted_at.includes('T') ? a.consulted_at : a.consulted_at.replace(' ', 'T')) : 0
            const db = b.consulted_at ? new Date(b.consulted_at.includes('T') ? b.consulted_at : b.consulted_at.replace(' ', 'T')) : 0
            return db - da
        })
})

function formatDate(dateString) {
    if (!dateString) return ''
    const safe = dateString.includes('T') ? dateString : (dateString.includes(' ') ? dateString.replace(' ', 'T') : dateString + 'T00:00:00')
    const date = new Date(safe)
    const day = String(date.getDate()).padStart(2, '0')
    const month = String(date.getMonth() + 1).padStart(2, '0')
    const year = date.getFullYear()
    return `${day}/${month}/${year}`
}

function doctorLabel(consultation) {
    const d = consultation.doctor
    if (!d) return tr('Sin médico asignado')
    return `Dr(a). ${[d.first_name, d.paternal_last_name, d.maternal_last_name].filter(Boolean).join(' ')}`
}

// La hoja (carta, media carta…) se elige como en la consulta; con una sola plantilla imprime directo.
const sheet = ref(null)

function withTemplate(url, templateId) {
    return templateId ? `${url}${url.includes('?') ? '&' : '?'}template_id=${templateId}` : url
}

async function printPrescription(consultation) {
    let templateId
    try { templateId = await sheet.value.choose('prescription') } catch { return }
    window.open(withTemplate(route('v2.consultations.print-prescription', consultation.id), templateId), '_blank', 'noopener')
}

const duplicateDialog = ref(false)
const duplicating = ref(false)
const targetConsultation = ref(null)

function askDuplicate(consultation) {
    targetConsultation.value = consultation
    duplicateDialog.value = true
}

async function confirmDuplicate() {
    if (!targetConsultation.value || duplicating.value) return
    let templateId
    try { templateId = await sheet.value.choose('prescription') } catch { return }
    duplicating.value = true
    const popup = window.open('', '_blank')
    if (!popup) {
        duplicating.value = false
        alert(tr('El navegador bloqueó la ventana de impresión. Permite popups para este sitio e intenta de nuevo.'))
        return
    }
    try {
        const { data } = await axios.post(
            route('v2.consultations.duplicate-prescription', targetConsultation.value.id)
        )
        if (data?.print_url) {
            popup.location.href = withTemplate(data.print_url, templateId)
        } else {
            popup.close()
        }
    } catch (e) {
        popup.close()
        alert(e?.response?.data?.message || tr('No se pudo duplicar la receta.'))
    } finally {
        duplicating.value = false
        duplicateDialog.value = false
        targetConsultation.value = null
    }
}
</script>

<template>
    <div class="pa-4">
        <EmptyState
            v-if="consultationsWithPrescriptions.length === 0"
            icon="mdi-prescription"
            title="Este paciente no tiene recetas"
            subtitle="Las recetas aparecerán aquí una vez que se registren medicamentos en sus consultas."
        />

        <div v-else class="d-flex flex-column ga-3">
            <v-card
                v-for="consultation in consultationsWithPrescriptions"
                :key="consultation.id"
                variant="outlined"
                rounded="lg"
                elevation="0"
                class="pa-4"
            >
                <div class="d-flex flex-wrap align-center justify-space-between ga-3 mb-3">
                    <div class="d-flex flex-column">
                        <div class="d-flex align-center ga-2">
                            <v-icon color="teal" size="small">mdi-prescription</v-icon>
                            <span class="text-subtitle-2 font-weight-bold">
                                Receta del {{ formatDate(consultation.consulted_at) }}
                            </span>
                        </div>
                        <div class="text-caption text-medium-emphasis ml-6">
                            {{ doctorLabel(consultation) }}
                            <span v-if="consultation.reason"> · {{ consultation.reason }}</span>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap ga-2">
                        <v-btn
                            color="primary"
                            variant="tonal"
                            size="small"
                            prepend-icon="mdi-printer"
                            @click="printPrescription(consultation)"
                        >
                            Imprimir
                        </v-btn>
                        <v-btn
                            color="secondary"
                            variant="tonal"
                            size="small"
                            prepend-icon="mdi-content-duplicate"
                            @click="askDuplicate(consultation)"
                        >
                            Duplicar
                        </v-btn>
                    </div>
                </div>

                <v-divider class="mb-3" />

                <div class="d-flex flex-column ga-2">
                    <div
                        v-for="item in consultation.prescriptions"
                        :key="item.id"
                        class="pa-3 rounded"
                        style="background: rgba(var(--v-theme-surface-variant), 0.4);"
                    >
                        <div class="text-body-2 font-weight-bold">{{ item.medication }}</div>
                        <div class="text-caption text-medium-emphasis d-flex flex-wrap ga-3 mt-1">
                            <span v-if="item.dosage"><strong>Dosis:</strong> {{ item.dosage }}</span>
                            <span v-if="item.frequency"><strong>Frecuencia:</strong> {{ item.frequency }}</span>
                            <span v-if="item.duration"><strong>Duración:</strong> {{ item.duration }}</span>
                            <span v-if="item.route"><strong>Vía:</strong> {{ item.route }}</span>
                            <span v-if="item.presentation"><strong>Presentación:</strong> {{ item.presentation }}</span>
                        </div>
                        <div v-if="item.notes" class="text-caption mt-1">
                            <strong>Indicaciones:</strong> {{ item.notes }}
                        </div>
                    </div>
                </div>
            </v-card>
        </div>

        <PrintSheetDialog ref="sheet" />

        <v-dialog v-model="duplicateDialog" max-width="480">
            <v-card>
                <v-card-title class="text-h6">Duplicar receta</v-card-title>
                <v-card-text>
                    Se creará una nueva consulta para hoy con los mismos medicamentos
                    prefijados con <strong>"(Renovación)"</strong> para distinguirlos del original.
                    Después podrás editarla e imprimir.
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" :disabled="duplicating" @click="duplicateDialog = false">
                        Cancelar
                    </v-btn>
                    <v-btn color="primary" variant="flat" :loading="duplicating" @click="confirmDuplicate">
                        Duplicar
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

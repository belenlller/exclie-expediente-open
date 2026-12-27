<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3'
import AuthShell from '@/Components/V2/Auth/AuthShell.vue'
import { ref } from 'vue'
import CurpValidator from '@/Components/V2/CurpValidator.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const page = usePage()

const step = ref(1)

const form = useForm({
    phone: '',
    specialty: '',
    professional_license: '',
    institution: '',
    curp: '',
    consult_price: '',
})

const userId = page.props.auth?.user?.id ?? null

function next() {
    if (step.value < 3) step.value++
}

function prev() {
    if (step.value > 1) step.value--
}

function submit() {
    form.post(route('v2.onboarding.store'))
}
</script>

<template>
    <Head title="Completar Perfil" />

    <AuthShell :max-width="520">
                <v-card-text class="pa-6">
                    <!-- Header -->
                    <div class="text-center mb-6">
                        <v-avatar size="64" color="primary" class="mb-3">
                            <v-icon size="32" color="white">mdi-stethoscope</v-icon>
                        </v-avatar>
                        <p class="text-h5 font-weight-bold">Te damos la bienvenida</p>
                        <p class="text-body-2 text-medium-emphasis mt-1">
                            Completa tu perfil profesional para comenzar.
                        </p>
                    </div>

                    <!-- Stepper -->
                    <v-stepper
                        v-model="step"
                        :items="[tr('Contacto'), tr('Profesión'), tr('Confirmar')]"
                        flat
                        alt-labels
                        hide-actions
                        class="elevation-0"
                    >
                        <template #item.1>
                            <div class="pa-4">
                                <v-text-field
                                    v-model="form.phone"
                                    label="Teléfono (WhatsApp, opcional)"
                                    variant="outlined"
                                    density="compact"
                                    placeholder="55 1234 5678"
                                    prepend-inner-icon="mdi-phone"
                                    :error-messages="form.errors.phone"
                                    hint="Solo para avisos de tu cuenta. No se publica."
                                    persistent-hint
                                    class="mb-3"
                                />
                                <v-text-field
                                    v-model="form.institution"
                                    label="Institución / Universidad"
                                    variant="outlined"
                                    density="compact"
                                    placeholder="Ej. UNAM"
                                    prepend-inner-icon="mdi-school"
                                    :error-messages="form.errors.institution"
                                    hint="Institución que expidió tu título: la ley pide que aparezca en tus recetas."
                                    persistent-hint
                                />
                            </div>
                        </template>

                        <template #item.2>
                            <div class="pa-4">
                                <v-text-field
                                    v-model="form.specialty"
                                    label="Especialidad"
                                    variant="outlined"
                                    density="compact"
                                    placeholder="Ej. Cardiología"
                                    prepend-inner-icon="mdi-medical-bag"
                                    :error-messages="form.errors.specialty"
                                    class="mb-3"
                                />
                                <v-text-field
                                    v-model="form.professional_license"
                                    label="Cédula profesional"
                                    variant="outlined"
                                    density="compact"
                                    placeholder="Cédula SEP"
                                    prepend-inner-icon="mdi-card-account-details"
                                    :error-messages="form.errors.professional_license"
                                    hint="Obligatoria en toda receta (Reglamento de Insumos para la Salud, art. 29)."
                                    persistent-hint
                                    class="mb-3"
                                />
                                <v-text-field
                                    v-model="form.consult_price"
                                    label="Costo de tu consulta (opcional)"
                                    type="number"
                                    min="0"
                                    variant="outlined"
                                    density="compact"
                                    prefix="$"
                                    prepend-inner-icon="mdi-cash"
                                    :error-messages="form.errors.consult_price"
                                    hint="Si lo dejas vacío, tus consultas no llevan cobro. Lo puedes cambiar después."
                                    persistent-hint
                                    class="mb-3"
                                />
                                <CurpValidator
                                    v-model="form.curp"
                                    :user-id="userId"
                                    :error-message="form.errors.curp"
                                    label="CURP (opcional)"
                                    :current-data="{}"
                                />
                            </div>
                        </template>

                        <template #item.3>
                            <div class="pa-4">
                                <v-card variant="tonal" color="primary" rounded="lg" class="pa-4 mb-4">
                                    <p class="text-subtitle-2 font-weight-medium mb-2">Resumen</p>
                                    <div class="text-body-2">
                                        <div class="d-flex justify-space-between mb-1">
                                            <span class="text-medium-emphasis">Teléfono:</span>
                                            <span>{{ form.phone || '—' }}</span>
                                        </div>
                                        <div class="d-flex justify-space-between mb-1">
                                            <span class="text-medium-emphasis">Institución:</span>
                                            <span>{{ form.institution || '—' }}</span>
                                        </div>
                                        <div class="d-flex justify-space-between mb-1">
                                            <span class="text-medium-emphasis">Especialidad:</span>
                                            <span>{{ form.specialty || '—' }}</span>
                                        </div>
                                        <div class="d-flex justify-space-between mb-1">
                                            <span class="text-medium-emphasis">Cédula:</span>
                                            <span>{{ form.professional_license || '—' }}</span>
                                        </div>
                                        <div class="d-flex justify-space-between">
                                            <span class="text-medium-emphasis">Costo de consulta:</span>
                                            <span>{{ form.consult_price !== '' ? `$${form.consult_price}` : 'Sin cobro' }}</span>
                                        </div>
                                    </div>
                                </v-card>

                                <v-alert type="info" variant="tonal" density="compact">
                                    Tu cédula, especialidad e institución aparecerán en tus recetas e impresos, como lo pide la ley. Para firmar con tu e.firma te pediremos después tu RFC, cédula de especialidad y domicilio del consultorio.
                                </v-alert>
                            </div>
                        </template>
                    </v-stepper>

                    <!-- Navigation -->
                    <div class="d-flex justify-space-between mt-4 px-2">
                        <v-btn v-if="step > 1" variant="text" @click="prev">Atrás</v-btn>
                        <v-spacer v-else />
                        <v-btn v-if="step < 3" color="primary" variant="flat" @click="next">Siguiente</v-btn>
                        <v-btn v-else color="primary" variant="flat" :loading="form.processing" @click="submit">
                            Guardar y continuar
                        </v-btn>
                    </div>
                </v-card-text>
    </AuthShell>
</template>

<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import { ref } from 'vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    members: { type: Array, default: () => [] },
    teamSize: { type: Number, default: 0 },
    pendingSent: { type: Array, default: () => [] },
    pendingReceived: { type: Array, default: () => [] },
})

// Form para agregar miembro
const form = useForm({ email: '' })
const confirmDialog = ref(false)
const memberToRemove = ref(null)

function addMember() {
    form.post(route('v2.team.store'), {
        onSuccess: () => form.reset(),
        preserveScroll: true,
    })
}

function confirmRemove(member) {
    memberToRemove.value = member
    confirmDialog.value = true
}

function removeMember() {
    if (!memberToRemove.value) return
    router.delete(route('v2.team.destroy', memberToRemove.value.member.id), {
        onSuccess: () => {
            confirmDialog.value = false
            memberToRemove.value = null
        },
    })
}

// Invitaciones: el vínculo no da acceso hasta que el invitado acepta.
const answering = ref(null)

function answerInvitation(invitation, accept) {
    answering.value = invitation.id
    router.post(route(accept ? 'v2.team.accept' : 'v2.team.decline', invitation.id), {}, {
        preserveScroll: true,
        onFinish: () => { answering.value = null },
    })
}

function cancelInvitation(invitation) {
    if (!invitation.member) return
    router.delete(route('v2.team.destroy', invitation.member.id), { preserveScroll: true })
}

function formatDate(dateStr) {
    if (!dateStr) return '—'
    return new Date(dateStr).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' })
}
</script>

<template>
    <Head title="Mi Equipo Médico" />
    <LayoutV2>
        <template #title>Mi Equipo</template>

        <!-- Breadcrumbs -->
        <v-breadcrumbs :items="[{ title: tr('Mi Equipo'), disabled: true }]" class="pa-0 mb-6">
            <template #divider>
                <v-icon size="16">mdi-chevron-right</v-icon>
            </template>
        </v-breadcrumbs>

        <div class="team-layout">

            <!-- ─── Invitaciones recibidas ─── -->
            <v-card v-if="pendingReceived.length" rounded="xl" elevation="0" border class="mb-6">
                <v-card-title class="d-flex align-center ga-3 pa-4 pb-3">
                    <v-icon icon="mdi-email-open-outline" color="primary" size="22" />
                    <span class="text-h6">Invitaciones a un equipo</span>
                </v-card-title>
                <v-card-text class="pt-0 text-body-2 text-medium-emphasis">
                    Si aceptas, verás a los pacientes de quien te invita y esa persona quedará también a cargo de los
                    pacientes que abras.
                </v-card-text>
                <v-list lines="two" class="pa-2">
                    <v-list-item
                        v-for="inv in pendingReceived"
                        :key="inv.id"
                        rounded="lg"
                        class="team-member-item mb-1"
                    >
                        <template #prepend>
                            <v-avatar color="primary" variant="tonal" size="44" rounded="lg">
                                <v-icon icon="mdi-account-group" size="24" />
                            </v-avatar>
                        </template>
                        <template #title>
                            <span class="font-weight-medium">{{ inv.principal?.name ?? '—' }}</span>
                        </template>
                        <template #subtitle>
                            <span class="text-caption">
                                {{ inv.principal?.email ?? '—' }}
                                <span class="mx-1">·</span>
                                Invitación del {{ formatDate(inv.created_at) }}
                            </span>
                        </template>
                        <template #append>
                            <div class="d-flex ga-2">
                                <v-btn
                                    variant="text"
                                    rounded="lg"
                                    :disabled="answering === inv.id"
                                    @click="answerInvitation(inv, false)"
                                >
                                    Rechazar
                                </v-btn>
                                <v-btn
                                    color="primary"
                                    variant="flat"
                                    rounded="lg"
                                    prepend-icon="mdi-check"
                                    :loading="answering === inv.id"
                                    @click="answerInvitation(inv, true)"
                                >
                                    Aceptar
                                </v-btn>
                            </div>
                        </template>
                    </v-list-item>
                </v-list>
            </v-card>

            <!-- ─── Sección: Agregar médico ─── -->
            <v-card rounded="xl" elevation="0" border class="mb-6 pa-2">
                <v-card-text>
                    <div class="d-flex align-center ga-2 mb-4">
                        <v-avatar color="primary" variant="tonal" size="36" rounded="lg">
                            <v-icon icon="mdi-account-plus" size="20" />
                        </v-avatar>
                        <div>
                            <div class="text-subtitle-1 font-weight-bold">Invitar médico al equipo</div>
                            <div class="text-caption text-medium-emphasis">Ingresa el email del médico registrado en Exclie. Entra a tu equipo cuando acepte la invitación.</div>
                        </div>
                    </div>

                    <v-form @submit.prevent="addMember">
                        <div class="d-flex ga-3 align-start">
                            <v-text-field
                                v-model="form.email"
                                label="Email del médico"
                                type="email"
                                variant="outlined"
                                density="compact"
                                :error-messages="form.errors.email"
                                prepend-inner-icon="mdi-email"
                                placeholder="doctor@ejemplo.com"
                                class="flex-grow-1"
                                hide-details="auto"
                            />
                            <v-btn
                                color="primary"
                                type="submit"
                                :loading="form.processing"
                                variant="flat"
                                rounded="lg"
                                height="40"
                                prepend-icon="mdi-account-plus"
                            >
                                Invitar
                            </v-btn>
                        </div>
                    </v-form>
                </v-card-text>
            </v-card>

            <!-- ─── Invitaciones enviadas ─── -->
            <v-card v-if="pendingSent.length" rounded="xl" elevation="0" border class="mb-6">
                <v-card-title class="d-flex align-center ga-3 pa-4 pb-3">
                    <v-icon icon="mdi-email-fast-outline" color="primary" size="22" />
                    <span class="text-h6">Invitaciones sin respuesta</span>
                    <v-chip color="warning" size="small" variant="tonal" class="ml-1">{{ pendingSent.length }}</v-chip>
                </v-card-title>
                <v-divider />
                <v-list lines="two" class="pa-2">
                    <v-list-item
                        v-for="inv in pendingSent"
                        :key="inv.id"
                        rounded="lg"
                        class="team-member-item mb-1"
                    >
                        <template #prepend>
                            <v-avatar color="warning" variant="tonal" size="44" rounded="lg">
                                <v-icon icon="mdi-clock-outline" size="24" />
                            </v-avatar>
                        </template>
                        <template #title>
                            <span class="font-weight-medium">{{ inv.member?.name ?? '—' }}</span>
                        </template>
                        <template #subtitle>
                            <span class="text-caption">
                                {{ inv.member?.email ?? '—' }}
                                <span class="mx-1">·</span>
                                Enviada el {{ formatDate(inv.created_at) }}
                            </span>
                        </template>
                        <template #append>
                            <v-btn variant="text" color="error" rounded="lg" @click="cancelInvitation(inv)">
                                Cancelar
                            </v-btn>
                        </template>
                    </v-list-item>
                </v-list>
            </v-card>

            <!-- ─── Sección: Mi equipo ─── -->
            <v-card rounded="xl" elevation="0" border>
                <v-card-title class="d-flex align-center ga-3 pa-4 pb-3">
                    <v-icon icon="mdi-account-group" color="primary" size="22" />
                    <span class="text-h6">Miembros del equipo</span>
                    <v-chip
                        :color="teamSize > 0 ? 'primary' : 'default'"
                        size="small"
                        variant="tonal"
                        class="ml-1"
                    >
                        {{ teamSize }}
                    </v-chip>
                </v-card-title>

                <v-divider />

                <!-- Empty State -->
                <v-card-text v-if="!members.length" class="text-center py-14">
                    <v-icon icon="mdi-account-group" size="72" color="medium-emphasis" class="mb-4" />
                    <div class="text-h6 text-medium-emphasis mb-2">Aún no tienes médicos en tu equipo</div>
                    <div class="text-body-2 text-medium-emphasis">
                        Invita a médicos registrados en Exclie usando su correo electrónico.
                    </div>
                </v-card-text>

                <!-- Lista de miembros -->
                <v-list v-else lines="two" class="pa-2">
                    <v-list-item
                        v-for="item in members"
                        :key="item.member?.id ?? item.id"
                        rounded="lg"
                        class="team-member-item mb-1"
                    >
                        <template #prepend>
                            <v-avatar color="primary" variant="tonal" size="44" rounded="lg">
                                <v-icon icon="mdi-doctor" size="24" />
                            </v-avatar>
                        </template>

                        <template #title>
                            <span class="font-weight-medium">
                                {{ item.member?.name ?? item.name ?? '—' }}
                            </span>
                        </template>

                        <template #subtitle>
                            <span class="text-caption">
                                {{ item.member?.email ?? item.email ?? '—' }}
                                <span class="mx-1">·</span>
                                Miembro desde {{ formatDate(item.joined_at ?? item.created_at) }}
                            </span>
                        </template>

                        <template #append>
                            <v-btn
                                icon="mdi-account-remove"
                                variant="text"
                                color="error"
                                size="small"
                                @click="confirmRemove(item)"
                            >
                                <v-icon icon="mdi-account-remove" />
                                <v-tooltip activator="parent" location="start">Remover del equipo</v-tooltip>
                            </v-btn>
                        </template>
                    </v-list-item>
                </v-list>
            </v-card>
        </div>

        <!-- ─── Diálogo de confirmación ─── -->
        <v-dialog v-model="confirmDialog" max-width="400" persistent>
            <v-card rounded="xl">
                <v-card-text class="text-center pt-8 pb-4">
                    <v-avatar color="error" variant="tonal" size="64" rounded="xl" class="mb-4">
                        <v-icon icon="mdi-account-remove" size="32" />
                    </v-avatar>
                    <h3 class="text-h6 mb-2">¿Remover a este médico?</h3>
                    <p class="text-body-1 text-medium-emphasis mb-1">
                        ¿Estás seguro de remover a
                        <strong>{{ memberToRemove?.member?.name ?? memberToRemove?.name ?? 'este médico' }}</strong>
                        de tu equipo?
                    </p>
                    <p class="text-body-2 text-medium-emphasis">
                        Perderá acceso a las consultas que no haya creado.
                    </p>
                </v-card-text>

                <v-card-actions class="pa-4 pt-0">
                    <v-spacer />
                    <v-btn
                        variant="text"
                        @click="confirmDialog = false; memberToRemove = null"
                    >
                        Cancelar
                    </v-btn>
                    <v-btn
                        color="error"
                        variant="flat"
                        prepend-icon="mdi-account-remove"
                        @click="removeMember"
                    >
                        Remover
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </LayoutV2>
</template>

<style scoped>
.team-layout {
    max-width: 800px;
    margin: 0 auto;
}

.team-member-item {
    border: 1px solid transparent;
    transition: border-color 0.2s ease, background 0.15s ease;
}

.team-member-item:hover {
    border-color: rgba(var(--v-border-color), 0.18);
    background: rgba(var(--v-theme-on-surface), 0.03);
}
</style>

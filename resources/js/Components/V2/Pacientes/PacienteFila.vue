<script setup>
// Renglón de la lista de pacientes: nombre con fecha de nacimiento, edad y sexo en texto discreto; última consulta,
// total de consultas y portal; «Nueva consulta» a la vista y lo demás en el menú de tres puntos.
// Colores solo del tema (claro y oscuro).
// Abrir el expediente: el nombre es un enlace (Tab y Enter, lector de pantalla); el clic en cualquier parte del
// renglón también abre, como atajo del ratón. El renglón no es un enlace porque lleva botones adentro.
import { computed, onMounted, ref } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr, trPlural } = useLocale();

const props = defineProps({
    patient: { type: Object, required: true },
    showTime: { type: Boolean, default: false },
    canDelete: { type: Boolean, default: false },
    // Con un solo resultado, el foco va al nombre para que Enter abra el expediente.
    autofocus: { type: Boolean, default: false },
});

const emit = defineEmits([
    'open', 'new-consultation', 'edit', 'whatsapp', 'teleconsult', 'invite-portal', 'delete',
]);

const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

// "YYYY-MM-DD" (o con hora) como fecha local, sin pasar por UTC: evita que en -06:00 se vea un día antes.
function parseLocal(value) {
    if (!value) return null;
    const s = String(value).slice(0, 10);
    const d = new Date(`${s}T00:00:00`);
    return isNaN(d.getTime()) ? null : d;
}

function fechaCorta(value) {
    const d = parseLocal(value);
    return d ? `${d.getDate()} ${MESES[d.getMonth()]} ${d.getFullYear()}` : '';
}

function edadEn(birth, target) {
    const b = parseLocal(birth);
    const t = target ? parseLocal(target) : new Date();
    if (!b || !t) return null;
    let age = t.getFullYear() - b.getFullYear();
    const m = t.getMonth() - b.getMonth();
    if (m < 0 || (m === 0 && t.getDate() < b.getDate())) age--;
    return age >= 0 ? age : null;
}

function anios(n) {
    return n === 1 ? tr('1 año') : tr`${n} años`;
}

const nombre = computed(() =>
    [props.patient.first_name, props.patient.paternal_last_name, props.patient.maternal_last_name]
        .filter(Boolean).join(' ')
);

const iniciales = computed(() =>
    ((props.patient.first_name?.charAt(0) || '') + (props.patient.paternal_last_name?.charAt(0) || '')).toUpperCase()
);

const nacimiento = computed(() => {
    if (!props.patient.birth_date) return tr('Fecha de nacimiento sin registrar');
    const edad = edadEn(props.patient.birth_date);
    return edad === null ? fechaCorta(props.patient.birth_date) : `${fechaCorta(props.patient.birth_date)} · ${anios(edad)}`;
});

const sexo = computed(() => {
    if (props.patient.sex === 'F') return tr('Mujer');
    if (props.patient.sex === 'M') return tr('Hombre');
    return tr('Sexo: Sin registrar');
});

// «N consultas» con el número dentro de la frase (trPlural): la condición es la de antes, sobre el número convertido.
const consultas = (n) => trPlural(n, '{0} consulta', '{0} consultas', { esUno: (Number(props.patient.consultations_count) || 0) === 1 });

const edadPrimera = computed(() => {
    if (!props.patient.first_consultation_at || !props.patient.birth_date) return null;
    return edadEn(props.patient.birth_date, props.patient.first_consultation_at);
});

const PORTAL = {
    active: tr('Activo'),
    inactive: tr('Inactivo'),
    never_logged: tr('Sin entrar'),
    disabled: tr('Bloqueado'),
    no_account: tr('Sin cuenta'),
};

const portal = computed(() => PORTAL[props.patient.portal_status] || PORTAL.no_account);

// "YYYY-MM-DD HH:mm" → "28 nov 2026, 14:05"
function fechaHora(value) {
    const fecha = fechaCorta(value);
    const hora = String(value || '').slice(11, 16);
    return /^\d{2}:\d{2}$/.test(hora) ? `${fecha}, ${hora}` : fecha;
}

const portalDetalle = computed(() => {
    if (props.patient.portal_last_login) return tr`último acceso ${fechaHora(props.patient.portal_last_login)}`;
    if (props.patient.has_portal_account) return tr('aún no ha entrado');
    return null;
});

const resumen = computed(() => {
    const partes = [];
    if (props.showTime && props.patient.next_appointment_today) partes.push(tr`Cita ${props.patient.next_appointment_today}`);
    partes.push(props.patient.last_consultation_at ? tr`Última ${fechaCorta(props.patient.last_consultation_at)}` : tr('Sin consultas'));
    if (props.patient.consultations_count) partes.push(consultas(props.patient.consultations_count));
    partes.push(tr`Portal: ${portal.value.toLowerCase()}`);
    return partes.join(' · ');
});

const enlace = ref(null);

onMounted(() => {
    if (props.autofocus) enlace.value?.focus();
});

// Clic con el ratón en el renglón (fuera de los controles): abre el expediente.
function onRowClick(event) {
    if (event.target.closest('a, button, [role="menu"], .v-overlay')) return;
    emit('open', props.patient);
}

// El enlace navega solo; se avisa al padre para que use su propia navegación (y no la del navegador dos veces).
function onLinkClick(event) {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.button === 1) return;
    event.preventDefault();
    emit('open', props.patient);
}
</script>

<template>
    <div
        class="paciente-fila"
        :class="{ 'con-hora': showTime }"
        @click="onRowClick"
    >
        <div v-if="showTime" class="hora text-body-2 font-weight-medium text-high-emphasis">
            {{ patient.next_appointment_today || '—' }}
        </div>

        <v-avatar size="40" color="primary" variant="tonal" class="avatar">
            <v-img v-if="patient.profile_photo_path" :src="`/storage/${patient.profile_photo_path}`" alt="" cover />
            <span v-else class="text-caption font-weight-bold">{{ iniciales }}</span>
        </v-avatar>

        <div class="nombre">
            <a
                ref="enlace"
                :href="route('v2.patients.show', patient.id)"
                class="nombre-enlace d-block text-body-1 font-weight-medium text-high-emphasis text-truncate"
                :title="`Abrir el expediente de ${nombre}`"
                @click="onLinkClick"
            >{{ nombre }}</a>
            <div class="text-body-2 text-medium-emphasis">{{ nacimiento }} · {{ sexo }}</div>
        </div>

        <div class="resumen text-body-2 text-medium-emphasis">{{ resumen }}</div>

        <div class="dato">
            <div class="text-body-2 text-high-emphasis">{{ patient.last_consultation_at ? fechaCorta(patient.last_consultation_at) : '—' }}</div>
            <div class="text-caption text-medium-emphasis">última consulta</div>
        </div>

        <div class="dato">
            <div class="text-body-2 text-high-emphasis">{{ consultas(patient.consultations_count || 0) }}</div>
            <div class="text-caption text-medium-emphasis">
                {{ edadPrimera !== null ? `desde los ${anios(edadPrimera)}` : 'sin consultas' }}
            </div>
        </div>

        <div class="dato">
            <div class="text-body-2 text-high-emphasis">{{ portal }}</div>
            <button
                v-if="patient.portal_status === 'no_account'"
                type="button"
                class="enlace text-caption font-weight-medium text-primary"
                @click="emit('invite-portal', patient)"
            >Invitar al portal</button>
            <div v-else class="text-caption text-medium-emphasis">{{ portalDetalle || 'portal del paciente' }}</div>
        </div>

        <div class="nueva">
            <v-btn
                variant="text"
                color="primary"
                class="text-none"
                prepend-icon="mdi-plus"
                @click="emit('new-consultation', patient)"
            >Nueva consulta</v-btn>
        </div>

        <div class="mas">
            <v-menu location="bottom end">
                <template #activator="{ props: menuProps }">
                    <v-btn v-bind="menuProps" icon="mdi-dots-horizontal" variant="text" size="small" aria-label="Más acciones" />
                </template>
                <v-list density="compact" min-width="240">
                    <v-list-item prepend-icon="mdi-clipboard-text-outline" title="Ver expediente" @click="emit('open', patient)" />
                    <v-list-item prepend-icon="mdi-pencil-outline" title="Editar datos" @click="emit('edit', patient)" />
                    <v-list-item
                        v-if="patient.mobile_phone"
                        prepend-icon="mdi-whatsapp"
                        title="Enviar mensaje por WhatsApp"
                        :subtitle="patient.mobile_phone"
                        @click="emit('whatsapp', patient)"
                    />
                    <v-list-item prepend-icon="mdi-video-outline" title="Teleconsulta" @click="emit('teleconsult', patient)" />
                    <v-list-item
                        prepend-icon="mdi-share-variant-outline"
                        title="Portal compartido"
                        :href="route('v2.portal.patient.summary', patient.id)"
                    />
                    <v-list-item
                        prepend-icon="mdi-account-key-outline"
                        :title="patient.has_portal_account ? 'Reenviar acceso al portal' : 'Invitar al portal'"
                        subtitle="Enlace por WhatsApp"
                        @click="emit('invite-portal', patient)"
                    />
                    <template v-if="canDelete">
                        <v-divider class="my-1" />
                        <v-list-item
                            prepend-icon="mdi-delete-outline"
                            title="Eliminar paciente"
                            subtitle="Solo Super Admin"
                            base-color="error"
                            @click="emit('delete', patient)"
                        />
                    </template>
                </v-list>
            </v-menu>
        </div>
    </div>
</template>

<style scoped>
.paciente-fila {
    display: grid;
    grid-template-columns: 40px minmax(200px, 1.8fr) minmax(110px, 1fr) minmax(110px, 0.9fr) minmax(120px, 1fr) auto auto;
    gap: 16px;
    align-items: center;
    padding: 14px 18px;
    border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    cursor: pointer;
    transition: background-color 150ms ease;
}
.paciente-fila.con-hora {
    grid-template-columns: 48px 40px minmax(200px, 1.8fr) minmax(110px, 1fr) minmax(110px, 0.9fr) minmax(120px, 1fr) auto auto;
}
.paciente-fila:first-child {
    border-top: 0;
}
.paciente-fila:hover,
.paciente-fila:focus-within {
    background-color: rgba(var(--v-theme-on-surface), 0.04);
}
.nombre-enlace {
    color: inherit;
    text-decoration: none;
    border-radius: 4px;
}
.nombre-enlace:hover {
    text-decoration: underline;
}
.nombre-enlace:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: 2px;
}
.nombre {
    min-width: 0;
}
.resumen {
    display: none;
}
.nueva,
.mas {
    cursor: default;
}
.mas {
    margin-left: -12px;
}
.enlace {
    background: none;
    border: 0;
    padding: 0;
    cursor: pointer;
}
.enlace:hover {
    text-decoration: underline;
}

/* Angosto (teléfono, tableta vertical): nombre y menú arriba, resumen en una línea, «Nueva consulta» abajo. */
@media (max-width: 900px) {
    .paciente-fila,
    .paciente-fila.con-hora {
        grid-template-columns: 40px minmax(0, 1fr) auto;
        grid-template-areas:
            'avatar nombre mas'
            'avatar resumen resumen'
            'avatar nueva nueva';
        row-gap: 4px;
        column-gap: 12px;
        padding: 12px 14px;
    }
    .avatar { grid-area: avatar; align-self: start; }
    .nombre { grid-area: nombre; }
    .mas { grid-area: mas; margin-left: 0; align-self: start; }
    .resumen { grid-area: resumen; display: block; }
    .nueva { grid-area: nueva; margin-left: -12px; }
    .hora,
    .dato { display: none; }
}
</style>

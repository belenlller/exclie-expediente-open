<script setup lang="ts">
// Agenda del día en el tablero: las citas por atender (la siguiente resaltada) y, al pie, cuántas ya se atendieron y
// la liga a la agenda completa. «Primera vez» es primera vez con el médico de la cita.
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useLocale } from '@/composables/useLocale';

const { tr, trEn } = useLocale();

interface Cita {
    id: number;
    time: string;
    patient_name: string;
    patient_id: number | null;
    is_new_patient: boolean;
    appointment_type: string;
    status: string;
    status_label: string;
    attended: boolean;
    is_next: boolean;
}

const props = defineProps<{
    appointments: Cita[];
}>();

const MAXIMO = 6;

const porAtender = computed(() => props.appointments.filter((c) => !c.attended));
const visibles = computed(() => porAtender.value.slice(0, MAXIMO));
const ocultas = computed(() => porAtender.value.length - visibles.value.length);
const atendidas = computed(() => props.appointments.length - porAtender.value.length);

const ESTADOS: Record<string, string> = {
    scheduled: tr('Por confirmar'),
    confirmed: tr('Confirmada'),
    waiting: tr('En sala de espera'),
    in_consultation: tr('En consulta'),
};

function marca(c: Cita): string {
    if (c.is_next && c.status !== 'in_consultation') {
        return trEn('turno')('Siguiente');
    }

    return ESTADOS[c.status] ?? c.status_label;
}

function subtitulo(c: Cita): string {
    const tipo = c.is_new_patient ? tr('Primera vez') : tr('Subsecuente');
    const extra = c.appointment_type && c.appointment_type !== 'Consulta' ? ` · ${c.appointment_type}` : '';

    return c.patient_id ? `${tipo}${extra}` : (c.appointment_type || tr('Cita'));
}

const resumen = computed(() => {
    const partes: string[] = [];
    if (atendidas.value > 0) {
        partes.push(atendidas.value === 1 ? tr('1 consulta atendida hoy') : tr`${atendidas.value} consultas atendidas hoy`);
    }
    if (ocultas.value > 0) {
        partes.push(ocultas.value === 1 ? tr('1 cita más') : tr`${ocultas.value} citas más`);
    }

    return partes.join(' · ');
});
</script>

<template>
    <div class="tarjeta">
        <template v-if="appointments.length">
            <component
                :is="c.patient_id ? Link : 'div'"
                v-for="c in visibles"
                :key="c.id"
                v-bind="c.patient_id ? { href: route('v2.patients.show', c.patient_id) } : {}"
                class="cita"
                :class="{ sigue: c.is_next || c.status === 'in_consultation' }"
            >
                <span class="hora num">{{ c.time }}</span>
                <span class="quien">
                    <b>{{ c.patient_name }}</b>
                    <small>{{ subtitulo(c) }}</small>
                </span>
                <span class="marca-t">{{ marca(c) }}</span>
            </component>
            <div v-if="!visibles.length" class="cita vacia">
                <span>Ya no hay citas por atender hoy.</span>
            </div>
            <div class="cita resumen">
                <span>{{ resumen }}</span>
                <Link :href="route('v2.clinical.agenda.index')" class="enlace">Ver agenda completa</Link>
            </div>
        </template>
        <div v-else class="sin-citas">
            <span>Sin citas hoy.</span>
            <Link :href="route('v2.clinical.agenda.index')" class="enlace">Agendar cita</Link>
        </div>
    </div>
</template>

<style scoped>
.tarjeta {
    background: rgb(var(--v-theme-surface));
    border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
    border-radius: 16px;
    overflow: hidden;
}

.cita {
    display: grid;
    grid-template-columns: 64px 1fr auto;
    gap: 12px;
    align-items: center;
    width: 100%;
    padding: 14px 18px;
    border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
    color: inherit;
    text-decoration: none;
    transition: background 200ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

.cita:first-child {
    border-top: 0;
}

a.cita:hover {
    background: rgba(var(--v-theme-on-surface), 0.04);
}

a.cita:focus-visible,
.enlace:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: -2px;
}

.hora {
    font-weight: 600;
}

.quien {
    min-width: 0;
}

.quien b {
    display: block;
    font-weight: 600;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.quien small {
    display: block;
    color: rgba(var(--v-theme-on-surface), 0.68);
}

.marca-t {
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 12px;
    color: rgba(var(--v-theme-on-surface), 0.72);
    background: rgba(var(--v-theme-on-surface), 0.06);
    white-space: nowrap;
}

.cita.sigue {
    background: rgba(var(--v-theme-primary), 0.1);
}

.cita.sigue .hora {
    color: rgb(var(--v-theme-primary));
}

.cita.sigue .marca-t {
    background: rgb(var(--v-theme-surface));
    color: rgb(var(--v-theme-primary));
}

.cita.resumen,
.cita.vacia {
    grid-template-columns: 1fr auto;
    padding: 12px 18px;
    font-size: 14px;
    color: rgba(var(--v-theme-on-surface), 0.68);
}

.sin-citas {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 16px;
    align-items: center;
    justify-content: space-between;
    padding: 18px;
    color: rgba(var(--v-theme-on-surface), 0.68);
}

.enlace {
    color: rgb(var(--v-theme-primary));
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
}

.enlace:hover {
    text-decoration: underline;
}

.num {
    font-variant-numeric: tabular-nums;
}

@media (max-width: 600px) {
    .cita {
        grid-template-columns: 52px 1fr auto;
        gap: 8px;
        padding: 12px 14px;
    }

    .marca-t {
        font-size: 11px;
        padding: 2px 7px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .cita {
        transition: none;
    }
}
</style>

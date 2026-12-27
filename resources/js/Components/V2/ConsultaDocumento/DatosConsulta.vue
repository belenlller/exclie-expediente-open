<script setup>
import { computed, ref } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

// Renglón bajo el título: fecha y hora, tipo de visita, servicio y costo. Un toque abre los mismos campos que
// «Información básica» de la pantalla de hoy. El tipo de visita se elige entre los dos valores que el servidor
// acepta (ConsultationDTO normaliza cualquier otro texto a «detectar solo»).
const props = defineProps({
    form: { type: Object, required: true },
    services: { type: Array, default: () => [] },
    ocultarCosto: { type: Boolean, default: false },
});

const abierto = ref(false);
const DIAS = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

const fecha = computed(() => {
    const m = String(props.form.consulted_at || '').match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/);
    if (!m) return tr('Sin fecha');
    const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
    return `${DIAS[d.getDay()]} ${Number(m[3])} ${MESES[Number(m[2]) - 1]} ${m[1]} · ${m[4]}:${m[5]}`;
});
const tipo = computed(() => ({ PRIMERA_VEZ: tr('Primera vez'), SUBSECUENTE: tr('Subsecuente') }[props.form.visit_kind] ?? tr('Tipo de visita')));
const servicio = computed(() => props.services.find((s) => s.id === props.form.service_id)?.name ?? null);
const costo = computed(() => {
    const n = Number(props.form.consult_charge);
    return props.form.consult_charge !== null && props.form.consult_charge !== '' && Number.isFinite(n)
        ? n.toLocaleString('es-MX', { style: 'currency', currency: 'MXN' })
        : null;
});
const conError = computed(() => !!(props.form.errors?.consulted_at || props.form.errors?.visit_kind || props.form.errors?.service_id || props.form.errors?.consult_charge));
</script>

<template>
    <v-menu v-model="abierto" :close-on-content-click="false" location="bottom start" max-width="420">
        <template #activator="{ props: act }">
            <button
                type="button"
                class="cd-datos"
                :class="{ 'is-error': conError }"
                v-bind="act"
                aria-label="Fecha, tipo de visita, servicio y costo de la consulta. Cambiar"
            >
                <span class="cd-num-t">{{ fecha }}</span>
                <span class="cd-datos__sep">·</span>
                <span class="cd-datos__enlace">{{ tipo }}</span>
                <template v-if="!ocultarCosto && servicio">
                    <span class="cd-datos__sep">·</span>
                    <span class="cd-datos__enlace">{{ servicio }}</span>
                </template>
                <template v-if="!ocultarCosto && costo">
                    <span class="cd-datos__sep">·</span>
                    <span class="cd-num-t">{{ costo }}</span>
                </template>
                <v-icon icon="mdi-pencil-outline" size="14" class="cd-datos__lapiz" />
            </button>
        </template>
        <v-card rounded="xl" class="pa-4 d-flex flex-column ga-3" elevation="8">
            <v-text-field
                v-model="form.consulted_at"
                label="Fecha y hora de la consulta"
                type="datetime-local"
                variant="outlined"
                density="compact"
                hide-details="auto"
                :error-messages="form.errors?.consulted_at"
            />
            <div>
                <div class="text-caption text-medium-emphasis mb-1">Tipo de visita</div>
                <v-btn-toggle v-model="form.visit_kind" color="primary" variant="outlined" density="comfortable" divided rounded="lg" mandatory>
                    <v-btn value="PRIMERA_VEZ">Primera vez</v-btn>
                    <v-btn value="SUBSECUENTE">Subsecuente</v-btn>
                </v-btn-toggle>
            </div>
            <template v-if="!ocultarCosto">
                <v-select
                    v-model="form.service_id"
                    :items="services"
                    item-title="name"
                    item-value="id"
                    label="Servicio"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    :error-messages="form.errors?.service_id"
                />
                <v-text-field
                    v-model="form.consult_charge"
                    label="Costo de la consulta"
                    type="number"
                    min="0"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    prefix="$"
                    :error-messages="form.errors?.consult_charge"
                />
            </template>
            <div class="d-flex justify-end">
                <v-btn variant="tonal" color="primary" @click="abierto = false">Listo</v-btn>
            </div>
        </v-card>
    </v-menu>
</template>

<style scoped>
.cd-datos {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 4px 6px;
    margin: 4px 0 18px;
    padding: 2px 6px 2px 0;
    border-radius: 8px;
    color: var(--cd-suave);
    text-align: left;
    transition: background var(--cd-mov);
}
.cd-datos:hover { background: var(--cd-campo); }
.cd-datos:focus-visible { outline: 2px solid var(--cd-acento); outline-offset: 2px; }
.cd-datos.is-error { color: var(--cd-alerta); }
.cd-datos__enlace { color: var(--cd-acento-fuerte); font-weight: 600; }
.cd-datos__sep { color: var(--cd-tenue); }
.cd-datos__lapiz { color: var(--cd-tenue); align-self: center; }
.cd-num-t { font-variant-numeric: tabular-nums; }
</style>

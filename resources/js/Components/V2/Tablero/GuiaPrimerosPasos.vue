<script setup lang="ts">
// Lo que ve quien todavía no tiene consultas registradas: en lugar de una gráfica vacía, qué va a aparecer aquí y el
// primer paso. Texto de la muestra aprobada (escenario «Médico sin consultas»).
import { computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

function registrar(): void {
    router.visit(route('v2.consultations.create'));
}

const props = defineProps<{
    scope: 'propio' | 'medico' | 'equipo' | 'establecimiento' | 'ninguno';
}>();

const textos = computed(() => {
    if (props.scope === 'propio') {
        return {
            titulo: tr('Aquí verás cómo crece tu consulta'),
            cuerpo: tr('En cuanto registres tu primera consulta, este espacio te mostrará tus pacientes nuevos y los que regresan. Empieza por una semana y va creciendo contigo.'),
            boton: tr('Registrar mi primera consulta'),
        };
    }

    const titulos: Record<string, string> = {
        equipo: tr('Aquí verás cómo crece la consulta de tu equipo'),
        medico: tr('Aquí verás cómo crece la consulta de este médico'),
    };

    return {
        titulo: titulos[props.scope] ?? tr('Aquí verás cómo crece el establecimiento'),
        cuerpo: tr('En cuanto se registre la primera consulta, este espacio mostrará los pacientes nuevos y los que regresan. Empieza por una semana y va creciendo con la historia.'),
        boton: tr('Registrar una consulta'),
    };
});
</script>

<template>
    <div class="guia">
        <div class="circulo" aria-hidden="true">
            <v-icon size="28">mdi-plus</v-icon>
        </div>
        <h3>{{ textos.titulo }}</h3>
        <p>{{ textos.cuerpo }}</p>
        <v-btn color="primary" variant="flat" rounded="pill" size="large" class="text-none" @click="registrar">
            {{ textos.boton }}
        </v-btn>
        <p class="pasos">
            También puedes empezar por
            <Link :href="route('v2.patients.index', { create: true })">dar de alta a un paciente</Link>
            o
            <Link :href="route('v2.clinical.agenda.index')">agendar una cita</Link>.
        </p>
    </div>
</template>

<style scoped>
.guia {
    text-align: center;
    padding: 48px 16px 40px;
    border: 1px dashed rgba(var(--v-theme-on-surface), 0.2);
    border-radius: 16px;
}

.circulo {
    display: grid;
    place-items: center;
    width: 64px;
    height: 64px;
    margin: 0 auto 16px;
    border-radius: 50%;
    background: rgba(var(--v-theme-primary), 0.12);
    color: rgb(var(--v-theme-primary));
}

h3 {
    margin: 0 0 6px;
    font-size: 19px;
    font-weight: 650;
}

p {
    max-width: 440px;
    margin: 0 auto 18px;
    color: rgba(var(--v-theme-on-surface), 0.68);
}

.pasos {
    margin: 18px auto 0;
    font-size: 14px;
}

.pasos a {
    color: rgb(var(--v-theme-primary));
    font-weight: 600;
    text-decoration: none;
}

.pasos a:hover {
    text-decoration: underline;
}

.pasos a:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: 2px;
}
</style>

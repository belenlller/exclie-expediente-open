<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { leerPreferencia, guardarPreferencia, urlConParametros, debeRedirigir } from './consultaDocumento.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

// Para montar en Pages/V2/Consultations/Create.vue (lo monta Auditoría al integrar). Ofrece, discreto, probar la
// pantalla nueva; si el médico ya la eligió (preferencia en este navegador, por usuario), lo lleva a ella
// conservando los parámetros de la URL (?patient=…, ?invitation=…). Si la nueva no abrió y volvió aquí en menos
// de 15 s, no rebota: lo dice y ofrece volver a intentarlo. Con el apagador del servidor
// (config/consulta_documento.php) en falso no se muestra ni redirige.
const props = defineProps({
    // El useForm de la pantalla de hoy: lo capturado no pasa a la nueva (no se guardan borradores en ningún lado),
    // así que con cualquier cambio se pregunta antes de cambiar de pantalla.
    form: { type: Object, default: null },
});

const page = usePage();
const userId = computed(() => page.props.auth?.user?.id ?? null);
const almacen = (tipo) => { try { return window[tipo]; } catch { return null; } };

const disponible = ref(false);
const activa = ref(false);
const redirigiendo = ref(false);
const rebote = ref(false);
const conCambios = ref(false);

// Todo el formulario (signos, alergias, especialidad, servicio…), no solo los textos: se compara con como abrió.
const base = ref(null);
const datos = (f) => (f && typeof f.data === 'function' ? f.data() : f);
const instantanea = () => { try { return JSON.stringify(datos(props.form) ?? null); } catch { return null; } };
const hayCambios = () => !!props.form && base.value !== null && instantanea() !== base.value;

function destino() {
    return urlConParametros(route('v2.consultations.create-documento'), window.location.search);
}

function ir() {
    if (hayCambios() && !window.confirm(tr('Lo que capturaste aquí (textos, signos, alergias y lo demás) no pasa a la pantalla nueva. ¿Abrirla de todos modos?'))) return;
    redirigiendo.value = true;
    router.visit(destino(), {
        replace: true,
        onFinish: () => { redirigiendo.value = false; },
    });
}

function probar() {
    if (hayCambios() && !window.confirm(tr('Lo que capturaste aquí (textos, signos, alergias y lo demás) no pasa a la pantalla nueva. ¿Abrirla de todos modos?'))) return;
    guardarPreferencia(almacen('localStorage'), userId.value, true);
    debeRedirigir(almacen('sessionStorage'));
    redirigiendo.value = true;
    router.visit(destino(), { replace: true, onFinish: () => { redirigiendo.value = false; } });
}

function quedarme() {
    guardarPreferencia(almacen('localStorage'), userId.value, false);
    activa.value = false;
    rebote.value = false;
}

onMounted(async () => {
    // Lo que la pantalla de hoy llena sola al abrir (servicio, «niega alergias», precarga) no cuenta como cambio.
    await nextTick();
    await nextTick();
    base.value = instantanea();
    try {
        const { data } = await axios.get(route('v2.consultations.create-documento.disponible'), { headers: { Accept: 'application/json' } });
        disponible.value = data?.activa === true;
    } catch {
        disponible.value = false; // sin respuesta, la pantalla de hoy sigue sola
    }
    if (!disponible.value) return;
    activa.value = leerPreferencia(almacen('localStorage'), userId.value);
    if (!activa.value) return;
    // Si el médico ya empezó a capturar mientras llegaba la respuesta, no se le cambia la pantalla sin preguntar.
    conCambios.value = hayCambios();
    if (!conCambios.value && debeRedirigir(almacen('sessionStorage'))) ir();
    else rebote.value = true;
});
</script>

<template>
    <div v-if="disponible && rebote" class="pcn" role="status">
        <v-icon icon="mdi-information-outline" size="18" class="pcn__i" />
        <span>{{ conCambios ? 'Tienes activada la pantalla nueva de consulta.' : 'Estás en la pantalla anterior de consulta.' }}</span>
        <v-btn variant="text" color="primary" size="small" @click="ir">Volver a la nueva</v-btn>
        <v-btn variant="text" size="small" @click="quedarme">Quedarme en esta</v-btn>
    </div>
    <div v-else-if="disponible && !activa" class="pcn">
        <v-icon icon="mdi-file-document-edit-outline" size="18" class="pcn__i" />
        <span>Hay una pantalla nueva de consulta en prueba: la nota como documento.</span>
        <v-btn variant="text" color="primary" size="small" @click="probar">Probar la nueva pantalla de consulta</v-btn>
    </div>

    <v-overlay :model-value="redirigiendo" persistent class="align-center justify-center" scrim="surface">
        <div class="pcn__abriendo" role="status">
            <v-progress-circular indeterminate color="primary" size="28" width="3" />
            <span>Abriendo la pantalla nueva de consulta…</span>
        </div>
    </v-overlay>
</template>

<style scoped>
.pcn {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 10px;
    padding: 6px 4px;
    font-size: 13.5px;
    color: rgba(var(--v-theme-on-surface), .7);
}
.pcn__i { color: rgb(var(--v-theme-primary)); }
.pcn :deep(.v-btn) { text-transform: none; letter-spacing: 0; }
.pcn__abriendo { display: flex; align-items: center; gap: 12px; font-size: 15px; color: rgb(var(--v-theme-on-surface)); }
</style>

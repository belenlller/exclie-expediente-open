<script setup>
import { fechaCorta } from './consultaDocumento.js';

// Aviso en la propia pantalla cuando no se guardó: errores de validación por apartado, o sesión vencida, red caída
// o error del servidor con «Reintentar». Lo escrito nunca se pierde: el aviso solo describe y ofrece el paso.
// Si la consulta ya quedó guardada (el servidor la aceptó o se reconoce en el expediente), lo dice y ofrece abrirla;
// desde aquí ya no se puede guardar otra.
defineProps({
    errores: { type: Array, default: () => [] }, // resumenErrores()
    fallo: { type: Object, default: null }, // { tipo, status, mensaje }
    reintentando: { type: Boolean, default: false },
    nota: { type: String, default: '' },
    // { id, porBusqueda, consulta }: porBusqueda = se reconoció en el expediente tras un error o un corte.
    guardada: { type: Object, default: null },
});
const emit = defineEmits(['ir', 'reintentar', 'iniciar-sesion', 'abrir-guardada']);
</script>

<template>
    <div v-if="errores.length || fallo || guardada" class="cd-aviso" :class="{ 'cd-aviso--guardada': guardada }" role="alert" tabindex="-1">
        <template v-if="guardada">
            <p class="cd-aviso__t">Esta consulta ya se guardó</p>
            <p v-if="guardada.porBusqueda">
                El servidor no confirmó el guardado, pero la consulta ya está en el expediente con la misma fecha, hora,
                motivo y signos<span v-if="guardada.consulta?.consulted_at"> ({{ fechaCorta(guardada.consulta.consulted_at, { conHora: true }) }})</span>.
                Para que no quede duplicada, ya no se puede guardar otra vez desde aquí.
            </p>
            <p v-else>
                El servidor la guardó, pero no se pudo abrir. Para que no quede duplicada, ya no se puede guardar otra
                vez desde aquí.
            </p>
            <div class="cd-aviso__acc">
                <v-btn color="primary" variant="flat" @click="emit('abrir-guardada', guardada.id)">Abrir la consulta guardada</v-btn>
            </div>
        </template>
        <template v-else-if="fallo">
            <p class="cd-aviso__t">No se guardó</p>
            <p>{{ fallo.mensaje }}</p>
            <p v-if="nota" class="cd-aviso__nota">{{ nota }}</p>
            <div class="cd-aviso__acc">
                <v-btn color="primary" variant="flat" :loading="reintentando" @click="emit('reintentar')">Reintentar</v-btn>
                <v-btn v-if="fallo.tipo === 'sesion'" variant="text" prepend-icon="mdi-open-in-new" @click="emit('iniciar-sesion')">
                    Iniciar sesión en otra pestaña
                </v-btn>
            </div>
        </template>
        <template v-else>
            <p class="cd-aviso__t">No se guardó: revisa {{ errores.length === 1 ? 'este dato' : `estos ${errores.length} datos` }}</p>
            <ul>
                <li v-for="e in errores" :key="e.clave">
                    <button type="button" @click="emit('ir', e.apartado)"><b>{{ e.etiqueta }}:</b> {{ e.mensaje }}</button>
                </li>
            </ul>
        </template>
    </div>
</template>

<style scoped>
.cd-aviso {
    margin: 0 0 18px;
    padding: 14px 16px;
    border-radius: 14px;
    background: var(--cd-alerta-suave);
    color: var(--cd-alerta-tinta);
    outline: none;
    animation: cd-entrar 240ms cubic-bezier(.2, .7, .2, 1);
}
.cd-aviso--guardada { background: var(--cd-acento-suave); color: var(--cd-tinta); }
.cd-aviso p { margin: 0 0 8px; font-size: 14.5px; }
.cd-aviso__t { font-weight: 650; }
.cd-aviso__nota { font-size: 13px !important; opacity: .9; }
.cd-aviso ul { margin: 0; padding: 0; list-style: none; }
.cd-aviso li button { padding: 3px 0; text-align: left; color: inherit; font-size: 14px; text-decoration: underline; text-underline-offset: 3px; }
.cd-aviso li button:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; border-radius: 4px; }
.cd-aviso__acc { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 4px; }
@keyframes cd-entrar { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) { .cd-aviso { animation: none; } }
</style>

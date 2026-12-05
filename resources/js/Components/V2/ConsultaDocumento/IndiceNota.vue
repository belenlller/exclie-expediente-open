<script setup>
import AroAvance from './AroAvance.vue';

// Índice de la nota: un punto que se llena cuando el apartado tiene contenido, y el aro de los esenciales.
// Los esenciales que faltan se nombran aquí mismo: sustituye al aviso que hoy sale al guardar.
defineProps({
    apartados: { type: Array, required: true }, // [{ id, etiqueta, lleno, esencialFaltante }]
    avance: { type: Object, required: true }, // avanceEsenciales()
});
const emit = defineEmits(['ir', 'pantalla-anterior']);
</script>

<template>
    <nav class="cd-indice" aria-label="Apartados de la nota">
        <div v-if="avance.aplica" class="cd-indice__avance">
            <AroAvance :hechos="avance.hechos.length" :total="avance.total" />
            <span>esenciales</span>
        </div>
        <ul class="cd-indice__lista">
            <li v-for="a in apartados" :key="a.id">
                <button
                    type="button"
                    :class="{ 'is-lleno': a.lleno, 'is-falta': a.esencialFaltante }"
                    @click="emit('ir', a.id)"
                >
                    <span class="cd-indice__punto" aria-hidden="true" />
                    <span>{{ a.etiqueta }}</span>
                    <span v-if="a.lleno" class="cd-sr">, con contenido</span>
                    <span v-else-if="a.esencialFaltante" class="cd-sr">, esencial sin llenar</span>
                </button>
            </li>
        </ul>
        <p v-if="avance.aplica && avance.faltan.length" class="cd-indice__faltan">
            Falta {{ avance.faltan.map((f) => f.etiqueta.toLowerCase()).join(', ') }}. Puedes guardar así.
        </p>
        <slot />
        <button type="button" class="cd-indice__anterior" @click="emit('pantalla-anterior')">Volver a la pantalla anterior</button>
    </nav>
</template>

<style scoped>
.cd-indice__avance { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; color: var(--cd-suave); font-size: 13px; }
.cd-indice__lista { list-style: none; margin: 0; padding: 0; }
.cd-indice__lista button {
    display: flex;
    align-items: center;
    gap: 9px;
    width: 100%;
    padding: 5px 0;
    text-align: left;
    color: var(--cd-suave);
    font-size: 14px;
    transition: color var(--cd-mov);
}
.cd-indice__lista button:hover,
.cd-indice__lista button.is-lleno { color: var(--cd-tinta); }
.cd-indice__lista button:focus-visible { outline: 2px solid var(--cd-acento); outline-offset: 2px; border-radius: 6px; }
.cd-indice__punto {
    flex: none;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    border: 1.5px solid var(--cd-punto);
    transition: background var(--cd-mov), border-color var(--cd-mov);
}
.is-lleno .cd-indice__punto { background: var(--cd-acento); border-color: var(--cd-acento); }
.is-falta .cd-indice__punto { border-color: var(--cd-acento); }
.cd-indice__faltan { margin: 12px 0 0; font-size: 12.5px; line-height: 1.4; color: var(--cd-suave); }
.cd-indice__anterior {
    display: block;
    margin-top: 22px;
    padding: 4px 0;
    font-size: 12.5px;
    color: var(--cd-tenue);
    text-align: left;
    text-decoration: underline;
    text-underline-offset: 3px;
}
.cd-indice__anterior:hover { color: var(--cd-tinta); }
.cd-indice__anterior:focus-visible { outline: 2px solid var(--cd-acento); outline-offset: 2px; border-radius: 4px; }
.cd-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
</style>

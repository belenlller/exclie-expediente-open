<script setup>
/**
 * «Agregar al expediente»: la única entrada para crear lo que el paciente todavía no tiene.
 * Dos grupos (estudios y archivos; herramientas). Cada opción abre el flujo que ya existía para ese
 * tipo: esta hoja solo elige el tipo (Show.vue abre el formulario con el archivo ya puesto). Si se
 * suelta un archivo, propone el tipo por su extensión: ZIP es estudio de imagen; BDF, EDF y demás
 * registros, bioseñales; PDF o imagen se pregunta una vez. Las fotos clínicas no se aceptan por arrastre:
 * su cargador (el de la consulta) no recibe un archivo de fuera, así que se pide abrir «Foto o video».
 * Una liga pegada pregunta si es visor de imagen o resultado.
 */
import { ref, computed, watch } from 'vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    // [{ key, grupo: 'estudios'|'herramientas', titulo, detalle, ya, deshabilitado, motivo }]
    opciones: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:modelValue', 'elegir'])

const BIOSENALES = ['edf', 'bdf', 'eeg', 'ecg', 'gdf', 'vhdr', 'data', 'lay', 'cnt', 'set', 'snirf']
const IMAGENES = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif']
const RESULTADO = ['pdf', 'jpg', 'jpeg', 'png']

const sobre = ref(false)
const pregunta = ref(null) // { titulo, archivo?, liga?, opciones: [key] }
const liga = ref('')
const aviso = ref('')
const entrada = ref(null)

watch(() => props.modelValue, (abierta) => {
    if (abierta) {
        pregunta.value = null
        liga.value = ''
        aviso.value = ''
    }
})

const grupos = computed(() => [
    { key: 'estudios', titulo: tr('Estudios y archivos'), items: props.opciones.filter((o) => o.grupo === 'estudios') },
    { key: 'herramientas', titulo: tr('Herramientas'), items: props.opciones.filter((o) => o.grupo === 'herramientas') },
].filter((g) => g.items.length))

function disponible(key) {
    const o = props.opciones.find((x) => x.key === key)
    return o && !o.deshabilitado
}

function cerrar() {
    emit('update:modelValue', false)
}

function elegir(key, extra = {}) {
    if (!disponible(key)) return
    emit('elegir', key, extra)
}

function recibirArchivo(archivo) {
    if (!archivo) return
    aviso.value = ''
    const ext = (archivo.name.split('.').pop() || '').toLowerCase()
    if (ext === 'zip') {
        elegir('imagen', { archivo, reconocido: tr('Reconocido como estudio de imagen.') })
        return
    }
    if (BIOSENALES.includes(ext)) {
        elegir('biosenales', { archivo, reconocido: tr('Reconocido como registro de bioseñales.') })
        return
    }
    const fotoNota = IMAGENES.includes(ext) && disponible('foto')
        ? tr('Si es una foto clínica, abre «Foto o video»: ahí eliges la consulta y el archivo.')
        : ''
    // PDF o imagen: se pregunta una vez qué es.
    if (RESULTADO.includes(ext) && disponible('resultado')) {
        pregunta.value = { titulo: tr`¿Qué es «${archivo.name}»?`, archivo, opciones: ['resultado'], nota: fotoNota }
    } else if (fotoNota) {
        aviso.value = fotoNota
    } else {
        aviso.value = tr`No reconocí «${archivo.name}». Elige abajo qué vas a agregar.`
    }
}

function alSoltar(ev) {
    sobre.value = false
    recibirArchivo(ev.dataTransfer?.files?.[0])
}

function alElegirArchivo(ev) {
    recibirArchivo(ev.target.files?.[0])
    ev.target.value = ''
}

function usarLiga() {
    const url = liga.value.trim()
    if (!/^https?:\/\//i.test(url)) {
        aviso.value = tr('Pega una liga completa, que empiece con https://')
        return
    }
    aviso.value = ''
    const posibles = ['imagen', 'resultado'].filter(disponible)
    pregunta.value = { titulo: tr('¿Qué es esta liga?'), liga: url, opciones: posibles }
}

const TEXTO_PREGUNTA = {
    resultado: tr('Resultado de laboratorio'),
    imagen: tr('Estudio de imagen (liga del visor)'),
}

function responder(key) {
    const p = pregunta.value
    pregunta.value = null
    elegir(key, p.archivo ? { archivo: p.archivo } : { liga: p.liga })
}
</script>

<template>
    <v-dialog :model-value="modelValue" max-width="600" scrollable @update:model-value="emit('update:modelValue', $event)">
        <v-card rounded="xl" class="agregar">
            <v-card-text class="pa-6">
                <div class="d-flex align-start mb-1">
                    <h3 id="agregar-titulo" class="agregar__titulo">Agregar al expediente</h3>
                    <v-spacer />
                    <v-btn icon="mdi-close" variant="text" size="small" aria-label="Cerrar" class="mt-n2 mr-n2" @click="cerrar" />
                </div>
                <p class="agregar__nota">
                    Suelta el archivo o pega la liga y Exclie propone qué es. La pestaña aparece sola en cuanto el paciente tiene algo ahí.
                </p>

                <div
                    class="suelta"
                    :class="{ 'suelta--sobre': sobre }"
                    role="button"
                    tabindex="0"
                    aria-label="Elegir un archivo o soltarlo aquí"
                    @click="entrada?.click()"
                    @keydown.enter.prevent="entrada?.click()"
                    @keydown.space.prevent="entrada?.click()"
                    @dragover.prevent="sobre = true"
                    @dragleave.prevent="sobre = false"
                    @drop.prevent="alSoltar"
                >
                    <b>Arrastra aquí un archivo</b>
                    <span>PDF, imagen, ZIP de DICOM o registro de bioseñales</span>
                    <input ref="entrada" type="file" class="d-none" @change="alElegirArchivo">
                </div>
                <form class="liga" @submit.prevent="usarLiga">
                    <input v-model="liga" type="url" inputmode="url" placeholder="o pega una liga (visor de imagen o resultado)" aria-label="Pegar una liga">
                    <v-btn type="submit" variant="text" color="primary" size="small" class="text-none" :disabled="!liga.trim()">Usar liga</v-btn>
                </form>

                <v-expand-transition>
                    <div v-if="pregunta" class="pregunta" role="group" :aria-label="pregunta.titulo">
                        <b>{{ pregunta.titulo }}</b>
                        <small v-if="pregunta.nota" class="d-block mt-1">{{ pregunta.nota }}</small>
                        <div class="d-flex flex-wrap ga-2 mt-2">
                            <v-btn
                                v-for="k in pregunta.opciones"
                                :key="k"
                                variant="tonal"
                                color="primary"
                                class="text-none"
                                @click="responder(k)"
                            >{{ TEXTO_PREGUNTA[k] }}</v-btn>
                            <v-btn variant="text" class="text-none" @click="pregunta = null">Cancelar</v-btn>
                        </div>
                    </div>
                </v-expand-transition>
                <p v-if="aviso" class="agregar__aviso" role="status">{{ aviso }}</p>

                <section v-for="g in grupos" :key="g.key">
                    <h4 class="grupo">{{ g.titulo }}</h4>
                    <div class="tipos">
                        <button
                            v-for="o in g.items"
                            :key="o.key"
                            type="button"
                            class="tipo"
                            :disabled="o.deshabilitado"
                            :data-test="`agregar-${o.key}`"
                            @click="elegir(o.key)"
                        >
                            <span class="tipo__texto">
                                <b>{{ o.titulo }}</b>
                                <small>{{ o.deshabilitado && o.motivo ? o.motivo : o.detalle }}</small>
                            </span>
                            <span v-if="o.ya" class="tipo__ya">ya tiene</span>
                        </button>
                    </div>
                </section>
            </v-card-text>
        </v-card>
    </v-dialog>
</template>

<style scoped>
.agregar { --linea: rgb(var(--v-theme-outline-variant)); --suave: rgba(var(--v-theme-on-surface), 0.66); }
.agregar__titulo { margin: 0; font-size: 20px; letter-spacing: -0.01em; }
.agregar__nota { margin: 0 0 16px; color: var(--suave); }
.agregar__aviso { margin: 10px 0 0; color: var(--suave); font-size: 14px; }
.suelta {
    display: grid; place-items: center; text-align: center; gap: 4px; width: 100%; padding: 22px; cursor: pointer;
    border: 1.5px dashed var(--linea); border-radius: 16px; color: var(--suave); transition: border-color 200ms, background-color 200ms;
}
.suelta b { color: rgb(var(--v-theme-on-surface)); }
.suelta:hover, .suelta--sobre { border-color: rgb(var(--v-theme-primary)); background: rgb(var(--v-theme-primary-container)); }
.suelta:focus-visible, .tipo:focus-visible { outline: 2px solid rgb(var(--v-theme-primary)); outline-offset: 2px; }
.liga { display: flex; align-items: center; gap: 8px; margin-top: 8px; padding: 4px 4px 4px 14px; border-radius: 999px; background: rgba(var(--v-theme-on-surface), 0.05); }
.liga input { flex: 1; min-width: 0; border: 0; outline: 0; background: transparent; color: rgb(var(--v-theme-on-surface)); font: inherit; padding: 6px 0; }
.liga input::placeholder { color: rgba(var(--v-theme-on-surface), 0.45); }
.pregunta { margin-top: 12px; padding: 12px 14px; border-radius: 14px; background: rgb(var(--v-theme-primary-container)); color: rgb(var(--v-theme-on-primary-container)); }
.grupo { font-size: 12px; letter-spacing: 0.06em; text-transform: uppercase; color: rgba(var(--v-theme-on-surface), 0.5); margin: 18px 0 8px; font-weight: 600; }
.tipos { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.tipo {
    display: flex; gap: 12px; align-items: center; padding: 12px 14px; border: 1px solid var(--linea); border-radius: 14px;
    text-align: left; background: transparent; color: inherit; font: inherit; cursor: pointer; transition: border-color 200ms, background-color 200ms, transform 120ms;
}
.tipo:hover:not(:disabled) { border-color: rgb(var(--v-theme-primary)); background: rgba(var(--v-theme-primary), 0.04); }
.tipo:active:not(:disabled) { transform: scale(0.98); }
.tipo:disabled { cursor: not-allowed; opacity: 0.55; }
.tipo__texto { min-width: 0; }
.tipo__texto small { display: block; color: var(--suave); }
.tipo__ya { margin-left: auto; font-size: 12px; color: rgba(var(--v-theme-on-surface), 0.5); white-space: nowrap; }
@media (max-width: 560px) { .tipos { grid-template-columns: 1fr; } }
@media (prefers-reduced-motion: reduce) {
    .agregar * { transition: none !important; }
}
</style>

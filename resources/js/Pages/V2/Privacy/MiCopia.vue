<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

defineOptions({ layout: LayoutV2 });

const props = defineProps({
    alcance: { type: Object, default: null },
    copias: { type: Array, default: () => [] },
    limites: { type: Object, default: () => ({}) },
});

const page = usePage();
const aviso = computed(() => page.props.flash?.success || null);

// La contraseña vive solo en este formulario: se limpia al enviar y no se guarda en el historial del navegador.
const form = useForm({ password: '', password_confirmation: '', consent: false, parte: 1 });
const mostrar = ref(false);
const generada = ref('');

// Clave aleatoria (unos 99 bits) que el médico anota: un paquete cifrado se puede atacar fuera de línea sin límite de
// intentos. Se genera en el navegador con crypto.getRandomValues y no viaja hasta que se pide la copia.
function generarClave() {
    const alfabeto = '23456789abcdefghjkmnpqrstuvwxyz';
    const azar = new Uint32Array(20);
    window.crypto.getRandomValues(azar);
    let clave = '';
    azar.forEach((n, i) => {
        clave += alfabeto[n % alfabeto.length];
        if (i % 4 === 3 && i < 19) clave += '-';
    });
    if (!/[a-z]/.test(clave) || !/\d/.test(clave)) return generarClave();
    form.password = clave;
    form.password_confirmation = clave;
    generada.value = clave;
    mostrar.value = true;
}

const minimo = computed(() => props.limites.contrasena_minimo || 16);
const reglas = computed(() => [
    { ok: form.password.length >= minimo.value, texto: tr`Al menos ${minimo.value} caracteres` },
    { ok: /[A-Za-zÁÉÍÓÚÑáéíóúñ]/.test(form.password) && /\d/.test(form.password), texto: tr('Letras y números') },
    { ok: form.password !== '' && form.password === form.password_confirmation, texto: tr('Las dos coinciden') },
]);

const activa = computed(() => props.copias.find((c) => c.estado === 'pending' || c.estado === 'building') || null);
const lista = computed(() => props.copias.find((c) => c.descargable) || null);
const historial = computed(() => props.copias.filter((c) => c !== activa.value && c !== lista.value));
const puedePedir = computed(() => Boolean(props.alcance) && !activa.value);

// Copia por partes: si la última que no falló salió como parte k de N (k < N), lo siguiente es la parte k + 1
// (el servidor la arma a partir del último paciente de la parte k).
const siguiente = computed(() => {
    const ultima = props.copias.find((c) => c.estado !== 'failed');
    if (!ultima || ultima.estado === 'pending' || ultima.estado === 'building') return null;
    return ultima.partes > 1 && ultima.parte < ultima.partes ? { parte: ultima.parte + 1, partes: ultima.partes } : null;
});
watch(siguiente, (s) => { form.parte = s ? s.parte : 1; }, { immediate: true });
const parteTexto = (c) => (c.partes > 1 ? tr`Parte ${c.parte} de ${c.partes}` : '');

function pedir() {
    form.post(route('v2.copia-completa.store'), {
        preserveScroll: true,
        onFinish: () => form.reset('password', 'password_confirmation'),
        onSuccess: () => { form.reset(); generada.value = ''; },
    });
}

// Mientras se arma, refresca solo la lista de copias.
let reloj = null;
function vigilar() {
    clearInterval(reloj);
    reloj = activa.value ? setInterval(() => router.reload({ only: ['copias'] }), 4000) : null;
}
onMounted(vigilar);
watch(() => Boolean(activa.value), vigilar);
onBeforeUnmount(() => clearInterval(reloj));

const porBorrar = ref(null);
const borrando = ref(false);
function borrar() {
    if (!porBorrar.value) return;
    borrando.value = true;
    router.delete(route('v2.copia-completa.destroy', porBorrar.value.uuid), {
        preserveScroll: true,
        onFinish: () => { borrando.value = false; porBorrar.value = null; },
    });
}

const formato = new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
const fecha = (iso) => (iso ? formato.format(new Date(iso)) : '—');

function fase(c) {
    if (c.estado === 'pending') return tr('En la fila; empieza en unos momentos.');
    if (c.fase === 'contando') return tr('Contando pacientes y archivos.');
    if (c.fase === 'pacientes') return tr`Escribiendo expedientes: ${c.pacientes_listos} de ${c.pacientes} pacientes.`;
    if (c.fase === 'cifrando') return tr('Cifrando el paquete con tu contraseña.');
    return tr('Preparando.');
}

const colorEstado = { ready: 'success', building: 'primary', pending: 'primary', failed: 'error', expired: undefined, deleted: undefined };
const iconoEstado = { ready: 'mdi-check-circle-outline', building: 'mdi-progress-clock', pending: 'mdi-progress-clock', failed: 'mdi-alert-circle-outline', expired: 'mdi-timer-off-outline', deleted: 'mdi-delete-outline' };

const incluye = [
    tr('Datos, antecedentes y alergias'), tr('Consultas con diagnósticos, recetas y órdenes'), tr('Notas aclaratorias y versiones'),
    tr('Resultados con sus archivos'), tr('Fotos, multimedia y bioseñales'), tr('Estudios de imagen'), tr('Documentos firmados y consentimientos'),
    tr('Citas y recibos'), tr('Bitácora de accesos'),
];
</script>

<template>
  <Head title="Mi copia" />

  <v-container class="py-4 py-md-8" style="max-width: 880px">
    <div class="mb-6">
      <h1 class="text-h5 font-weight-bold mb-1">Mi copia</h1>
      <p class="text-body-2 text-medium-emphasis mb-0">
        Una copia completa y cifrada de tu expediente para guardarla en tu equipo. Se abre sin Exclie y sin internet.
      </p>
    </div>

    <v-alert v-if="aviso" type="success" variant="tonal" density="comfortable" class="mb-4" closable>{{ aviso }}</v-alert>
    <v-alert v-if="form.errors.export" type="warning" variant="tonal" density="comfortable" class="mb-4">{{ form.errors.export }}</v-alert>

    <!-- Copia en preparación -->
    <v-card v-if="activa" variant="flat" class="mb-4" data-prueba="copia-activa">
      <v-card-text>
        <div class="d-flex align-center ga-3 mb-3">
          <v-progress-circular indeterminate size="22" width="2" color="primary" />
          <div>
            <div class="text-subtitle-1 font-weight-bold">Preparando tu copia<span v-if="parteTexto(activa)" class="font-weight-regular text-medium-emphasis"> · {{ parteTexto(activa) }}</span></div>
            <div class="text-body-2 text-medium-emphasis">{{ fase(activa) }}</div>
          </div>
        </div>
        <v-progress-linear :model-value="activa.avance" color="primary" height="8" rounded />
        <p class="text-caption text-medium-emphasis mt-2 mb-0">
          {{ activa.avance }} % · Puedes cerrar esta página: la copia se sigue preparando y aquí aparece cuando esté lista.
        </p>
      </v-card-text>
    </v-card>

    <!-- Copia lista -->
    <v-card v-if="lista" variant="flat" class="mb-4" style="border-color: rgb(var(--v-theme-primary))" data-prueba="copia-lista">
      <v-card-text>
        <div class="d-flex align-start ga-3 flex-wrap">
          <v-icon icon="mdi-folder-lock-outline" color="primary" size="32" class="mt-1" />
          <div class="flex-grow-1" style="min-width: 220px">
            <div class="text-subtitle-1 font-weight-bold">Tu copia está lista<span v-if="parteTexto(lista)" class="font-weight-regular text-medium-emphasis"> · {{ parteTexto(lista) }}</span></div>
            <div class="text-body-2 text-medium-emphasis">
              {{ lista.pacientes }} pacientes · {{ lista.archivos }} archivos · {{ lista.tamano }}
            </div>
            <div class="text-body-2 text-medium-emphasis">
              Disponible hasta el {{ fecha(lista.caduca) }}; después se borra del servidor.
              <span v-if="lista.descargas">La has descargado {{ lista.descargas }} {{ lista.descargas === 1 ? 'vez' : 'veces' }}.</span>
            </div>
            <div v-if="lista.archivos_faltantes" class="text-body-2 text-warning mt-1">
              {{ lista.archivos_faltantes }} archivos registrados ya no estaban en el servidor; la copia los lista con su motivo.
            </div>
          </div>
        </div>
        <div class="d-flex flex-wrap ga-2 mt-4">
          <v-btn color="primary" prepend-icon="mdi-download" :href="lista.url_descarga">Descargar</v-btn>
          <v-btn variant="text" prepend-icon="mdi-delete-outline" @click="porBorrar = lista">Borrar del servidor</v-btn>
        </div>
      </v-card-text>
    </v-card>

    <!-- Pedir -->
    <v-card variant="flat" class="mb-4">
      <v-card-text>
        <div class="text-subtitle-1 font-weight-bold mb-1">Pedir una copia</div>
        <template v-if="alcance">
          <p class="text-body-2 text-medium-emphasis mb-3">
            Incluye {{ alcance.descripcion.charAt(0).toLowerCase() + alcance.descripcion.slice(1) }}, con todo lo que ves de ellos en Exclie:
          </p>
          <div class="d-flex flex-wrap ga-2 mb-4">
            <v-chip v-for="i in incluye" :key="i" size="small" variant="tonal">{{ i }}</v-chip>
          </div>

          <v-alert v-if="siguiente" type="info" variant="tonal" density="comfortable" class="mb-4" data-prueba="siguiente-parte">
            Tu expediente es grande y sale en {{ siguiente.partes }} partes. Cuando tengas descargada la anterior, pide la parte
            {{ siguiente.parte }}; si necesitas espacio, borra la anterior del servidor. Puedes usar la misma contraseña o una nueva.
          </v-alert>
          <v-form @submit.prevent="pedir">
            <v-row dense>
              <v-col cols="12" sm="6">
                <v-text-field
                  v-model="form.password"
                  :type="mostrar ? 'text' : 'password'"
                  label="Contraseña para cifrar la copia"
                  autocomplete="new-password"
                  :append-inner-icon="mostrar ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
                  :error-messages="form.errors.password"
                  :disabled="!puedePedir"
                  @click:append-inner="mostrar = !mostrar"
                />
              </v-col>
              <v-col cols="12" sm="6">
                <v-text-field
                  v-model="form.password_confirmation"
                  :type="mostrar ? 'text' : 'password'"
                  label="Escríbela otra vez"
                  autocomplete="new-password"
                  :error-messages="form.errors.password_confirmation"
                  :disabled="!puedePedir"
                />
              </v-col>
            </v-row>
            <div class="d-flex flex-wrap ga-4 mb-2 text-body-2">
              <span v-for="r in reglas" :key="r.texto" :class="r.ok ? 'text-success' : 'text-medium-emphasis'">
                <v-icon :icon="r.ok ? 'mdi-check-circle' : 'mdi-circle-outline'" size="16" class="mr-1" />{{ r.texto }}
              </span>
            </div>
            <div class="d-flex flex-wrap align-center ga-2 mb-2">
              <v-btn variant="tonal" size="small" prepend-icon="mdi-dice-multiple-outline" :disabled="!puedePedir" @click="generarClave">Generar una por mí</v-btn>
              <span class="text-body-2 text-medium-emphasis">Mínimo {{ minimo }} caracteres y distinta a la de tu cuenta de Exclie.</span>
            </div>
            <v-alert v-if="generada" type="info" variant="tonal" density="compact" class="mb-2" data-prueba="clave-generada">
              Anótala ahora en un lugar seguro: <strong class="text-no-wrap">{{ generada }}</strong>. Exclie no la guarda.
            </v-alert>
            <v-checkbox
              v-model="form.consent"
              :disabled="!puedePedir"
              :error-messages="form.errors.consent"
              density="compact"
              hide-details="auto"
              label="Entiendo que Exclie no guarda esta contraseña: si la olvido, la copia no se puede abrir y tendré que pedir otra."
            />
            <v-btn
              type="submit"
              color="primary"
              class="mt-3"
              prepend-icon="mdi-shield-lock-outline"
              :loading="form.processing"
              :disabled="!puedePedir || !form.consent || !reglas.every((r) => r.ok)"
            >
              {{ siguiente ? `Preparar la parte ${siguiente.parte}` : 'Preparar mi copia' }}
            </v-btn>
            <p class="text-caption text-medium-emphasis mt-2 mb-0">
              Se prepara en segundo plano; puede tardar varios minutos si tienes muchos archivos. El enlace de descarga
              vive {{ limites.horas_enlace }} horas y solo funciona con tu sesión. Tope por copia: {{ limites.tope_paquete }}.
            </p>
          </v-form>
        </template>
        <v-alert v-else type="info" variant="tonal" density="comfortable">
          La copia completa la pide el médico titular de sus pacientes o el administrador del establecimiento. Tu cuenta no tiene ese papel.
        </v-alert>
      </v-card-text>
    </v-card>

    <!-- Cómo abrirla -->
    <v-expansion-panels variant="accordion" class="mb-4">
      <v-expansion-panel title="Cómo abrir la copia">
        <v-expansion-panel-text>
          <p class="text-body-2 mb-2">Es un ZIP cifrado con AES-256. Primero se descomprime con tu contraseña y luego se abre <code>index.html</code> con cualquier navegador.</p>
          <p class="text-body-2 mb-1"><strong>Windows:</strong> con 7-Zip (gratuito): clic derecho &gt; 7-Zip &gt; Extraer, y escribe la contraseña. El Explorador de Windows no abre ZIP con AES-256.</p>
          <p class="text-body-2 mb-1"><strong>Mac:</strong> en Terminal, <code>tar -xf</code> seguido del nombre del archivo (pide la contraseña), o con Keka o The Unarchiver. El doble clic del Finder no lo abre.</p>
          <p class="text-body-2 mb-0"><strong>Linux:</strong> <code>7z x</code> o <code>bsdtar -xf</code> seguido del nombre del archivo.</p>
        </v-expansion-panel-text>
      </v-expansion-panel>
    </v-expansion-panels>

    <!-- Historial -->
    <div v-if="historial.length">
      <div class="text-overline text-medium-emphasis mb-1">Copias anteriores</div>
      <v-card variant="flat">
        <v-list bg-color="transparent" lines="two">
          <v-list-item v-for="c in historial" :key="c.uuid" :title="`Pedida el ${fecha(c.pedida)}`">
            <template #prepend>
              <v-icon :icon="iconoEstado[c.estado] || 'mdi-file-outline'" :color="colorEstado[c.estado]" />
            </template>
            <v-list-item-subtitle class="text-wrap">
              <template v-if="parteTexto(c)">{{ parteTexto(c) }} · </template>{{ c.estado_legible }}<template v-if="c.tamano"> · {{ c.tamano }}</template>
              <template v-if="c.descargas"> · {{ c.descargas }} {{ c.descargas === 1 ? 'descarga' : 'descargas' }}</template>
              <template v-if="c.error"> · {{ c.error }}</template>
            </v-list-item-subtitle>
          </v-list-item>
        </v-list>
      </v-card>
    </div>

    <v-dialog :model-value="Boolean(porBorrar)" max-width="440" @update:model-value="(v) => { if (!v) porBorrar = null; }">
      <v-card>
        <v-card-title class="text-h6">¿Borrar la copia del servidor?</v-card-title>
        <v-card-text class="text-body-2">
          Si ya la descargaste, la que tienes en tu equipo sigue siendo tuya. Para tener otra copia en el servidor tendrás que pedirla de nuevo.
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="porBorrar = null">Cancelar</v-btn>
          <v-btn color="error" variant="tonal" :loading="borrando" @click="borrar">Borrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-container>
</template>

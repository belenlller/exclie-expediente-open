<script setup>
import { ref, computed, nextTick, onMounted } from 'vue';
import axios from 'axios';
import { debounce } from 'lodash';
import { useLocale } from '@/composables/useLocale';

const { tr, trEn } = useLocale();

const props = defineProps({
    modelValue: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:modelValue']);

const searchQuery = ref('');
const searchResults = ref([]);
const isSearching = ref(false);

// Computed selected diagnoses
const selectedDiagnoses = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

// Sugerencias CIE de la IA cuando el buscador no encuentra nada (se muestran ANTES de
// "Guardar como personal"; auditoría calidad 2026-10-02).
const aiSuggestions = ref([]);
const aiLoading = ref(false);

const fetchAiSuggestions = debounce(async (val) => {
    if (!val || val.length < 4) {
        aiSuggestions.value = [];
        return;
    }
    aiLoading.value = true;
    try {
        const { data } = await axios.post(route('clinical.medical-catalogs.suggest-codes'), { text: val });
        aiSuggestions.value = Array.isArray(data?.suggestions) ? data.suggestions : [];
    } catch (e) {
        aiSuggestions.value = [];
    } finally {
        aiLoading.value = false;
    }
}, 600);

// "Mis diagnósticos": los que el médico ya usó, del más usado al menos usado. Salen como accesos
// rápidos y primero en la búsqueda (una médica usuaria, 2026-10-20: el secundario "de mis diagnósticos,
// no de los del CIE-10"). Ya traen código; no son personales sin código.
const myDiagnoses = ref([]);
onMounted(async () => {
    try {
        const { data } = await axios.get(route('clinical.medical-catalogs.mine'), { params: { limit: 8 } });
        myDiagnoses.value = Array.isArray(data?.results) ? data.results : [];
    } catch {
        myDiagnoses.value = [];
    }
});
const myQuickPicks = computed(() => myDiagnoses.value.filter((d) => !selectedDiagnoses.value.some((s) => s.id === d.id)));

// Search function with debounce
const searchDiagnoses = debounce(async (val) => {
    if (!val || val.length < 2) {
        searchResults.value = [];
        aiSuggestions.value = [];
        return;
    }

    isSearching.value = true;
    try {
        const [response, mine] = await Promise.all([
            axios.get(route('clinical.medical-catalogs.search'), { params: { q: val, limit: 20 } }),
            axios.get(route('clinical.medical-catalogs.mine'), { params: { q: val, limit: 6 } }).catch(() => ({ data: { results: [] } })),
        ]);
        const mineResults = (mine.data?.results || []).map((d) => ({ ...d, _mine: true }));
        const mineIds = new Set(mineResults.map((d) => d.id));
        searchResults.value = [...mineResults, ...(response.data.results || []).filter((r) => !mineIds.has(r.id))];
    } catch (error) {
        console.error('Error searching diagnoses:', error);
        searchResults.value = [];
    } finally {
        isSearching.value = false;
    }

    if (!searchResults.value.length) {
        fetchAiSuggestions(val);
    } else {
        aiSuggestions.value = [];
    }
}, 300);

// Título del último diagnóstico elegido: Vuetify reescribe el buscador con ese texto justo después
// de elegir; se ignora para que el campo quede vacío y el siguiente diagnóstico no se mezcle con él
// (era la causa de "no puedo agregar un segundo diagnóstico", una médica usuaria, 2026-10-14).
let lastPickedTitle = null;

function onSearchInput(val) {
    if (typeof val !== 'string') return;
    if (lastPickedTitle !== null && val === lastPickedTitle) {
        searchQuery.value = '';
        return;
    }
    lastPickedTitle = null;
    searchQuery.value = val;
    searchDiagnoses(val);
}

// Add diagnosis to selection
function selectDiagnosis(picked) {
    if (!picked) return;
    // Marcas de "Mis diagnósticos" (_mine, uses) no viajan con la consulta.
    const { _mine, uses, ...diagnosis } = picked;
    
    // Check if already selected
    if (!selectedDiagnoses.value.find(d => d.id === diagnosis.id)) {
        selectedDiagnoses.value = [...selectedDiagnoses.value, diagnosis];
    }

    // Clear search (también después del ciclo de Vuetify, que reescribe el texto con el elegido)
    lastPickedTitle = diagnosis.description ?? null;
    searchQuery.value = '';
    searchResults.value = [];
    aiSuggestions.value = [];
    nextTick(() => { searchQuery.value = ''; });
}

// Remove diagnosis from selection
function removeDiagnosis(index) {
    selectedDiagnoses.value = selectedDiagnoses.value.filter((_, i) => i !== index);
}

// El primero de la lista es el diagnóstico principal (SaveConsultationRelationshipsAction marca
// is_primary por posición); los demás son secundarios. "Hacer principal" lo sube al inicio.
function makePrimary(index) {
    if (index <= 0) return;
    const list = [...selectedDiagnoses.value];
    const [item] = list.splice(index, 1);
    selectedDiagnoses.value = [item, ...list];
}

// Crear un dx personal también cuando la búsqueda SÍ trae resultados parecidos pero ninguno es
// el que el médico escribió (antes la opción solo existía con cero resultados: con "cefalea por …"
// siempre salían otras cefaleas y no había forma de crear la suya).
const normalizeDx = (t) => String(t ?? '').trim().toLocaleLowerCase('es-MX').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
const canCreatePersonal = computed(() => {
    const q = normalizeDx(searchQuery.value);
    return q.length >= 3 && searchResults.value.length > 0 && !searchResults.value.some((r) => normalizeDx(r.description) === q);
});

// ── Dx personal con equivalencia CIE (crear / editar) ──
const personalDialog = ref(false);
const personalSaving = ref(false);
const personalErrors = ref({});
const personalForm = ref({ id: null, description: '', mapped_cie10_code: '', mapped_cie11_code: '' });
// Valores al abrir: al editar solo se manda la equivalencia si cambió (en Edit la lista
// viene de la consulta y puede no traer la equivalencia; no hay que borrarla por accidente).
let personalInitial = { mapped_cie10_code: '', mapped_cie11_code: '' };

function openPersonalDialog(existing = null) {
    personalErrors.value = {};
    if (existing) {
        personalForm.value = {
            id: existing.id,
            description: existing.description || '',
            mapped_cie10_code: existing.mapped_cie10_code || '',
            mapped_cie11_code: existing.mapped_cie11_code || '',
        };
    } else {
        // Prellenar la equivalencia con la primera sugerencia de la IA de cada catálogo
        const s10 = aiSuggestions.value.find((s) => s.type === 'CIE10');
        const s11 = aiSuggestions.value.find((s) => s.type === 'CIE11');
        personalForm.value = {
            id: null,
            description: searchQuery.value.trim(),
            mapped_cie10_code: s10?.display_code || '',
            mapped_cie11_code: s11?.display_code || '',
        };
    }
    personalInitial = { mapped_cie10_code: personalForm.value.mapped_cie10_code, mapped_cie11_code: personalForm.value.mapped_cie11_code };
    personalDialog.value = true;

    // Con resultados parecidos no se pidieron sugerencias CIE: se piden ahora y se prellenan
    // solo si el médico no ha escrito una equivalencia.
    if (!existing && !aiSuggestions.value.length && personalForm.value.description.length >= 4) {
        const text = personalForm.value.description;
        axios.post(route('clinical.medical-catalogs.suggest-codes'), { text })
            .then(({ data }) => {
                const list = Array.isArray(data?.suggestions) ? data.suggestions : [];
                if (!personalDialog.value || personalForm.value.id || personalForm.value.description !== text) return;
                aiSuggestions.value = list;
                const s10 = list.find((x) => x.type === 'CIE10');
                const s11 = list.find((x) => x.type === 'CIE11');
                if (!personalForm.value.mapped_cie10_code && s10) personalForm.value.mapped_cie10_code = s10.display_code;
                if (!personalForm.value.mapped_cie11_code && s11) personalForm.value.mapped_cie11_code = s11.display_code;
                personalInitial = { mapped_cie10_code: '', mapped_cie11_code: '' };
            })
            .catch(() => {});
    }
}

async function savePersonalDiagnosis() {
    if (!personalForm.value.description.trim()) return;
    personalSaving.value = true;
    personalErrors.value = {};
    const payload = { description: personalForm.value.description.trim() };
    const mappingChanged = personalForm.value.mapped_cie10_code !== personalInitial.mapped_cie10_code
        || personalForm.value.mapped_cie11_code !== personalInitial.mapped_cie11_code;
    if (!personalForm.value.id || mappingChanged) {
        payload.mapped_cie10_code = personalForm.value.mapped_cie10_code || null;
        payload.mapped_cie11_code = personalForm.value.mapped_cie11_code || null;
    }
    try {
        if (personalForm.value.id) {
            const { data } = await axios.put(route('clinical.medical-catalogs.update', personalForm.value.id), payload);
            selectedDiagnoses.value = selectedDiagnoses.value.map((d) => (d.id === data.catalog.id ? { ...d, ...data.catalog } : d));
        } else {
            const { data } = await axios.post(route('clinical.medical-catalogs.store'), payload);
            selectDiagnosis(data.catalog);
        }
        personalDialog.value = false;
    } catch (error) {
        if (error?.response?.status === 422) {
            personalErrors.value = error.response.data.errors || {};
        } else {
            console.error('Error saving personal diagnosis:', error);
            personalErrors.value = { description: [tr('No se pudo guardar el diagnóstico personal.')] };
        }
    } finally {
        personalSaving.value = false;
    }
}

function mappedLabel(d) {
    return [d.mapped_cie10_code, d.mapped_cie11_code].filter(Boolean).join(' / ');
}

// Get badge color based on type
function getBadgeColor(type) {
    switch (type) {
        case 'CIE10': return 'info'; // Blue
        case 'CIE11': return 'success'; // Green
        case 'PERSONAL': return 'grey'; // Gray
        default: return 'grey';
    }
}

// Get type label
function getTypeLabel(type) {
    switch (type) {
        case 'CIE10': return tr('CIE-10');
        case 'CIE11': return tr('CIE-11');
        case 'PERSONAL': return trEn('diagnostico')('Personal');
        default: return type;
    }
}
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <label class="text-caption font-weight-bold text-medium-emphasis mb-n2">
            Diagnósticos
        </label>
        <!-- model-value fijo en null: el buscador nunca se queda con la selección anterior, así se
             pueden agregar varios diagnósticos seguidos (cada elección se suma a la lista). -->
        <v-autocomplete
            :model-value="null"
            :search="searchQuery"
            :items="searchResults"
            :loading="isSearching"
            item-title="description"
            item-value="id"
            placeholder="Buscar diagnóstico (los tuyos primero, luego CIE-10 / CIE-11)..."
            variant="outlined"
            density="compact"
            hide-details="auto"
            bg-color="white"
            return-object
            @update:search="onSearchInput"
            @update:modelValue="selectDiagnosis"
            clearable
            no-filter
        >
            <template #item="{ props: itemProps, item }">
                <v-list-item v-bind="itemProps" :title="item.raw.code" :subtitle="item.raw.description" lines="two">
                    <template #prepend>
                        <v-chip :color="getBadgeColor(item.raw.type)" size="x-small" class="mr-2 border" variant="flat">
                            {{ getTypeLabel(item.raw.type) }}
                        </v-chip>
                    </template>
                    <template v-if="item.raw._mine || (item.raw.type === 'PERSONAL' && mappedLabel(item.raw))" #append>
                        <v-chip v-if="item.raw._mine" size="x-small" variant="tonal" color="success" class="mr-1">Mío</v-chip>
                        <v-chip v-if="item.raw.type === 'PERSONAL' && mappedLabel(item.raw)" size="x-small" variant="outlined" color="primary">&asymp; {{ mappedLabel(item.raw) }}</v-chip>
                    </template>
                </v-list-item>
            </template>
            <template v-if="canCreatePersonal" #prepend-item>
                <v-list-item
                    base-color="primary"
                    prepend-icon="mdi-plus-circle-outline"
                    :title="`Crear diagnóstico personal: «${searchQuery.trim()}»`"
                    subtitle="Si no es ninguno de la lista, guárdalo como diagnóstico personal"
                    lines="two"
                    @mousedown.prevent
                    @click="openPersonalDialog()"
                />
                <v-divider />
            </template>
            <template #no-data>
                <div class="pa-4 text-center">
                    <div v-if="searchQuery && searchQuery.length >= 2">
                        <p class="text-body-2 text-medium-emphasis mb-3">
                            No se encontraron resultados para "{{ searchQuery }}"
                        </p>

                        <!-- Primero: códigos CIE sugeridos por la IA (verificados contra el catálogo) -->
                        <div v-if="aiLoading" class="d-flex justify-center align-center ga-2 mb-3 text-caption text-medium-emphasis">
                            <v-progress-circular indeterminate size="16" width="2" /> Buscando código CIE…
                        </div>
                        <div v-else-if="aiSuggestions.length" class="d-flex flex-column ga-1 mb-3 text-left">
                            <span class="text-caption text-medium-emphasis">
                                <v-icon size="x-small" class="mr-1">mdi-auto-fix</v-icon>¿Quisiste decir…?
                            </span>
                            <v-list density="compact" class="pa-0 bg-transparent">
                                <v-list-item
                                    v-for="s in aiSuggestions"
                                    :key="s.id"
                                    :title="`${s.display_code} · ${s.description}`"
                                    :subtitle="s.type === 'CIE10' ? 'CIE-10' : 'CIE-11'"
                                    prepend-icon="mdi-plus-circle-outline"
                                    rounded="lg"
                                    @click="selectDiagnosis({ id: s.id, code: s.code, description: s.description, type: s.type })"
                                />
                            </v-list>
                        </div>

                        <v-btn
                            color="secondary"
                            variant="tonal"
                            size="small"
                            prepend-icon="mdi-plus"
                            @click="openPersonalDialog()"
                        >
                            Guardar como Diagnóstico Personal
                        </v-btn>
                    </div>
                    <div v-else class="text-body-2 text-medium-emphasis">
                        Escribe al menos 2 caracteres para buscar
                    </div>
                </div>
            </template>
        </v-autocomplete>

        <!-- Mis diagnósticos frecuentes: un clic los agrega (el primero es el principal) -->
        <div v-if="myQuickPicks.length" class="d-flex flex-wrap align-center ga-2 mt-n2" data-test="my-diagnoses">
            <span class="text-caption text-medium-emphasis">Mis diagnósticos:</span>
            <v-chip
                v-for="d in myQuickPicks"
                :key="d.id"
                size="small"
                variant="outlined"
                prepend-icon="mdi-plus"
                @click="selectDiagnosis(d)"
            >
                {{ d.description }}
            </v-chip>
        </div>

        <!-- Selected Diagnoses -->
        <div v-if="selectedDiagnoses.length > 0" class="d-flex flex-column ga-2">
            <div class="text-caption font-weight-bold text-medium-emphasis">
                Diagnósticos Seleccionados ({{ selectedDiagnoses.length }})
                <span class="font-weight-regular">&middot; puedes agregar varios: busca y elige otro arriba</span>
            </div>
            <v-card variant="outlined" class="bg-grey-lighten-4">
                <v-list class="bg-transparent pa-0">
                    <v-list-item
                        v-for="(diagnosis, index) in selectedDiagnoses"
                        :key="index"
                        :title="diagnosis.code"
                        :subtitle="diagnosis.description"
                        lines="two"
                        class="border-b last:border-0"
                    >
                        <template #prepend>
                            <div class="d-flex flex-column align-start ga-1 mr-2">
                                <v-chip
                                    :color="index === 0 ? 'warning' : undefined"
                                    :variant="index === 0 ? 'flat' : 'outlined'"
                                    size="x-small"
                                    :prepend-icon="index === 0 ? 'mdi-star' : undefined"
                                >{{ index === 0 ? 'Principal' : 'Secundario' }}</v-chip>
                                <v-chip :color="getBadgeColor(diagnosis.type)" size="x-small" class="border" variant="flat">
                                    {{ getTypeLabel(diagnosis.type) }}
                                </v-chip>
                            </div>
                        </template>
                        <template #append>
                            <v-btn
                                v-if="index > 0"
                                size="small"
                                variant="text"
                                prepend-icon="mdi-star-outline"
                                class="mr-1"
                                @click="makePrimary(index)"
                            >Hacer principal</v-btn>
                            <v-chip
                                v-if="diagnosis.type === 'PERSONAL' && mappedLabel(diagnosis)"
                                size="x-small"
                                variant="outlined"
                                color="primary"
                                class="mr-1"
                            >&asymp; {{ mappedLabel(diagnosis) }}</v-chip>
                            <v-btn
                                v-if="diagnosis.type === 'PERSONAL' && diagnosis.id"
                                icon="mdi-pencil-outline"
                                size="small"
                                variant="text"
                                title="Equivalencia CIE"
                                @click="openPersonalDialog(diagnosis)"
                            />
                            <v-btn
                                icon="mdi-close"
                                size="small"
                                variant="text"
                                color="error"
                                @click="removeDiagnosis(index)"
                            />
                        </template>
                    </v-list-item>
                </v-list>
            </v-card>
        </div>

        <!-- Empty State -->
        <v-alert
            v-else
            type="info"
            variant="tonal"
            density="compact"
            class="mb-0"
            icon="mdi-magnify"
        >
            No hay diagnósticos seleccionados. Busca y selecciona diagnósticos arriba.
        </v-alert>

        <!-- Dx personal con equivalencia CIE -->
        <v-dialog v-model="personalDialog" max-width="560">
            <v-card rounded="xl">
                <v-card-title class="text-h6 pa-4">
                    {{ personalForm.id ? 'Editar diagnóstico personal' : 'Nuevo diagnóstico personal' }}
                </v-card-title>
                <v-card-text class="pa-4 pt-0 d-flex flex-column ga-3">
                    <v-text-field
                        v-model="personalForm.description"
                        label="Descripción *"
                        variant="outlined"
                        density="compact"
                        :error-messages="personalErrors.description"
                    />
                    <p class="text-body-2 text-medium-emphasis mb-0">
                        Equivalencia oficial (recomendada): así el diagnóstico cuenta para informes de aseguradora y estadística.
                    </p>
                    <div class="d-flex ga-2">
                        <v-text-field
                            v-model="personalForm.mapped_cie10_code"
                            label="CIE-10"
                            placeholder="Ej: N80.0"
                            variant="outlined"
                            density="compact"
                            :error-messages="personalErrors.mapped_cie10_code"
                        />
                        <v-text-field
                            v-model="personalForm.mapped_cie11_code"
                            label="CIE-11"
                            placeholder="Ej: GA10.0"
                            variant="outlined"
                            density="compact"
                            :error-messages="personalErrors.mapped_cie11_code"
                        />
                    </div>
                    <div v-if="!personalForm.id && aiSuggestions.length" class="text-caption text-medium-emphasis">
                        <v-icon size="x-small" class="mr-1">mdi-auto-fix</v-icon>Sugerido por IA y verificado en el catálogo; revísalo.
                    </div>
                </v-card-text>
                <v-card-actions class="pa-4 pt-0">
                    <v-spacer />
                    <v-btn variant="text" @click="personalDialog = false">Cancelar</v-btn>
                    <v-btn
                        color="primary"
                        variant="flat"
                        :loading="personalSaving"
                        :disabled="!personalForm.description.trim()"
                        @click="savePersonalDiagnosis"
                    >Guardar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

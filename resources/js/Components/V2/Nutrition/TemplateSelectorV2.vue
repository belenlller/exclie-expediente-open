<script setup>
import { ref, computed, watch } from 'vue';
import { useSnackbar } from '@/composables/useSnackbar';
import { matchesSearch } from '@/Utils/searchText';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    visible: { type: Boolean, required: true },
    loading: { type: Boolean, default: false },
});

const emit = defineEmits(['update:visible', 'template-selected']);

const snackbar = useSnackbar();

const loadingTemplates = ref(false);
const templates = ref([]);
const popularTemplates = ref([]);
const searchQuery = ref('');
const selectedTemplate = ref(null);
const activeTab = ref('popular');

const isVisible = computed({
    get: () => props.visible,
    set: (value) => emit('update:visible', value),
});

const filteredTemplates = computed(() => {
    if (!searchQuery.value) return templates.value;
    return templates.value.filter(t => matchesSearch(searchQuery.value, t.name, t.description));
});

async function fetchTemplates() {
    loadingTemplates.value = true;
    try {
        const [allRes, popularRes] = await Promise.all([
            window.axios.get('/nutrition/templates'),
            window.axios.get('/nutrition/templates/popular'),
        ]);
        templates.value = allRes.data.data || [];
        popularTemplates.value = popularRes.data || [];
    } catch (e) {
        console.error('Error loading templates:', e);
        snackbar.showError(tr('No se pudieron cargar los templates'));
    } finally {
        loadingTemplates.value = false;
    }
}

function selectTemplate(template) {
    selectedTemplate.value = template;
    emit('template-selected', template);
}

watch(() => props.visible, (newVal) => {
    if (newVal) {
        fetchTemplates();
        searchQuery.value = '';
        selectedTemplate.value = null;
        activeTab.value = 'popular';
    }
});
</script>

<template>
    <v-dialog v-model="isVisible" max-width="900" persistent>
        <v-card rounded="xl">
            <v-card-title class="d-flex align-center ga-2">
                <v-icon color="amber">mdi-lightning-bolt</v-icon>
                Seleccionar Template
            </v-card-title>

            <v-card-text>
                <!-- Search Bar -->
                <v-text-field
                    v-model="searchQuery"
                    placeholder="Buscar templates por nombre..."
                    variant="outlined"
                    density="compact"
                    hide-details
                    prepend-inner-icon="mdi-magnify"
                    clearable
                    class="mb-4"
                />

                <!-- Tabs: Popular vs All -->
                <v-tabs v-model="activeTab" color="primary">
                    <v-tab value="popular">
                        <v-icon size="small" class="mr-1">mdi-star</v-icon>
                        Populares
                        <v-chip v-if="popularTemplates.length" size="x-small" color="info" variant="tonal" class="ml-2">
                            {{ popularTemplates.length }}
                        </v-chip>
                    </v-tab>
                    <v-tab value="all">
                        <v-icon size="small" class="mr-1">mdi-format-list-bulleted</v-icon>
                        Todos
                        <v-chip v-if="templates.length" size="x-small" variant="tonal" class="ml-2">
                            {{ templates.length }}
                        </v-chip>
                    </v-tab>
                </v-tabs>

                <v-tabs-window v-model="activeTab">
                    <!-- Popular Templates -->
                    <v-tabs-window-item value="popular">
                        <div v-if="loadingTemplates" class="py-8">
                            <v-skeleton-loader type="table-row@3" />
                        </div>

                        <div v-else-if="popularTemplates.length === 0" class="text-center py-8">
                            <v-icon size="48" color="grey-lighten-1" class="mb-3">mdi-star-outline</v-icon>
                            <p class="text-body-2 text-medium-emphasis">No hay templates populares todavia</p>
                        </div>

                        <v-data-table
                            v-else
                            :items="popularTemplates"
                            :headers="[
                                { title: tr('Nombre'), key: 'name', sortable: true },
                                { title: tr('Calorias'), key: 'target_kcal_daily' },
                                { title: tr('Usos'), key: 'usage_count' },
                                { title: tr('Visibilidad'), key: 'is_public' },
                                { title: '', key: 'actions', sortable: false, align: 'end' },
                            ]"
                            density="comfortable"
                            hover
                            :items-per-page="5"
                        >
                            <template #item.name="{ item }">
                                <div>
                                    <span class="font-weight-medium">{{ item.name }}</span>
                                    <div class="text-caption text-medium-emphasis">
                                        {{ item.duration_days }} dias
                                    </div>
                                </div>
                            </template>
                            <template #item.target_kcal_daily="{ item }">
                                <span v-if="item.target_kcal_daily">{{ item.target_kcal_daily }} kcal</span>
                                <span v-else class="text-medium-emphasis">N/A</span>
                            </template>
                            <template #item.usage_count="{ item }">
                                <v-chip size="small" color="success" variant="tonal">{{ item.usage_count }}</v-chip>
                            </template>
                            <template #item.is_public="{ item }">
                                <v-chip size="small" :color="item.is_public ? 'info' : 'default'" variant="tonal">
                                    <v-icon size="x-small" start>{{ item.is_public ? 'mdi-earth' : 'mdi-lock' }}</v-icon>
                                    {{ item.is_public ? 'Publico' : 'Privado' }}
                                </v-chip>
                            </template>
                            <template #item.actions="{ item }">
                                <v-btn
                                    size="small"
                                    variant="flat"
                                    color="success"
                                    prepend-icon="mdi-check"
                                    :loading="loading && selectedTemplate?.id === item.id"
                                    @click="selectTemplate(item)"
                                >Usar</v-btn>
                            </template>
                        </v-data-table>
                    </v-tabs-window-item>

                    <!-- All Templates -->
                    <v-tabs-window-item value="all">
                        <div v-if="loadingTemplates" class="py-8">
                            <v-skeleton-loader type="table-row@5" />
                        </div>

                        <div v-else-if="filteredTemplates.length === 0" class="text-center py-8">
                            <v-icon size="48" color="grey-lighten-1" class="mb-3">mdi-food-apple-outline</v-icon>
                            <p class="text-body-2 text-medium-emphasis">
                                {{ searchQuery ? 'No se encontraron templates' : 'No hay templates disponibles' }}
                            </p>
                        </div>

                        <v-data-table
                            v-else
                            :items="filteredTemplates"
                            :headers="[
                                { title: tr('Nombre'), key: 'name', sortable: true },
                                { title: tr('Calorias'), key: 'target_kcal_daily' },
                                { title: tr('Usos'), key: 'usage_count' },
                                { title: tr('Visibilidad'), key: 'is_public' },
                                { title: '', key: 'actions', sortable: false, align: 'end' },
                            ]"
                            density="comfortable"
                            hover
                            :items-per-page="10"
                        >
                            <template #item.name="{ item }">
                                <div>
                                    <span class="font-weight-medium">{{ item.name }}</span>
                                    <div class="text-caption text-medium-emphasis">
                                        {{ item.duration_days }} dias
                                        <span v-if="item.creator"> &middot; por {{ item.creator.name }}</span>
                                    </div>
                                </div>
                            </template>
                            <template #item.target_kcal_daily="{ item }">
                                <span v-if="item.target_kcal_daily">{{ item.target_kcal_daily }} kcal</span>
                                <span v-else class="text-medium-emphasis">N/A</span>
                            </template>
                            <template #item.usage_count="{ item }">
                                <v-chip size="small" color="success" variant="tonal">{{ item.usage_count }}</v-chip>
                            </template>
                            <template #item.is_public="{ item }">
                                <v-chip size="small" :color="item.is_public ? 'info' : 'default'" variant="tonal">
                                    <v-icon size="x-small" start>{{ item.is_public ? 'mdi-earth' : 'mdi-lock' }}</v-icon>
                                    {{ item.is_public ? 'Publico' : 'Privado' }}
                                </v-chip>
                            </template>
                            <template #item.actions="{ item }">
                                <v-btn
                                    size="small"
                                    variant="flat"
                                    color="success"
                                    prepend-icon="mdi-check"
                                    :loading="loading && selectedTemplate?.id === item.id"
                                    @click="selectTemplate(item)"
                                >Usar</v-btn>
                            </template>
                        </v-data-table>
                    </v-tabs-window-item>
                </v-tabs-window>
            </v-card-text>

            <v-card-actions class="pa-4 pt-0">
                <div class="text-caption text-medium-emphasis d-flex align-center ga-1">
                    <v-icon size="small" color="info">mdi-information-outline</v-icon>
                    Los templates te permiten crear planes completos en 1 segundo
                </div>
                <v-spacer />
                <v-btn variant="text" :disabled="loading" @click="isVisible = false">Cancelar</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

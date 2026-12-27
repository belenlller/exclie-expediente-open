<script setup>
import { ref, computed, onMounted, nextTick } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { htmlOrdenSeguro } from '@/Utils/htmlSeguro';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: {
        type: Object,
        default: () => ({ type: 'Laboratorio', content: '', notes: '' })
    }
});

const emit = defineEmits(['update:modelValue']);

// Local state. vue-quill asigna el contenido al DOM del editor tal cual (root.innerHTML), así que todo HTML que
// entra al editor (orden guardada o plantilla) pasa antes por htmlOrdenSeguro.
const editorContent = ref(htmlOrdenSeguro(props.modelValue.content || ''));
const orderType = ref(props.modelValue.type || 'Laboratorio');
const templates = ref([]);
const selectedTemplate = ref(null);
const showSaveTemplateDialog = ref(false);
const newTemplateName = ref('');
const saving = ref(false);
const quillEditor = ref(null);

// Order types
const orderTypes = [
    { title: tr('Laboratorio'), value: 'Laboratorio' },
    { title: tr('Gabinete'), value: 'Gabinete' },
    { title: tr('Internamiento'), value: 'Internamiento' },
    { title: tr('Otro'), value: 'Otro' }
];

// Quill editor options
const editorOptions = {
    theme: 'snow',
    modules: {
        toolbar: [
            [{ 'header': [1, 2, 3, false] }],
            ['bold', 'italic', 'underline', 'strike'],
            [{ 'list': 'ordered'}, { 'list': 'bullet' }],
            [{ 'indent': '-1'}, { 'indent': '+1' }],
            [{ 'align': [] }],
            ['clean']
        ]
    },
    placeholder: tr('Escriba las indicaciones médicas aquí...')
};

// Computed
const templateOptions = computed(() => {
    const filtered = templates.value.filter(t => t.type === orderType.value);
    return filtered.map(t => ({ title: t.name, value: t.id }));
});

const selectedTemplateData = computed(() => {
    if (!selectedTemplate.value) return null;
    return templates.value.find(t => t.id === selectedTemplate.value);
});

// Methods
const loadTemplates = async () => {
    try {
        const response = await axios.get(route('clinical.medical-templates.index'));
        templates.value = response.data;
    } catch (error) {
        console.error('Error loading templates:', error);
    }
};

const useTemplate = async () => {
    if (selectedTemplateData.value) {
        const plantilla = selectedTemplateData.value.content;
        editorContent.value = htmlOrdenSeguro(plantilla);
        await nextTick();
        if (quillEditor.value) {
            if (quillEditor.value.getQuill) {
                const quill = quillEditor.value.getQuill();
                quill.clipboard.dangerouslyPasteHTML(htmlOrdenSeguro(plantilla));
            } else if (quillEditor.value.setHTML) {
                quillEditor.value.setHTML(htmlOrdenSeguro(plantilla));
            }
        }
        updateModelValue();
    }
};

const openSaveTemplateDialog = () => {
    newTemplateName.value = '';
    showSaveTemplateDialog.value = true;
};

const saveTemplate = async () => {
    if (!newTemplateName.value.trim()) {
        alert(tr('Por favor ingrese un nombre para la plantilla'));
        return;
    }

    if (!editorContent.value || editorContent.value.trim() === '' || editorContent.value === '<p><br></p>') {
        alert(tr('Por favor escriba contenido en el editor antes de guardar'));
        return;
    }

    saving.value = true;
    try {
        const response = await axios.post(route('clinical.medical-templates.store'), {
            name: newTemplateName.value.trim(),
            content: editorContent.value,
            type: orderType.value
        });
        templates.value.push(response.data.template);
        showSaveTemplateDialog.value = false;
        newTemplateName.value = '';
    } catch (error) {
        console.error('Error saving template:', error);
        alert(tr('Error al guardar la plantilla: ') + (error.response?.data?.message || error.message));
    } finally {
        saving.value = false;
    }
};

const deleteTemplate = async () => {
    if (!selectedTemplate.value) return;

    if (!confirm(tr('¿Está seguro de eliminar esta plantilla?'))) {
        return;
    }

    try {
        await axios.delete(route('clinical.medical-templates.destroy', selectedTemplate.value));
        templates.value = templates.value.filter(t => t.id !== selectedTemplate.value);
        selectedTemplate.value = null;
    } catch (error) {
        console.error('Error deleting template:', error);
    }
};

const updateModelValue = () => {
    emit('update:modelValue', {
        type: orderType.value,
        content: editorContent.value,
        notes: props.modelValue.notes || ''
    });
};

const onEditorChange = () => {
    updateModelValue();
};

const onTypeChange = () => {
    selectedTemplate.value = null;
    updateModelValue();
};

onMounted(() => {
    loadTemplates();
});
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Template Management Section -->
        <v-card variant="outlined" rounded="xl" class="bg-grey-lighten-4">
            <v-card-title class="text-subtitle-2 font-weight-bold pt-3 pb-1">
                Gestión de Plantillas
            </v-card-title>
            <v-card-text>
                <v-row dense class="align-center">
                    <!-- Order Type -->
                    <v-col cols="12" sm="3">
                        <v-select
                            v-model="orderType"
                            :items="orderTypes"
                            item-title="title"
                            item-value="value"
                            label="Tipo de Orden"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                            @update:model-value="onTypeChange"
                        />
                    </v-col>

                    <!-- Template Selector -->
                    <v-col cols="12" sm="4">
                        <v-select
                            v-model="selectedTemplate"
                            :items="templateOptions"
                            item-title="title"
                            item-value="value"
                            label="Plantilla"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            bg-color="white"
                            clearable
                        />
                    </v-col>

                    <!-- Action Buttons -->
                    <v-col cols="12" sm="2" class="d-flex ga-2">
                        <v-btn
                            color="success"
                            variant="tonal"
                            prepend-icon="mdi-check"
                            :disabled="!selectedTemplate"
                            @click="useTemplate"
                            class="flex-1-1"
                        >
                            Usar
                        </v-btn>
                        <v-btn
                            color="error"
                            variant="text"
                            icon="mdi-delete"
                            size="small"
                            :disabled="!selectedTemplate"
                            @click="deleteTemplate"
                        />
                    </v-col>

                    <!-- Save Template Button -->
                    <v-col cols="12" sm="3">
                        <v-btn
                            color="primary"
                            variant="tonal"
                            prepend-icon="mdi-content-save-plus"
                            block
                            @click="openSaveTemplateDialog"
                        >
                            Guardar Nueva
                        </v-btn>
                    </v-col>
                </v-row>
            </v-card-text>
        </v-card>

        <!-- Rich Text Editor -->
        <div class="border rounded-lg overflow-hidden bg-white" style="border-color: #E2E8F0;">
            <QuillEditor
                ref="quillEditor"
                v-model:content="editorContent"
                contentType="html"
                :options="editorOptions"
                style="min-height: 300px; background-color: white;"
                @update:content="onEditorChange"
            />
        </div>

        <!-- Helper Text -->
        <v-alert type="info" variant="tonal" density="compact" text="Tip: Utilice el editor para crear órdenes médicas detalladas. Puede guardar plantillas para reutilizarlas en futuras consultas." />

        <!-- Save Template Dialog -->
        <v-dialog v-model="showSaveTemplateDialog" max-width="450">
            <v-card rounded="xl">
                <v-card-title class="text-h6 pt-4">Guardar Nueva Plantilla</v-card-title>
                
                <v-card-text>
                    <v-text-field
                        v-model="newTemplateName"
                        label="Nombre de la Plantilla"
                        placeholder="Ej. Orden de Internamiento Estándar"
                        variant="outlined"
                        density="compact"
                        autofocus
                        class="mb-3"
                        @keyup.enter="saveTemplate"
                    />

                    <div class="text-caption text-medium-emphasis">
                        <strong>Tipo:</strong> {{ orderType }}<br>
                        <strong>Contenido:</strong> {{ editorContent.length }} caracteres
                    </div>
                </v-card-text>

                <v-card-actions class="pa-4 pt-0">
                    <v-spacer />
                    <v-btn variant="text" @click="showSaveTemplateDialog = false">Cancelar</v-btn>
                    <v-btn 
                        color="primary" 
                        variant="flat" 
                        prepend-icon="mdi-content-save"
                        :loading="saving"
                        :disabled="!newTemplateName.trim() || !editorContent.trim()"
                        @click="saveTemplate"
                    >
                        Guardar
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<style>
/* Quill editor custom styles */
.ql-container {
    font-family: inherit;
    font-size: 14px;
}

.ql-editor {
    min-height: 300px;
    max-height: 500px;
    overflow-y: auto;
}

.ql-editor.ql-blank::before {
    font-style: normal;
    color: #9ca3af;
}
</style>

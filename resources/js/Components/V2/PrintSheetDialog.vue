<script setup>
/**
 * "¿En qué hoja imprimes?" — selector de plantilla de impresión (carta, media carta, formatos de
 * laboratorio…) para pantallas fuera de la consulta. Uso:
 *   const sheet = ref(null)
 *   sheet.value.choose('prescription').then((templateId) => ...)   // null = sin plantilla; rechaza si cancela
 * Con 0 o 1 plantilla no muestra nada y resuelve de inmediato.
 */
import { ref, computed } from 'vue'
import axios from 'axios'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const dialog = ref(false)
const type = ref('prescription')
const items = ref([])
let pending = null

const title = computed(() => {
    const isPaper = items.value.some((t) => t.paper_label)
    if (type.value === 'prescription') return isPaper ? tr('¿En qué hoja imprimes la receta?') : tr('Seleccionar plantilla de receta')
    return isPaper ? tr('¿En qué formato imprimes la orden?') : tr('Seleccionar plantilla de orden')
})

async function choose(kind) {
    type.value = kind
    try {
        const { data } = await axios.get(route('v2.admin.templates.options', kind))
        items.value = Array.isArray(data) ? data : []
    } catch {
        items.value = []
    }
    if (items.value.length === 0) return null
    if (items.value.length === 1) return items.value[0].id

    dialog.value = true
    return new Promise((resolve, reject) => { pending = { resolve, reject } })
}

function pick(id) {
    dialog.value = false
    pending?.resolve(id)
    pending = null
}

function cancel() {
    dialog.value = false
    pending?.reject(new Error('cancelado'))
    pending = null
}

defineExpose({ choose })
</script>

<template>
    <v-dialog v-model="dialog" max-width="520" @click:outside="cancel" @keydown.esc="cancel">
        <v-card rounded="xl">
            <v-card-title class="text-h6 pa-4">{{ title }}</v-card-title>
            <v-card-text class="pa-4 pt-0">
                <v-list>
                    <v-list-item
                        v-for="t in items"
                        :key="t.id"
                        rounded="lg"
                        class="mb-2"
                        border
                        @click="pick(t.id)"
                    >
                        <template #prepend>
                            <v-icon :color="t.is_active ? 'primary' : 'grey'">{{ t.paper_label ? 'mdi-printer-outline' : 'mdi-file-document-outline' }}</v-icon>
                        </template>
                        <v-list-item-title>{{ t.name }}</v-list-item-title>
                        <v-list-item-subtitle v-if="t.paper_label || t.is_active">
                            {{ [t.paper_label, t.is_active ? tr('Predeterminada') : null].filter(Boolean).join(' · ') }}
                        </v-list-item-subtitle>
                        <template #append>
                            <v-btn size="small" variant="tonal" color="primary">Usar</v-btn>
                        </template>
                    </v-list-item>
                </v-list>
            </v-card-text>
            <v-card-actions class="pa-4 pt-0">
                <v-spacer />
                <v-btn variant="text" @click="cancel">Cancelar</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

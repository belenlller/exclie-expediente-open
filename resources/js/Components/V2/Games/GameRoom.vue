<script setup>
import { ref, defineAsyncComponent, markRaw, watch } from 'vue'
import { useGameScores } from '@/composables/useGameScores'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    modelValue: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue'])

const { summary, loading, loadSummary, saveScore } = useGameScores()

const activeGame = ref(null)
const newRecord = ref(false)
const lastResult = ref(null)

const games = [
    {
        id: 'bloques',
        name: 'Bloques',
        icon: 'mdi-view-grid',
        color: 'purple',
        description: 'Alinea piezas para completar líneas',
        component: markRaw(defineAsyncComponent(() => import('./BlocksGame.vue'))),
    },
    {
        id: 'solitario',
        name: 'Solitario',
        icon: 'mdi-cards-playing-outline',
        color: 'deep-orange',
        description: 'Ordena las cartas por palo',
        component: markRaw(defineAsyncComponent(() => import('./SolitaireGame.vue'))),
    },
    {
        id: 'memoria',
        name: 'Memoria',
        icon: 'mdi-brain',
        color: 'pink',
        description: 'Encuentra los pares de cartas',
        component: markRaw(defineAsyncComponent(() => import('./MemoryGame.vue'))),
    },
    {
        id: 'serpiente',
        name: 'Serpiente',
        icon: 'mdi-snake',
        color: 'blue',
        description: 'Come y crece sin chocar',
        component: markRaw(defineAsyncComponent(() => import('./SnakeGame.vue'))),
    },
]

function openGame(game) {
    activeGame.value = game
    newRecord.value = false
    lastResult.value = null
}

function backToMenu() {
    activeGame.value = null
    newRecord.value = false
    lastResult.value = null
    loadSummary()
}

async function handleGameOver(gameId, score, extra = {}) {
    const result = await saveScore(gameId, score, extra)
    if (result) {
        lastResult.value = result
        newRecord.value = !!result.is_new_record
    }
    return result
}

function close() {
    activeGame.value = null
    emit('update:modelValue', false)
}

function getBestScore(gameId) {
    return summary.value?.[gameId]?.best_score ?? 0
}

function getGamesPlayed(gameId) {
    return summary.value?.[gameId]?.games_played ?? 0
}

watch(() => props.modelValue, (val) => {
    if (val) {
        loadSummary()
    }
})
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        @update:model-value="$emit('update:modelValue', $event)"
        fullscreen
        transition="dialog-bottom-transition"
    >
        <v-card class="d-flex flex-column" style="min-height: 100vh;">
            <!-- Header -->
            <v-toolbar v-if="!activeGame" color="teal" density="comfortable">
                <v-btn icon="mdi-close" @click="close" />
                <v-toolbar-title class="font-weight-bold">
                    <v-icon class="mr-2">mdi-gamepad-variant</v-icon>
                    Sala de Juegos
                </v-toolbar-title>
                <v-spacer />
                <v-btn icon="mdi-refresh" :loading="loading" @click="loadSummary" />
            </v-toolbar>

            <!-- Menu Grid -->
            <v-container v-if="!activeGame" class="flex-grow-1 d-flex align-center justify-center" style="max-width: 900px;">
                <div>
                    <p class="text-center text-medium-emphasis text-body-2 mb-6">
                        Un momento de pausa entre consultas
                    </p>

                    <v-row>
                        <v-col
                            v-for="game in games"
                            :key="game.id"
                            cols="6"
                            sm="6"
                            md="3"
                        >
                            <v-card
                                variant="tonal"
                                :color="game.color"
                                rounded="xl"
                                class="pa-5 text-center cursor-pointer game-card"
                                hover
                                @click="openGame(game)"
                            >
                                <v-icon size="48" :color="game.color" class="mb-3">{{ game.icon }}</v-icon>
                                <h3 class="text-h6 font-weight-bold mb-1">{{ tr(game.name) }}</h3>
                                <p class="text-caption text-medium-emphasis mb-3">{{ tr(game.description) }}</p>
                                <div class="d-flex justify-center ga-4">
                                    <div class="text-center">
                                        <div class="text-h6 font-weight-bold" :class="`text-${game.color}`">{{ getBestScore(game.id) }}</div>
                                        <div class="text-caption text-medium-emphasis">Mejor</div>
                                    </div>
                                    <div class="text-center">
                                        <div class="text-h6 font-weight-bold">{{ getGamesPlayed(game.id) }}</div>
                                        <div class="text-caption text-medium-emphasis">Partidas</div>
                                    </div>
                                </div>
                            </v-card>
                        </v-col>
                    </v-row>
                </div>
            </v-container>

            <!-- Active Game -->
            <div v-if="activeGame" class="flex-grow-1 d-flex flex-column" style="min-height: 0;">
                <component
                    :is="activeGame.component"
                    @game-over="(score, extra) => handleGameOver(activeGame.id, score, extra)"
                    @back="backToMenu"
                />

                <!-- New Record Snackbar -->
                <v-snackbar
                    v-model="newRecord"
                    color="amber"
                    timeout="4000"
                    location="top"
                >
                    <div class="d-flex align-center ga-2">
                        <v-icon>mdi-trophy</v-icon>
                        <span class="font-weight-bold">Nuevo record: {{ lastResult?.personal_best }} puntos</span>
                    </div>
                </v-snackbar>
            </div>
        </v-card>
    </v-dialog>
</template>

<style scoped>
.game-card {
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.game-card:hover {
    transform: translateY(-4px);
}
.cursor-pointer {
    cursor: pointer;
}
</style>

<script setup>
import { ref, computed, onUnmounted, nextTick } from 'vue'
import { useTheme } from 'vuetify'

const emit = defineEmits(['game-over', 'back'])
const theme = useTheme()

// --- Constants ---
const ICONS = [
  'mdi-heart', 'mdi-star', 'mdi-flask', 'mdi-music-note',
  'mdi-lightning-bolt', 'mdi-flower', 'mdi-diamond', 'mdi-rocket',
  'mdi-fire', 'mdi-water', 'mdi-leaf', 'mdi-moon-waning-crescent',
  'mdi-sun', 'mdi-cloud', 'mdi-snowflake', 'mdi-fish',
  'mdi-cat', 'mdi-dog',
]

const ICON_COLORS = [
  '#E91E63', '#FFC107', '#673AB7', '#FF5722',
  '#FFEB3B', '#E91E63', '#00BCD4', '#FF9800',
  '#F44336', '#2196F3', '#4CAF50', '#9C27B0',
  '#FF9800', '#607D8B', '#03A9F4', '#009688',
  '#795548', '#8D6E63',
]

const DIFFICULTIES = {
  easy: { cols: 4, rows: 4, pairs: 8, timeBonus: 30 },
  hard: { cols: 6, rows: 6, pairs: 18, timeBonus: 90 },
}

const FLIP_BACK_DELAY = 800

// --- State ---
const gamePhase = ref('select') // 'select' | 'playing' | 'finished'
const difficulty = ref(null)
const cards = ref([])
const flippedIndices = ref([])
const matchedPairIds = ref(new Set())
const moves = ref(0)
const elapsedSeconds = ref(0)
const isProcessing = ref(false)
let timerInterval = null
let flipBackTimeout = null

// --- Computed ---
const isDark = computed(() => theme.global.current.value.dark)

const config = computed(() => difficulty.value ? DIFFICULTIES[difficulty.value] : null)

const totalPairs = computed(() => config.value?.pairs ?? 0)

const formattedTime = computed(() => {
  const mins = Math.floor(elapsedSeconds.value / 60)
  const secs = elapsedSeconds.value % 60
  return `${mins}:${secs.toString().padStart(2, '0')}`
})

const isGameComplete = computed(() => {
  return totalPairs.value > 0 && matchedPairIds.value.size === totalPairs.value
})

const score = computed(() => {
  if (!config.value) return 0
  const base = 1000
  const movePenalty = moves.value * 10
  const timeBonusThreshold = config.value.timeBonus
  const timeBonus = elapsedSeconds.value < timeBonusThreshold
    ? Math.round((timeBonusThreshold - elapsedSeconds.value) * (500 / timeBonusThreshold))
    : 0
  return Math.max(0, base - movePenalty + timeBonus)
})

const gridStyle = computed(() => {
  if (!config.value) return {}
  const cols = config.value.cols
  return {
    display: 'grid',
    gridTemplateColumns: `repeat(${cols}, 1fr)`,
    gap: '8px',
    padding: '16px',
    maxWidth: cols === 4 ? '460px' : '620px',
    margin: '0 auto',
    width: '100%',
  }
})

const cardBackColor = computed(() => {
  return isDark.value ? '#3A3545' : '#E8DEF8'
})

const cardBackIconColor = computed(() => {
  return isDark.value ? '#958DA5' : '#7B6FA0'
})

// --- Methods ---
function shuffleArray(array) {
  const shuffled = [...array]
  for (let i = shuffled.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [shuffled[i], shuffled[j]] = [shuffled[j], shuffled[i]]
  }
  return shuffled
}

function selectDifficulty(level) {
  difficulty.value = level
  startNewGame()
}

function startNewGame() {
  const cfg = DIFFICULTIES[difficulty.value]
  const selectedIcons = shuffleArray(ICONS).slice(0, cfg.pairs)

  const cardPairs = []
  selectedIcons.forEach((icon, index) => {
    const color = ICON_COLORS[ICONS.indexOf(icon)]
    cardPairs.push(
      { id: index * 2, pairId: index, icon, color, flipped: false },
      { id: index * 2 + 1, pairId: index, icon, color, flipped: false },
    )
  })

  cards.value = shuffleArray(cardPairs)
  flippedIndices.value = []
  matchedPairIds.value = new Set()
  moves.value = 0
  elapsedSeconds.value = 0
  isProcessing.value = false
  gamePhase.value = 'playing'

  stopTimer()
}

function startTimer() {
  if (timerInterval) return
  timerInterval = setInterval(() => {
    elapsedSeconds.value++
  }, 1000)
}

function stopTimer() {
  if (timerInterval) {
    clearInterval(timerInterval)
    timerInterval = null
  }
}

function clearFlipTimeout() {
  if (flipBackTimeout) {
    clearTimeout(flipBackTimeout)
    flipBackTimeout = null
  }
}

function isCardFlipped(index) {
  const card = cards.value[index]
  return card.flipped || flippedIndices.value.includes(index) || matchedPairIds.value.has(card.pairId)
}

function isCardMatched(index) {
  return matchedPairIds.value.has(cards.value[index].pairId)
}

function flipCard(index) {
  if (isProcessing.value) return
  if (isCardFlipped(index)) return
  if (gamePhase.value !== 'playing') return

  // Start timer on first interaction
  if (moves.value === 0 && flippedIndices.value.length === 0) {
    startTimer()
  }

  flippedIndices.value.push(index)

  if (flippedIndices.value.length === 2) {
    moves.value++
    isProcessing.value = true

    const [firstIdx, secondIdx] = flippedIndices.value
    const firstCard = cards.value[firstIdx]
    const secondCard = cards.value[secondIdx]

    if (firstCard.pairId === secondCard.pairId) {
      // Match found
      matchedPairIds.value = new Set([...matchedPairIds.value, firstCard.pairId])
      flippedIndices.value = []
      isProcessing.value = false

      // Check game completion
      nextTick(() => {
        if (isGameComplete.value) {
          onGameComplete()
        }
      })
    } else {
      // No match - flip back after delay
      flipBackTimeout = setTimeout(() => {
        flippedIndices.value = []
        isProcessing.value = false
        flipBackTimeout = null
      }, FLIP_BACK_DELAY)
    }
  }
}

function onGameComplete() {
  stopTimer()
  gamePhase.value = 'finished'

  emit('game-over', score.value, {
    time_seconds: elapsedSeconds.value,
    metadata: {
      moves: moves.value,
      pairs: totalPairs.value,
      difficulty: difficulty.value,
    },
  })
}

function resetGame() {
  clearFlipTimeout()
  stopTimer()
  if (difficulty.value) {
    startNewGame()
  } else {
    gamePhase.value = 'select'
  }
}

function goToDifficultySelect() {
  clearFlipTimeout()
  stopTimer()
  difficulty.value = null
  gamePhase.value = 'select'
}

// --- Cleanup ---
onUnmounted(() => {
  stopTimer()
  clearFlipTimeout()
})
</script>

<template>
  <v-card flat class="memory-game fill-height d-flex flex-column">
    <!-- Toolbar -->
    <v-toolbar density="compact" color="pink">
      <v-btn icon="mdi-arrow-left" @click="emit('back')" />
      <v-toolbar-title>Memoria</v-toolbar-title>
      <v-spacer />
      <template v-if="gamePhase !== 'select'">
        <div class="text-body-2 mr-2">
          <v-icon size="16" class="mr-1">mdi-gesture-tap</v-icon>
          {{ moves }}
        </div>
        <div class="text-body-2 mr-4">
          <v-icon size="16" class="mr-1">mdi-timer-outline</v-icon>
          {{ formattedTime }}
        </div>
      </template>
      <v-btn icon="mdi-refresh" @click="resetGame" :disabled="gamePhase === 'select'" />
    </v-toolbar>

    <!-- Phase: Difficulty Selection -->
    <v-container
      v-if="gamePhase === 'select'"
      class="flex-grow-1 d-flex align-center justify-center"
    >
      <v-card
        :color="isDark ? 'surface-variant' : 'surface'"
        rounded="xl"
        elevation="2"
        class="pa-8 text-center"
        max-width="400"
        width="100%"
      >
        <v-icon size="72" color="pink" class="mb-4">mdi-cards-outline</v-icon>
        <h2 class="text-h5 font-weight-bold mb-2">Juego de Memoria</h2>
        <p class="text-body-2 text-medium-emphasis mb-6">
          Encuentra todos los pares de cartas iguales
        </p>

        <p class="text-overline text-medium-emphasis mb-3">Selecciona dificultad</p>

        <div class="d-flex flex-column ga-3">
          <v-btn
            size="large"
            color="pink"
            variant="tonal"
            rounded="lg"
            block
            @click="selectDifficulty('easy')"
          >
            <v-icon start>mdi-emoticon-happy-outline</v-icon>
            Facil — 4x4 (8 pares)
          </v-btn>

          <v-btn
            size="large"
            color="pink"
            variant="tonal"
            rounded="lg"
            block
            @click="selectDifficulty('hard')"
          >
            <v-icon start>mdi-emoticon-devil-outline</v-icon>
            Dificil — 6x6 (18 pares)
          </v-btn>
        </div>
      </v-card>
    </v-container>

    <!-- Phase: Playing -->
    <div
      v-else-if="gamePhase === 'playing'"
      class="flex-grow-1 overflow-y-auto d-flex align-start justify-center pa-2"
    >
      <div :style="gridStyle">
        <div
          v-for="(card, index) in cards"
          :key="card.id"
          class="memory-card-container"
          :class="{
            'memory-card--matched': isCardMatched(index),
          }"
          @click="flipCard(index)"
        >
          <div
            class="memory-card-inner"
            :class="{ 'memory-card-inner--flipped': isCardFlipped(index) }"
          >
            <!-- Card Back -->
            <v-card
              class="memory-card-face memory-card-back"
              :style="{ backgroundColor: cardBackColor }"
              rounded="lg"
              elevation="2"
              :ripple="false"
            >
              <div class="d-flex align-center justify-center fill-height">
                <v-icon
                  :color="cardBackIconColor"
                  size="32"
                >
                  mdi-help-circle
                </v-icon>
              </div>
            </v-card>

            <!-- Card Front -->
            <v-card
              class="memory-card-face memory-card-front"
              :color="isDark ? 'surface' : 'white'"
              rounded="lg"
              :elevation="isCardMatched(index) ? 0 : 3"
              :ripple="false"
            >
              <div class="d-flex align-center justify-center fill-height">
                <v-icon
                  :color="card.color"
                  :size="config?.cols === 6 ? 28 : 36"
                >
                  {{ card.icon }}
                </v-icon>
              </div>
            </v-card>
          </div>
        </div>
      </div>
    </div>

    <!-- Phase: Finished -->
    <v-container
      v-else-if="gamePhase === 'finished'"
      class="flex-grow-1 d-flex align-center justify-center"
    >
      <v-card
        :color="isDark ? 'surface-variant' : 'surface'"
        rounded="xl"
        elevation="3"
        class="pa-8 text-center"
        max-width="400"
        width="100%"
      >
        <v-icon size="72" color="pink" class="mb-2 trophy-icon">mdi-trophy</v-icon>
        <h2 class="text-h4 font-weight-bold mb-1">{{ score }}</h2>
        <p class="text-overline text-medium-emphasis mb-4">puntos</p>

        <v-divider class="mb-4" />

        <div class="d-flex justify-space-around mb-6">
          <div class="text-center">
            <v-icon color="pink" size="24" class="mb-1">mdi-gesture-tap</v-icon>
            <p class="text-h6 font-weight-bold mb-0">{{ moves }}</p>
            <p class="text-caption text-medium-emphasis">movimientos</p>
          </div>
          <div class="text-center">
            <v-icon color="pink" size="24" class="mb-1">mdi-timer-outline</v-icon>
            <p class="text-h6 font-weight-bold mb-0">{{ formattedTime }}</p>
            <p class="text-caption text-medium-emphasis">tiempo</p>
          </div>
          <div class="text-center">
            <v-icon color="pink" size="24" class="mb-1">mdi-cards-outline</v-icon>
            <p class="text-h6 font-weight-bold mb-0">{{ totalPairs }}</p>
            <p class="text-caption text-medium-emphasis">pares</p>
          </div>
        </div>

        <div class="d-flex flex-column ga-3">
          <v-btn
            size="large"
            color="pink"
            rounded="lg"
            block
            @click="resetGame"
          >
            <v-icon start>mdi-refresh</v-icon>
            Jugar de nuevo
          </v-btn>

          <v-btn
            size="large"
            variant="outlined"
            color="pink"
            rounded="lg"
            block
            @click="goToDifficultySelect"
          >
            <v-icon start>mdi-swap-horizontal</v-icon>
            Cambiar dificultad
          </v-btn>
        </div>
      </v-card>
    </v-container>
  </v-card>
</template>

<style scoped>
/* --- Card container --- */
.memory-card-container {
  aspect-ratio: 1;
  perspective: 800px;
  cursor: pointer;
  -webkit-tap-highlight-color: transparent;
}

.memory-card-container:hover .memory-card-inner:not(.memory-card-inner--flipped) {
  transform: scale(1.04);
}

.memory-card-container:active .memory-card-inner:not(.memory-card-inner--flipped) {
  transform: scale(0.96);
}

/* --- Flip inner --- */
.memory-card-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transition: transform 0.5s cubic-bezier(0.4, 0, 0.2, 1);
  transform-style: preserve-3d;
}

.memory-card-inner--flipped {
  transform: rotateY(180deg);
}

/* --- Faces --- */
.memory-card-face {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  backface-visibility: hidden;
  -webkit-backface-visibility: hidden;
  display: flex;
  align-items: center;
  justify-content: center;
}

.memory-card-back {
  transform: rotateY(0deg);
}

.memory-card-front {
  transform: rotateY(180deg);
}

/* --- Matched glow --- */
.memory-card--matched .memory-card-inner {
  animation: matchPulse 0.6s cubic-bezier(0.2, 0, 0, 1);
}

.memory-card--matched .memory-card-front {
  box-shadow: 0 0 12px 2px rgba(233, 30, 99, 0.35) !important;
  border: 2px solid rgba(233, 30, 99, 0.4);
}

@keyframes matchPulse {
  0% { transform: rotateY(180deg) scale(1); }
  40% { transform: rotateY(180deg) scale(1.1); }
  100% { transform: rotateY(180deg) scale(1); }
}

/* --- Trophy bounce --- */
.trophy-icon {
  animation: trophyBounce 1s cubic-bezier(0.2, 0, 0, 1);
}

@keyframes trophyBounce {
  0% { transform: scale(0) rotate(-15deg); opacity: 0; }
  50% { transform: scale(1.2) rotate(5deg); opacity: 1; }
  70% { transform: scale(0.95) rotate(-2deg); }
  100% { transform: scale(1) rotate(0deg); }
}

/* --- Responsive: smaller cards on small screens --- */
@media (max-width: 400px) {
  .memory-card-container {
    perspective: 500px;
  }
}
</style>

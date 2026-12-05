<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from 'vue'
import { useTheme, useDisplay } from 'vuetify'

const emit = defineEmits(['game-over', 'back'])

const theme = useTheme()
const display = useDisplay()

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------
const SUITS = ['♠', '♥', '♦', '♣']
const RANKS = ['A', '2', '3', '4', '5', '6', '7', '8', '9', '10', 'J', 'Q', 'K']
const RED_SUITS = new Set(['♥', '♦'])
const SCORE_FOUNDATION = 10
const SCORE_FLIP = 5
const SCORE_TABLEAU_TRANSFER = 10
const SCORE_UNDO = -15

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------
function isRed(suit) {
  return RED_SUITS.has(suit)
}

function suitColor(suit) {
  return isRed(suit) ? '#E53935' : '#212121'
}

function suitColorDark(suit) {
  return isRed(suit) ? '#EF5350' : '#E0E0E0'
}

function rankValue(rank) {
  return RANKS.indexOf(rank)
}

function createDeck() {
  const deck = []
  for (const suit of SUITS) {
    for (const rank of RANKS) {
      deck.push({ suit, rank, faceUp: false, id: `${rank}${suit}` })
    }
  }
  return deck
}

function shuffleDeck(deck) {
  const arr = [...deck]
  for (let i = arr.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [arr[i], arr[j]] = [arr[j], arr[i]]
  }
  return arr
}

function cloneCard(card) {
  return { ...card }
}

function cloneCardArray(arr) {
  return arr.map(cloneCard)
}

// ---------------------------------------------------------------------------
// Game State
// ---------------------------------------------------------------------------
const stock = ref([])
const waste = ref([])
const foundations = ref([[], [], [], []])
const tableau = ref([[], [], [], [], [], [], []])
const score = ref(0)
const moves = ref(0)
const timerSeconds = ref(0)
const gameStarted = ref(false)
const gameWon = ref(false)
const gameOverNoMoves = ref(false)
const autoCompleting = ref(false)

// Selection state
const selection = ref(null) // { source, colIndex, cardIndex } or null

// History for undo
const history = ref([])
const MAX_HISTORY = 200

// Timer
let timerInterval = null

// ---------------------------------------------------------------------------
// Computed — theme & responsive
// ---------------------------------------------------------------------------
const isDark = computed(() => theme.global.current.value.dark)

const canUndo = computed(() => history.value.length > 0 && !autoCompleting.value)

const formattedTime = computed(() => {
  const m = Math.floor(timerSeconds.value / 60)
  const s = timerSeconds.value % 60
  return `${m.toString().padStart(2, '0')}:${s.toString().padStart(2, '0')}`
})

const canAutoComplete = computed(() => {
  if (gameWon.value || autoCompleting.value) return false
  if (stock.value.length > 0) return false
  for (const col of tableau.value) {
    for (const card of col) {
      if (!card.faceUp) return false
    }
  }
  return true
})

const tableColor = computed(() => isDark.value ? '#0d2818' : '#1a472a')
const cardFaceBg = computed(() => isDark.value ? '#2d2d2d' : '#FFFFFF')
const cardBackBg = computed(() => isDark.value ? '#00695C' : '#00897B')

// Responsive card sizing
const cardWidth = computed(() => {
  if (display.xs.value) return 44
  if (display.sm.value) return 56
  if (display.md.value) return 72
  return 88
})

const cardHeight = computed(() => Math.round(cardWidth.value * 1.45))

const cardFontSize = computed(() => {
  if (display.xs.value) return '10px'
  if (display.sm.value) return '12px'
  if (display.md.value) return '14px'
  return '16px'
})

const cardSuitSize = computed(() => {
  if (display.xs.value) return '14px'
  if (display.sm.value) return '18px'
  if (display.md.value) return '22px'
  return '26px'
})

const tableauOverlap = computed(() => {
  if (display.xs.value) return 18
  if (display.sm.value) return 22
  if (display.md.value) return 26
  return 30
})

const tableauOverlapFaceDown = computed(() => {
  if (display.xs.value) return 6
  if (display.sm.value) return 8
  if (display.md.value) return 10
  return 12
})

const cardGap = computed(() => {
  if (display.xs.value) return 3
  if (display.sm.value) return 4
  if (display.md.value) return 6
  return 8
})

const cardBorderRadius = computed(() => Math.max(4, cardWidth.value * 0.06) + 'px')

// ---------------------------------------------------------------------------
// Computed styles
// ---------------------------------------------------------------------------
const cardFaceStyle = computed(() => ({
  width: '100%',
  height: '100%',
  backgroundColor: cardFaceBg.value,
  borderRadius: cardBorderRadius.value,
  border: `1px solid ${isDark.value ? '#444' : '#bbb'}`,
  position: 'relative',
  cursor: 'pointer',
  userSelect: 'none',
  transition: 'box-shadow 0.2s ease, transform 0.15s ease',
  boxShadow: '0 1px 3px rgba(0,0,0,0.2)',
}))

const selectedStyle = computed(() => ({
  boxShadow: '0 0 0 3px #FFD600, 0 0 12px rgba(255,214,0,0.5)',
  transform: 'translateY(-4px)',
  zIndex: 100,
}))

const cardBackStyle = computed(() => ({
  width: '100%',
  height: '100%',
  backgroundColor: cardBackBg.value,
  borderRadius: cardBorderRadius.value,
  border: `1px solid ${isDark.value ? '#004D40' : '#00796B'}`,
  position: 'relative',
  cursor: 'pointer',
  userSelect: 'none',
  overflow: 'hidden',
  boxShadow: '0 1px 3px rgba(0,0,0,0.2)',
}))

const cardBackPatternStyle = computed(() => {
  const inset = Math.max(2, cardWidth.value * 0.04) + 'px'
  const radius = Math.max(2, cardWidth.value * 0.03) + 'px'
  return {
    position: 'absolute',
    inset,
    borderRadius: radius,
    border: '2px solid rgba(255,255,255,0.25)',
    background: 'repeating-linear-gradient(45deg, transparent, transparent 4px, rgba(255,255,255,0.06) 4px, rgba(255,255,255,0.06) 8px)',
  }
})

const emptySlotStyle = computed(() => ({
  width: '100%',
  height: '100%',
  borderRadius: cardBorderRadius.value,
  border: '2px dashed rgba(255,255,255,0.2)',
  display: 'flex',
  alignItems: 'center',
  justifyContent: 'center',
  cursor: 'pointer',
  backgroundColor: 'rgba(255,255,255,0.04)',
}))

function cornerStyle(card) {
  return {
    color: isDark.value ? suitColorDark(card.suit) : suitColor(card.suit),
    fontSize: cardFontSize.value,
    lineHeight: '1.1',
    fontWeight: '700',
    textAlign: 'center',
    position: 'absolute',
    padding: Math.max(2, cardWidth.value * 0.04) + 'px',
  }
}

function centerSuitStyle(card) {
  return {
    color: isDark.value ? suitColorDark(card.suit) : suitColor(card.suit),
    fontSize: cardSuitSize.value,
    position: 'absolute',
    top: '50%',
    left: '50%',
    transform: 'translate(-50%, -50%)',
    opacity: 0.85,
  }
}

// ---------------------------------------------------------------------------
// Save / Restore state for undo
// ---------------------------------------------------------------------------
function captureState() {
  return {
    stock: cloneCardArray(stock.value),
    waste: cloneCardArray(waste.value),
    foundations: foundations.value.map(cloneCardArray),
    tableau: tableau.value.map(cloneCardArray),
    score: score.value,
    moves: moves.value,
  }
}

function pushHistory() {
  const state = captureState()
  history.value.push(state)
  if (history.value.length > MAX_HISTORY) {
    history.value.shift()
  }
}

function restoreState(state) {
  stock.value = state.stock
  waste.value = state.waste
  foundations.value = state.foundations
  tableau.value = state.tableau
  score.value = state.score
  moves.value = state.moves
}

// ---------------------------------------------------------------------------
// Game initialization
// ---------------------------------------------------------------------------
function deal() {
  const deck = shuffleDeck(createDeck())
  const newTableau = [[], [], [], [], [], [], []]
  let idx = 0
  for (let col = 0; col < 7; col++) {
    for (let row = 0; row <= col; row++) {
      const card = cloneCard(deck[idx++])
      card.faceUp = (row === col)
      newTableau[col].push(card)
    }
  }
  tableau.value = newTableau
  stock.value = deck.slice(idx).map(c => {
    const cc = cloneCard(c)
    cc.faceUp = false
    return cc
  })
  waste.value = []
  foundations.value = [[], [], [], []]
  score.value = 0
  moves.value = 0
  timerSeconds.value = 0
  gameStarted.value = false
  gameWon.value = false
  gameOverNoMoves.value = false
  autoCompleting.value = false
  selection.value = null
  history.value = []
  stopTimer()
}

function newGame() {
  deal()
}

// ---------------------------------------------------------------------------
// Timer
// ---------------------------------------------------------------------------
function startTimer() {
  if (timerInterval) return
  timerInterval = setInterval(() => {
    timerSeconds.value++
  }, 1000)
}

function stopTimer() {
  if (timerInterval) {
    clearInterval(timerInterval)
    timerInterval = null
  }
}

function ensureStarted() {
  if (!gameStarted.value) {
    gameStarted.value = true
    startTimer()
  }
}

// ---------------------------------------------------------------------------
// Move validation
// ---------------------------------------------------------------------------
function canPlaceOnTableau(card, targetCol) {
  const col = tableau.value[targetCol]
  if (col.length === 0) {
    return card.rank === 'K'
  }
  const topCard = col[col.length - 1]
  if (!topCard.faceUp) return false
  const colorDiff = isRed(card.suit) !== isRed(topCard.suit)
  const rankDiff = rankValue(topCard.rank) - rankValue(card.rank) === 1
  return colorDiff && rankDiff
}

function canPlaceOnFoundation(card, foundationIndex) {
  const pile = foundations.value[foundationIndex]
  if (pile.length === 0) {
    return card.rank === 'A'
  }
  const topCard = pile[pile.length - 1]
  return card.suit === topCard.suit && rankValue(card.rank) - rankValue(topCard.rank) === 1
}

function findFoundationForCard(card) {
  for (let i = 0; i < 4; i++) {
    if (canPlaceOnFoundation(card, i)) return i
  }
  return -1
}

// ---------------------------------------------------------------------------
// Moves
// ---------------------------------------------------------------------------
function drawFromStock() {
  ensureStarted()
  pushHistory()

  if (stock.value.length === 0) {
    if (waste.value.length === 0) return
    stock.value = waste.value.reverse().map(c => {
      c.faceUp = false
      return c
    })
    waste.value = []
  } else {
    const card = stock.value.pop()
    card.faceUp = true
    waste.value.push(card)
  }
  moves.value++
  clearSelection()
}

function moveWasteToFoundation(foundationIndex) {
  if (waste.value.length === 0) return false
  const card = waste.value[waste.value.length - 1]
  if (!canPlaceOnFoundation(card, foundationIndex)) return false

  ensureStarted()
  pushHistory()
  waste.value.pop()
  foundations.value[foundationIndex].push(card)
  score.value += SCORE_FOUNDATION
  moves.value++
  checkWin()
  return true
}

function moveWasteToTableau(colIndex) {
  if (waste.value.length === 0) return false
  const card = waste.value[waste.value.length - 1]
  if (!canPlaceOnTableau(card, colIndex)) return false

  ensureStarted()
  pushHistory()
  waste.value.pop()
  tableau.value[colIndex].push(card)
  score.value += SCORE_TABLEAU_TRANSFER
  moves.value++
  return true
}

function moveTableauToFoundation(fromCol, foundationIndex) {
  const col = tableau.value[fromCol]
  if (col.length === 0) return false
  const card = col[col.length - 1]
  if (!card.faceUp) return false
  if (!canPlaceOnFoundation(card, foundationIndex)) return false

  ensureStarted()
  pushHistory()
  col.pop()
  foundations.value[foundationIndex].push(card)
  score.value += SCORE_FOUNDATION
  flipTopCard(fromCol)
  moves.value++
  checkWin()
  return true
}

function moveTableauToTableau(fromCol, cardIndex, toCol) {
  if (fromCol === toCol) return false
  const srcCol = tableau.value[fromCol]
  if (cardIndex < 0 || cardIndex >= srcCol.length) return false
  const card = srcCol[cardIndex]
  if (!card.faceUp) return false
  if (!canPlaceOnTableau(card, toCol)) return false

  ensureStarted()
  pushHistory()
  const cardsToMove = srcCol.splice(cardIndex)
  tableau.value[toCol].push(...cardsToMove)
  score.value += SCORE_TABLEAU_TRANSFER
  flipTopCard(fromCol)
  moves.value++
  return true
}

function moveFoundationToTableau(foundationIndex, toCol) {
  const pile = foundations.value[foundationIndex]
  if (pile.length === 0) return false
  const card = pile[pile.length - 1]
  if (!canPlaceOnTableau(card, toCol)) return false

  ensureStarted()
  pushHistory()
  pile.pop()
  tableau.value[toCol].push(card)
  score.value -= SCORE_FOUNDATION
  moves.value++
  return true
}

function flipTopCard(colIndex) {
  const col = tableau.value[colIndex]
  if (col.length > 0 && !col[col.length - 1].faceUp) {
    col[col.length - 1].faceUp = true
    score.value += SCORE_FLIP
  }
}

// ---------------------------------------------------------------------------
// Auto-send card to foundation (double-click)
// ---------------------------------------------------------------------------
function autoSendToFoundation(source, colIndex, cardIndex) {
  if (source === 'waste') {
    const card = waste.value[waste.value.length - 1]
    if (!card) return false
    const fi = findFoundationForCard(card)
    if (fi >= 0) {
      moveWasteToFoundation(fi)
      return true
    }
  } else if (source === 'tableau') {
    const col = tableau.value[colIndex]
    if (cardIndex !== col.length - 1) return false
    const card = col[cardIndex]
    if (!card || !card.faceUp) return false
    const fi = findFoundationForCard(card)
    if (fi >= 0) {
      moveTableauToFoundation(colIndex, fi)
      return true
    }
  }
  return false
}

// ---------------------------------------------------------------------------
// Click handling (click-to-move)
// ---------------------------------------------------------------------------
function clearSelection() {
  selection.value = null
}

function isInSelectedRange(colIndex, cardIndex) {
  if (!selection.value) return false
  if (selection.value.source !== 'tableau') return false
  if (selection.value.colIndex !== colIndex) return false
  return cardIndex >= selection.value.cardIndex
}

function onStockClick() {
  clearSelection()
  drawFromStock()
}

function onWasteClick() {
  if (waste.value.length === 0) return

  if (selection.value && selection.value.source === 'waste') {
    clearSelection()
    return
  }
  selection.value = { source: 'waste', colIndex: -1, cardIndex: waste.value.length - 1 }
}

function onWasteDblClick() {
  clearSelection()
  autoSendToFoundation('waste', -1, -1)
}

function onFoundationClick(foundationIndex) {
  if (!selection.value) {
    const pile = foundations.value[foundationIndex]
    if (pile.length > 0) {
      selection.value = { source: 'foundation', colIndex: foundationIndex, cardIndex: pile.length - 1 }
    }
    return
  }

  const sel = selection.value

  if (sel.source === 'waste') {
    moveWasteToFoundation(foundationIndex)
  } else if (sel.source === 'tableau') {
    const col = tableau.value[sel.colIndex]
    if (sel.cardIndex === col.length - 1) {
      moveTableauToFoundation(sel.colIndex, foundationIndex)
    }
  } else if (sel.source === 'foundation') {
    if (sel.colIndex === foundationIndex) {
      clearSelection()
      return
    }
  }

  clearSelection()
}

function onTableauCardClick(colIndex, cardIndex) {
  const col = tableau.value[colIndex]
  const card = col[cardIndex]

  if (!card.faceUp) {
    clearSelection()
    return
  }

  if (!selection.value) {
    selection.value = { source: 'tableau', colIndex, cardIndex }
    return
  }

  const sel = selection.value

  if (sel.source === 'tableau' && sel.colIndex === colIndex && sel.cardIndex === cardIndex) {
    clearSelection()
    return
  }

  let moved = false

  if (sel.source === 'waste') {
    moved = moveWasteToTableau(colIndex)
  } else if (sel.source === 'tableau') {
    moved = moveTableauToTableau(sel.colIndex, sel.cardIndex, colIndex)
  } else if (sel.source === 'foundation') {
    moved = moveFoundationToTableau(sel.colIndex, colIndex)
  }

  if (!moved) {
    selection.value = { source: 'tableau', colIndex, cardIndex }
  } else {
    clearSelection()
  }
}

function onTableauCardDblClick(colIndex, cardIndex) {
  clearSelection()
  autoSendToFoundation('tableau', colIndex, cardIndex)
}

function onTableauEmptyClick(colIndex) {
  if (!selection.value) return

  const sel = selection.value

  if (sel.source === 'waste') {
    moveWasteToTableau(colIndex)
  } else if (sel.source === 'tableau') {
    moveTableauToTableau(sel.colIndex, sel.cardIndex, colIndex)
  } else if (sel.source === 'foundation') {
    moveFoundationToTableau(sel.colIndex, colIndex)
  }

  clearSelection()
}

// ---------------------------------------------------------------------------
// Undo
// ---------------------------------------------------------------------------
function undo() {
  if (history.value.length === 0 || autoCompleting.value) return
  const state = history.value.pop()
  restoreState(state)
  score.value += SCORE_UNDO
  if (score.value < 0) score.value = 0
  clearSelection()
}

// ---------------------------------------------------------------------------
// Win / Loss detection
// ---------------------------------------------------------------------------
function checkWin() {
  const total = foundations.value.reduce((sum, pile) => sum + pile.length, 0)
  if (total === 52) {
    gameWon.value = true
    stopTimer()
    emit('game-over', score.value, {
      time_seconds: timerSeconds.value,
      metadata: { moves: moves.value },
    })
  }
}

function hasAnyMoves() {
  // Check waste -> foundation or tableau
  if (waste.value.length > 0) {
    const card = waste.value[waste.value.length - 1]
    for (let i = 0; i < 4; i++) {
      if (canPlaceOnFoundation(card, i)) return true
    }
    for (let i = 0; i < 7; i++) {
      if (canPlaceOnTableau(card, i)) return true
    }
  }

  // Check stock
  if (stock.value.length > 0) return true

  // Check waste recycling (still unseen combinations possible)
  if (waste.value.length > 1) return true

  // Check tableau -> foundation or tableau -> tableau
  for (let c = 0; c < 7; c++) {
    const col = tableau.value[c]
    for (let r = 0; r < col.length; r++) {
      const card = col[r]
      if (!card.faceUp) continue

      // Top card can go to foundation
      if (r === col.length - 1) {
        for (let f = 0; f < 4; f++) {
          if (canPlaceOnFoundation(card, f)) return true
        }
      }

      // Stack starting at r can go to another column
      for (let tc = 0; tc < 7; tc++) {
        if (tc === c) continue
        if (canPlaceOnTableau(card, tc)) {
          // Avoid counting useless moves: king from empty to empty
          if (card.rank === 'K' && r === 0 && tableau.value[tc].length === 0) continue
          return true
        }
      }
    }
  }

  return false
}

function checkStuck() {
  if (gameWon.value || autoCompleting.value) return
  if (!gameStarted.value) return
  if (!hasAnyMoves()) {
    gameOverNoMoves.value = true
    stopTimer()
    emit('game-over', score.value, {
      time_seconds: timerSeconds.value,
      metadata: { moves: moves.value },
    })
  }
}

// Check for stuck state after each mutation
watch([stock, waste, foundations, tableau], () => {
  nextTick(checkStuck)
}, { deep: true })

// ---------------------------------------------------------------------------
// Auto-complete
// ---------------------------------------------------------------------------
async function doAutoComplete() {
  if (autoCompleting.value) return
  autoCompleting.value = true
  clearSelection()

  const delay = (ms) => new Promise(resolve => setTimeout(resolve, ms))

  let moved = true
  while (moved && !gameWon.value) {
    moved = false

    // Waste to foundation
    if (waste.value.length > 0) {
      const card = waste.value[waste.value.length - 1]
      const fi = findFoundationForCard(card)
      if (fi >= 0) {
        waste.value.pop()
        foundations.value[fi].push(card)
        score.value += SCORE_FOUNDATION
        moves.value++
        moved = true
        checkWin()
        await delay(80)
        continue
      }
    }

    // Tableau columns to foundation
    for (let c = 0; c < 7; c++) {
      const col = tableau.value[c]
      if (col.length === 0) continue
      const card = col[col.length - 1]
      if (!card.faceUp) continue
      const fi = findFoundationForCard(card)
      if (fi >= 0) {
        col.pop()
        foundations.value[fi].push(card)
        score.value += SCORE_FOUNDATION
        flipTopCard(c)
        moves.value++
        moved = true
        checkWin()
        await delay(80)
        break
      }
    }
  }

  autoCompleting.value = false
}

// ---------------------------------------------------------------------------
// Keyboard shortcuts
// ---------------------------------------------------------------------------
function onKeyDown(e) {
  if (e.key === 'z' && (e.ctrlKey || e.metaKey)) {
    e.preventDefault()
    undo()
  }
  if (e.key === 'Escape') {
    clearSelection()
  }
}

// ---------------------------------------------------------------------------
// Compute tableau column height for the spacer element
// ---------------------------------------------------------------------------
function tableauColHeight(col) {
  if (col.length === 0) return 0
  let h = 0
  for (let i = 0; i < col.length - 1; i++) {
    h += col[i].faceUp ? tableauOverlap.value : tableauOverlapFaceDown.value
  }
  h += cardHeight.value
  return h
}

function tableauCardTop(col, ri) {
  let top = 0
  for (let i = 0; i < ri; i++) {
    top += col[i].faceUp ? tableauOverlap.value : tableauOverlapFaceDown.value
  }
  return top
}

// ---------------------------------------------------------------------------
// Lifecycle
// ---------------------------------------------------------------------------
onMounted(() => {
  deal()
  window.addEventListener('keydown', onKeyDown)
})

onUnmounted(() => {
  stopTimer()
  window.removeEventListener('keydown', onKeyDown)
})
</script>

<template>
  <v-card flat class="fill-height d-flex flex-column" :style="{ backgroundColor: tableColor }">
    <!-- Toolbar -->
    <v-toolbar density="compact" color="deep-orange">
      <v-btn icon="mdi-arrow-left" @click="emit('back')" />
      <v-toolbar-title class="text-body-1 text-sm-h6">Solitario</v-toolbar-title>
      <v-spacer />
      <div class="text-body-2 mr-2">
        <v-icon size="small" class="mr-1">mdi-star</v-icon>{{ score }}
      </div>
      <div class="text-body-2 mr-2 mr-sm-4">
        <v-icon size="small" class="mr-1">mdi-timer-outline</v-icon>{{ formattedTime }}
      </div>
      <v-btn icon="mdi-undo" size="small" @click="undo" :disabled="!canUndo" />
      <v-btn icon="mdi-refresh" size="small" @click="newGame" />
    </v-toolbar>

    <!-- Win banner -->
    <v-slide-y-transition>
      <v-alert
        v-if="gameWon"
        type="success"
        variant="tonal"
        prominent
        closable
        class="ma-2"
      >
        <div class="text-h6 font-weight-bold">Felicidades, ganaste!</div>
        <div class="text-body-2">
          Puntos: {{ score }} | Tiempo: {{ formattedTime }} | Movimientos: {{ moves }}
        </div>
        <template #append>
          <v-btn color="success" variant="elevated" @click="newGame" class="ml-2">
            Nuevo juego
          </v-btn>
        </template>
      </v-alert>
    </v-slide-y-transition>

    <!-- No moves banner -->
    <v-slide-y-transition>
      <v-alert
        v-if="gameOverNoMoves && !gameWon"
        type="warning"
        variant="tonal"
        prominent
        closable
        class="ma-2"
      >
        <div class="text-h6 font-weight-bold">Sin movimientos disponibles</div>
        <div class="text-body-2">
          Puntos: {{ score }} | Tiempo: {{ formattedTime }} | Movimientos: {{ moves }}
        </div>
        <template #append>
          <v-btn color="warning" variant="elevated" @click="newGame" class="ml-2">
            Nuevo juego
          </v-btn>
        </template>
      </v-alert>
    </v-slide-y-transition>

    <!-- Auto-complete button -->
    <v-slide-y-transition>
      <div v-if="canAutoComplete && !gameWon" class="d-flex justify-center my-1">
        <v-btn
          color="amber"
          variant="elevated"
          size="small"
          prepend-icon="mdi-auto-fix"
          @click="doAutoComplete"
          :loading="autoCompleting"
        >
          Auto-completar
        </v-btn>
      </div>
    </v-slide-y-transition>

    <!-- Game area -->
    <div
      class="solitaire-table flex-grow-1 overflow-y-auto overflow-x-hidden pa-2 pa-sm-3"
      @click.self="clearSelection"
    >
      <!-- Top row: Stock, Waste, spacer, Foundations -->
      <div
        class="solitaire-top-row d-flex justify-center align-start mb-2 mb-sm-3"
        :style="{ gap: cardGap + 'px' }"
      >
        <!-- Stock pile -->
        <div
          class="solitaire-slot"
          :style="{ width: cardWidth + 'px', height: cardHeight + 'px' }"
          @click="onStockClick"
        >
          <div
            v-if="stock.length > 0"
            class="solitaire-card solitaire-card-back"
            :style="cardBackStyle"
          >
            <div class="solitaire-card-back-pattern" :style="cardBackPatternStyle"></div>
            <div class="solitaire-stock-count" :style="{ fontSize: cardFontSize }">
              {{ stock.length }}
            </div>
          </div>
          <div v-else class="solitaire-empty-slot" :style="emptySlotStyle">
            <v-icon :size="cardWidth * 0.4" color="rgba(255,255,255,0.3)">mdi-refresh</v-icon>
          </div>
        </div>

        <!-- Waste pile -->
        <div
          class="solitaire-slot"
          :style="{ width: cardWidth + 'px', height: cardHeight + 'px' }"
          @click="onWasteClick"
          @dblclick="onWasteDblClick"
        >
          <div
            v-if="waste.length > 0"
            class="solitaire-card solitaire-card-face"
            :style="{
              ...cardFaceStyle,
              ...(selection && selection.source === 'waste' ? selectedStyle : {}),
            }"
          >
            <div class="solitaire-card-corner solitaire-card-corner-tl" :style="cornerStyle(waste[waste.length - 1])">
              <div class="solitaire-card-rank">{{ waste[waste.length - 1].rank }}</div>
              <div class="solitaire-card-suit-small">{{ waste[waste.length - 1].suit }}</div>
            </div>
            <div class="solitaire-card-center" :style="centerSuitStyle(waste[waste.length - 1])">
              {{ waste[waste.length - 1].suit }}
            </div>
            <div class="solitaire-card-corner solitaire-card-corner-br" :style="cornerStyle(waste[waste.length - 1])">
              <div class="solitaire-card-rank">{{ waste[waste.length - 1].rank }}</div>
              <div class="solitaire-card-suit-small">{{ waste[waste.length - 1].suit }}</div>
            </div>
          </div>
          <div v-else class="solitaire-empty-slot" :style="emptySlotStyle"></div>
        </div>

        <!-- Spacer between waste and foundations -->
        <div :style="{ width: cardWidth + 'px' }"></div>

        <!-- Foundation piles (4) -->
        <div
          v-for="(pile, fi) in foundations"
          :key="'f' + fi"
          class="solitaire-slot"
          :style="{ width: cardWidth + 'px', height: cardHeight + 'px' }"
          @click="onFoundationClick(fi)"
        >
          <div
            v-if="pile.length > 0"
            class="solitaire-card solitaire-card-face"
            :style="{
              ...cardFaceStyle,
              ...(selection && selection.source === 'foundation' && selection.colIndex === fi ? selectedStyle : {}),
            }"
          >
            <div class="solitaire-card-corner solitaire-card-corner-tl" :style="cornerStyle(pile[pile.length - 1])">
              <div class="solitaire-card-rank">{{ pile[pile.length - 1].rank }}</div>
              <div class="solitaire-card-suit-small">{{ pile[pile.length - 1].suit }}</div>
            </div>
            <div class="solitaire-card-center" :style="centerSuitStyle(pile[pile.length - 1])">
              {{ pile[pile.length - 1].suit }}
            </div>
            <div class="solitaire-card-corner solitaire-card-corner-br" :style="cornerStyle(pile[pile.length - 1])">
              <div class="solitaire-card-rank">{{ pile[pile.length - 1].rank }}</div>
              <div class="solitaire-card-suit-small">{{ pile[pile.length - 1].suit }}</div>
            </div>
          </div>
          <div v-else class="solitaire-empty-slot solitaire-foundation-empty" :style="emptySlotStyle">
            <span :style="{ fontSize: cardSuitSize, opacity: 0.3 }">{{ SUITS[fi] }}</span>
          </div>
        </div>
      </div>

      <!-- Tableau: 7 columns -->
      <div
        class="solitaire-tableau d-flex justify-center align-start"
        :style="{ gap: cardGap + 'px' }"
      >
        <div
          v-for="(col, ci) in tableau"
          :key="'t' + ci"
          class="solitaire-tableau-col"
          :style="{ width: cardWidth + 'px' }"
          @click.self="onTableauEmptyClick(ci)"
        >
          <!-- Empty column target -->
          <div
            v-if="col.length === 0"
            class="solitaire-empty-slot"
            :style="{
              ...emptySlotStyle,
              width: cardWidth + 'px',
              height: cardHeight + 'px',
            }"
            @click="onTableauEmptyClick(ci)"
          ></div>

          <!-- Cards stacked -->
          <div
            v-for="(card, ri) in col"
            :key="card.id"
            class="solitaire-tableau-card"
            :style="{
              top: tableauCardTop(col, ri) + 'px',
              width: cardWidth + 'px',
              height: cardHeight + 'px',
              zIndex: ri + 1,
            }"
            @click.stop="card.faceUp ? onTableauCardClick(ci, ri) : null"
            @dblclick.stop="card.faceUp ? onTableauCardDblClick(ci, ri) : null"
          >
            <!-- Face up card -->
            <div
              v-if="card.faceUp"
              class="solitaire-card solitaire-card-face"
              :style="{
                ...cardFaceStyle,
                ...(isInSelectedRange(ci, ri) ? selectedStyle : {}),
              }"
            >
              <div class="solitaire-card-corner solitaire-card-corner-tl" :style="cornerStyle(card)">
                <div class="solitaire-card-rank">{{ card.rank }}</div>
                <div class="solitaire-card-suit-small">{{ card.suit }}</div>
              </div>
              <div class="solitaire-card-center" :style="centerSuitStyle(card)">
                {{ card.suit }}
              </div>
              <div class="solitaire-card-corner solitaire-card-corner-br" :style="cornerStyle(card)">
                <div class="solitaire-card-rank">{{ card.rank }}</div>
                <div class="solitaire-card-suit-small">{{ card.suit }}</div>
              </div>
            </div>
            <!-- Face down card -->
            <div v-else class="solitaire-card solitaire-card-back" :style="cardBackStyle">
              <div class="solitaire-card-back-pattern" :style="cardBackPatternStyle"></div>
            </div>
          </div>

          <!-- Invisible spacer to give the column its real height -->
          <div
            v-if="col.length > 0"
            :style="{
              height: tableauColHeight(col) + 'px',
              pointerEvents: 'none',
            }"
          ></div>
        </div>
      </div>
    </div>

    <!-- Bottom bar: hints -->
    <v-sheet
      :color="isDark ? 'grey-darken-4' : 'grey-lighten-4'"
      class="pa-1 d-flex justify-center align-center flex-wrap"
    >
      <span class="text-caption text-medium-emphasis">
        Movimientos: {{ moves }}
      </span>
      <span class="text-caption text-medium-emphasis mx-2">|</span>
      <span class="text-caption text-medium-emphasis">
        Ctrl+Z: Deshacer
      </span>
      <span class="text-caption text-medium-emphasis mx-2">|</span>
      <span class="text-caption text-medium-emphasis">
        Doble clic: Enviar a base
      </span>
    </v-sheet>
  </v-card>
</template>

<style scoped>
.solitaire-table {
  position: relative;
  min-height: 0;
}

.solitaire-top-row {
  flex-wrap: nowrap;
}

.solitaire-slot {
  position: relative;
  flex-shrink: 0;
}

.solitaire-card {
  box-sizing: border-box;
}

.solitaire-card-face:hover {
  filter: brightness(1.05);
}

.solitaire-card-back:hover {
  filter: brightness(1.08);
}

.solitaire-card-corner-tl {
  top: 0;
  left: 0;
}

.solitaire-card-corner-br {
  bottom: 0;
  right: 0;
  transform: rotate(180deg);
}

.solitaire-card-rank {
  font-variant-numeric: tabular-nums;
}

.solitaire-card-suit-small {
  font-size: 0.8em;
  line-height: 1;
}

.solitaire-card-center {
  pointer-events: none;
}

.solitaire-stock-count {
  position: absolute;
  bottom: 4px;
  right: 6px;
  color: rgba(255, 255, 255, 0.7);
  font-weight: 600;
  font-variant-numeric: tabular-nums;
  pointer-events: none;
}

.solitaire-tableau {
  flex-wrap: nowrap;
}

.solitaire-tableau-col {
  position: relative;
  flex-shrink: 0;
  min-height: 0;
}

.solitaire-tableau-card {
  position: absolute;
  left: 0;
  transition: top 0.15s ease;
}

.solitaire-foundation-empty {
  background-color: rgba(255, 255, 255, 0.06) !important;
}
</style>

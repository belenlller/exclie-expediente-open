<script setup>
import { ref, reactive, onMounted, onUnmounted, computed, nextTick } from 'vue'
import { useTheme } from 'vuetify'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const emit = defineEmits(['game-over', 'back'])

const theme = useTheme()
const isDark = computed(() => theme.global.current.value.dark)

// ── Constants ──────────────────────────────────────────────
const COLS = 10
const ROWS = 20
const CELL_SIZE = 28
const PREVIEW_CELL = 18

const COLORS = {
  I: '#26A69A',
  O: '#FFB300',
  T: '#AB47BC',
  S: '#66BB6A',
  Z: '#EF5350',
  J: '#42A5F5',
  L: '#FF7043',
}

// Piece shapes defined as matrices (1 = filled, 0 = empty)
// Rotations are computed programmatically via clockwise matrix rotation
const PIECE_MATRICES = {
  I: [
    [0,0,0,0],
    [1,1,1,1],
    [0,0,0,0],
    [0,0,0,0],
  ],
  O: [
    [1,1],
    [1,1],
  ],
  T: [
    [0,1,0],
    [1,1,1],
    [0,0,0],
  ],
  S: [
    [0,1,1],
    [1,1,0],
    [0,0,0],
  ],
  Z: [
    [1,1,0],
    [0,1,1],
    [0,0,0],
  ],
  J: [
    [1,0,0],
    [1,1,1],
    [0,0,0],
  ],
  L: [
    [0,0,1],
    [1,1,1],
    [0,0,0],
  ],
}

// Rotate a square matrix 90 degrees clockwise
function rotateMatrix(matrix) {
  const n = matrix.length
  const result = []
  for (let r = 0; r < n; r++) {
    result.push([])
    for (let c = 0; c < n; c++) {
      result[r].push(matrix[n - 1 - c][r])
    }
  }
  return result
}

// Extract [row, col] cell positions from a matrix
function matrixToCells(matrix) {
  const cells = []
  for (let r = 0; r < matrix.length; r++) {
    for (let c = 0; c < matrix[r].length; c++) {
      if (matrix[r][c]) cells.push([r, c])
    }
  }
  return cells
}

// Build all 4 rotations for each piece type as cell offsets
const PIECES = {}
for (const [type, baseMatrix] of Object.entries(PIECE_MATRICES)) {
  PIECES[type] = []
  let mat = baseMatrix
  for (let rot = 0; rot < 4; rot++) {
    PIECES[type].push(matrixToCells(mat))
    mat = rotateMatrix(mat)
  }
}

// SRS Wall Kick data — offsets to try when rotation collides
// Format: from_rotation -> to_rotation -> array of [row_offset, col_offset]
const WALL_KICKS_NORMAL = {
  '0>1': [[0,0],[0,-1],[-1,-1],[2,0],[2,-1]],
  '1>2': [[0,0],[0,1],[1,1],[-2,0],[-2,1]],
  '2>3': [[0,0],[0,1],[-1,1],[2,0],[2,1]],
  '3>0': [[0,0],[0,-1],[1,-1],[-2,0],[-2,-1]],
  '1>0': [[0,0],[0,1],[1,1],[-2,0],[-2,1]],
  '2>1': [[0,0],[0,-1],[-1,-1],[2,0],[2,-1]],
  '3>2': [[0,0],[0,-1],[1,-1],[-2,0],[-2,-1]],
  '0>3': [[0,0],[0,1],[-1,1],[2,0],[2,1]],
}

const WALL_KICKS_I = {
  '0>1': [[0,0],[0,-2],[0,1],[-1,-2],[2,1]],
  '1>2': [[0,0],[0,-1],[0,2],[2,-1],[-1,2]],
  '2>3': [[0,0],[0,2],[0,-1],[1,2],[-2,-1]],
  '3>0': [[0,0],[0,1],[0,-2],[-2,1],[1,-2]],
  '1>0': [[0,0],[0,2],[0,-1],[1,2],[-2,-1]],
  '2>1': [[0,0],[0,1],[0,-2],[-2,1],[1,-2]],
  '3>2': [[0,0],[0,-2],[0,1],[-1,-2],[2,1]],
  '0>3': [[0,0],[0,-1],[0,2],[2,-1],[-1,2]],
}

// ── Game State ─────────────────────────────────────────────
const canvasRef = ref(null)
const previewCanvasRef = ref(null)
let ctx = null
let previewCtx = null

const score = ref(0)
const level = ref(1)
const linesCleared = ref(0)
const gameOver = ref(false)
const paused = ref(false)
const gameStarted = ref(false)

// The board is a ROWS x COLS grid; null = empty, string = color of locked piece
let board = []

// Current piece state
const currentPiece = reactive({
  type: null,
  rotation: 0,
  row: 0,
  col: 0,
})

const nextPieceType = ref(null)

let lastDropTime = 0
let animFrameId = null

// Bag randomizer for fair piece distribution
let pieceBag = []

function fillBag() {
  const types = ['I', 'O', 'T', 'S', 'Z', 'J', 'L']
  // Fisher-Yates shuffle
  for (let i = types.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1))
    ;[types[i], types[j]] = [types[j], types[i]]
  }
  pieceBag = types
}

function nextFromBag() {
  if (pieceBag.length === 0) fillBag()
  return pieceBag.pop()
}

// ── Theme Colors ───────────────────────────────────────────
const canvasBg = computed(() => isDark.value ? '#1a1a2e' : '#e8e8e8')
const gridColor = computed(() => isDark.value ? '#252540' : '#d0d0d0')
const ghostOpacity = computed(() => isDark.value ? 0.2 : 0.25)
const textColor = computed(() => isDark.value ? '#E6E1E5' : '#1C1B1F')

// ── Speed ──────────────────────────────────────────────────
const dropSpeed = computed(() => Math.max(100, 800 - (level.value - 1) * 60))

// ── Board Helpers ──────────────────────────────────────────
function createBoard() {
  board = []
  for (let r = 0; r < ROWS; r++) {
    board.push(new Array(COLS).fill(null))
  }
}

function getPieceCells(type, rotation, row, col) {
  const shape = PIECES[type][rotation]
  return shape.map(([dr, dc]) => [row + dr, col + dc])
}

function isValid(type, rotation, row, col) {
  const cells = getPieceCells(type, rotation, row, col)
  for (const [r, c] of cells) {
    // Allow cells above the board (r < 0) for spawn; reject below and sides
    if (r >= ROWS || c < 0 || c >= COLS) return false
    // Only check board collision for rows that are on the board
    if (r >= 0 && board[r][c] !== null) return false
  }
  return true
}

// ── Rotation with Wall Kicks ───────────────────────────────
function tryRotate(direction) {
  // direction: 1 = clockwise, -1 = counter-clockwise
  const oldRot = currentPiece.rotation
  const newRot = ((oldRot + direction) % 4 + 4) % 4
  const type = currentPiece.type

  const kickTable = type === 'I' ? WALL_KICKS_I : WALL_KICKS_NORMAL
  const key = `${oldRot}>${newRot}`
  const kicks = kickTable[key] || [[0,0]]

  for (const [dr, dc] of kicks) {
    if (isValid(type, newRot, currentPiece.row + dr, currentPiece.col + dc)) {
      currentPiece.rotation = newRot
      currentPiece.row += dr
      currentPiece.col += dc
      return true
    }
  }
  return false
}

// ── Ghost Piece ────────────────────────────────────────────
function getGhostRow() {
  let ghostRow = currentPiece.row
  while (isValid(currentPiece.type, currentPiece.rotation, ghostRow + 1, currentPiece.col)) {
    ghostRow++
  }
  return ghostRow
}

// ── Lock Piece & Clear Lines ───────────────────────────────
function lockPiece() {
  const cells = getPieceCells(currentPiece.type, currentPiece.rotation, currentPiece.row, currentPiece.col)
  const color = COLORS[currentPiece.type]
  for (const [r, c] of cells) {
    if (r >= 0 && r < ROWS && c >= 0 && c < COLS) {
      board[r][c] = color
    }
  }
  clearLines()
  spawnPiece()
}

function clearLines() {
  let cleared = 0
  for (let r = ROWS - 1; r >= 0; r--) {
    if (board[r].every(cell => cell !== null)) {
      board.splice(r, 1)
      board.unshift(new Array(COLS).fill(null))
      cleared++
      r++ // Re-check the same row index since rows shifted down
    }
  }
  if (cleared > 0) {
    const multipliers = { 1: 100, 2: 300, 3: 500, 4: 800 }
    score.value += (multipliers[cleared] || cleared * 200) * level.value
    linesCleared.value += cleared
    level.value = Math.floor(linesCleared.value / 10) + 1
  }
}

// ── Piece Spawning ─────────────────────────────────────────
function spawnPiece() {
  const type = nextPieceType.value || nextFromBag()
  nextPieceType.value = nextFromBag()

  currentPiece.type = type
  currentPiece.rotation = 0
  currentPiece.row = 0
  // Center the piece horizontally based on bounding box width
  // I-piece: 4x4 box, col 3 => cells at cols 3-6
  // O-piece: 2x2 box, col 4 => cells at cols 4-5
  // Others:  3x3 box, col 3 => cells at cols 3-5
  if (type === 'I') {
    currentPiece.col = 3
  } else if (type === 'O') {
    currentPiece.col = 4
  } else {
    currentPiece.col = 3
  }

  if (!isValid(currentPiece.type, currentPiece.rotation, currentPiece.row, currentPiece.col)) {
    endGame()
  }
}

// ── Movement ───────────────────────────────────────────────
function moveLeft() {
  if (gameOver.value || paused.value || !currentPiece.type) return
  if (isValid(currentPiece.type, currentPiece.rotation, currentPiece.row, currentPiece.col - 1)) {
    currentPiece.col--
  }
}

function moveRight() {
  if (gameOver.value || paused.value || !currentPiece.type) return
  if (isValid(currentPiece.type, currentPiece.rotation, currentPiece.row, currentPiece.col + 1)) {
    currentPiece.col++
  }
}

function softDrop() {
  if (gameOver.value || paused.value || !currentPiece.type) return
  if (isValid(currentPiece.type, currentPiece.rotation, currentPiece.row + 1, currentPiece.col)) {
    currentPiece.row++
    score.value += 1
  } else {
    lockPiece()
  }
}

function hardDrop() {
  if (gameOver.value || paused.value || !currentPiece.type) return
  let rows = 0
  while (isValid(currentPiece.type, currentPiece.rotation, currentPiece.row + 1, currentPiece.col)) {
    currentPiece.row++
    rows++
  }
  score.value += rows * 2
  lockPiece()
}

function rotatePiece() {
  if (gameOver.value || paused.value || !currentPiece.type) return
  tryRotate(1)
}

// ── Pause / Resume ─────────────────────────────────────────
function togglePause() {
  if (gameOver.value) return
  paused.value = !paused.value
  if (!paused.value) {
    lastDropTime = performance.now()
  }
}

// ── Game Over ──────────────────────────────────────────────
function endGame() {
  gameOver.value = true
  stopLoop()
  emit('game-over', score.value, {
    level: level.value,
    metadata: { lines: linesCleared.value },
  })
}

// ── Drawing ────────────────────────────────────────────────
function drawCell(context, col, row, color, cellSize, offsetX, offsetY, opacity) {
  const x = offsetX + col * cellSize
  const y = offsetY + row * cellSize

  context.globalAlpha = opacity != null ? opacity : 1
  context.fillStyle = color
  context.fillRect(x + 1, y + 1, cellSize - 2, cellSize - 2)

  // Inner highlight (top-left lighter)
  context.fillStyle = 'rgba(255,255,255,0.2)'
  context.fillRect(x + 1, y + 1, cellSize - 2, 3)
  context.fillRect(x + 1, y + 1, 3, cellSize - 2)

  // Inner shadow (bottom-right darker)
  context.fillStyle = 'rgba(0,0,0,0.2)'
  context.fillRect(x + 1, y + cellSize - 4, cellSize - 2, 3)
  context.fillRect(x + cellSize - 4, y + 1, 3, cellSize - 2)

  context.globalAlpha = 1
}

function draw() {
  if (!ctx) return

  const canvasW = COLS * CELL_SIZE
  const canvasH = ROWS * CELL_SIZE

  // Background
  ctx.fillStyle = canvasBg.value
  ctx.fillRect(0, 0, canvasW, canvasH)

  // Grid lines
  ctx.strokeStyle = gridColor.value
  ctx.lineWidth = 0.5
  for (let r = 0; r <= ROWS; r++) {
    ctx.beginPath()
    ctx.moveTo(0, r * CELL_SIZE)
    ctx.lineTo(canvasW, r * CELL_SIZE)
    ctx.stroke()
  }
  for (let c = 0; c <= COLS; c++) {
    ctx.beginPath()
    ctx.moveTo(c * CELL_SIZE, 0)
    ctx.lineTo(c * CELL_SIZE, canvasH)
    ctx.stroke()
  }

  // Locked cells on the board
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      if (board[r][c]) {
        drawCell(ctx, c, r, board[r][c], CELL_SIZE, 0, 0)
      }
    }
  }

  // Ghost piece
  if (currentPiece.type && !gameOver.value) {
    const ghostRow = getGhostRow()
    if (ghostRow !== currentPiece.row) {
      const ghostCells = getPieceCells(currentPiece.type, currentPiece.rotation, ghostRow, currentPiece.col)
      const color = COLORS[currentPiece.type]
      for (const [r, c] of ghostCells) {
        if (r >= 0 && r < ROWS && c >= 0 && c < COLS) {
          drawCell(ctx, c, r, color, CELL_SIZE, 0, 0, ghostOpacity.value)
        }
      }
    }
  }

  // Current piece
  if (currentPiece.type && !gameOver.value) {
    const cells = getPieceCells(currentPiece.type, currentPiece.rotation, currentPiece.row, currentPiece.col)
    const color = COLORS[currentPiece.type]
    for (const [r, c] of cells) {
      if (r >= 0 && r < ROWS && c >= 0 && c < COLS) {
        drawCell(ctx, c, r, color, CELL_SIZE, 0, 0)
      }
    }
  }

  // Pause overlay
  if (paused.value && !gameOver.value) {
    ctx.fillStyle = 'rgba(0,0,0,0.6)'
    ctx.fillRect(0, 0, canvasW, canvasH)
    ctx.fillStyle = '#FFFFFF'
    ctx.font = 'bold 24px "Inter", "Roboto", sans-serif'
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    ctx.fillText(tr('PAUSA'), canvasW / 2, canvasH / 2 - 14)
    ctx.font = '14px "Inter", "Roboto", sans-serif'
    ctx.fillText(tr('Presiona P para continuar'), canvasW / 2, canvasH / 2 + 14)
  }

  // Game over overlay
  if (gameOver.value) {
    ctx.fillStyle = 'rgba(0,0,0,0.7)'
    ctx.fillRect(0, 0, canvasW, canvasH)
    ctx.fillStyle = '#EF5350'
    ctx.font = 'bold 26px "Inter", "Roboto", sans-serif'
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    ctx.fillText(tr('FIN DEL JUEGO'), canvasW / 2, canvasH / 2 - 30)
    ctx.fillStyle = '#FFFFFF'
    ctx.font = '16px "Inter", "Roboto", sans-serif'
    ctx.fillText(tr`Puntos: ${score.value}`, canvasW / 2, canvasH / 2 + 4)
    ctx.fillText(tr`Nivel: ${level.value}  |  Lineas: ${linesCleared.value}`, canvasW / 2, canvasH / 2 + 28)
  }
}

function drawPreview() {
  if (!previewCtx || !nextPieceType.value) return

  const pw = 6 * PREVIEW_CELL
  const ph = 5 * PREVIEW_CELL

  previewCtx.fillStyle = canvasBg.value
  previewCtx.fillRect(0, 0, pw, ph)

  // Draw border
  previewCtx.strokeStyle = gridColor.value
  previewCtx.lineWidth = 1
  previewCtx.strokeRect(0, 0, pw, ph)

  const type = nextPieceType.value
  const shape = PIECES[type][0]
  const color = COLORS[type]

  // Compute bounding box of the piece shape
  let minR = Infinity, maxR = -Infinity, minC = Infinity, maxC = -Infinity
  for (const [dr, dc] of shape) {
    if (dr < minR) minR = dr
    if (dr > maxR) maxR = dr
    if (dc < minC) minC = dc
    if (dc > maxC) maxC = dc
  }
  const pieceW = (maxC - minC + 1) * PREVIEW_CELL
  const pieceH = (maxR - minR + 1) * PREVIEW_CELL
  const offsetX = (pw - pieceW) / 2 - minC * PREVIEW_CELL
  const offsetY = (ph - pieceH) / 2 - minR * PREVIEW_CELL

  for (const [dr, dc] of shape) {
    drawCell(previewCtx, dc, dr, color, PREVIEW_CELL, offsetX, offsetY)
  }
}

// ── Game Loop ──────────────────────────────────────────────
function gameLoop(timestamp) {
  if (gameOver.value) {
    draw()
    drawPreview()
    return
  }

  if (!paused.value && currentPiece.type) {
    if (timestamp - lastDropTime >= dropSpeed.value) {
      lastDropTime = timestamp
      if (isValid(currentPiece.type, currentPiece.rotation, currentPiece.row + 1, currentPiece.col)) {
        currentPiece.row++
      } else {
        lockPiece()
      }
    }
  }

  draw()
  drawPreview()
  animFrameId = requestAnimationFrame(gameLoop)
}

function startLoop() {
  lastDropTime = performance.now()
  animFrameId = requestAnimationFrame(gameLoop)
}

function stopLoop() {
  if (animFrameId) {
    cancelAnimationFrame(animFrameId)
    animFrameId = null
  }
}

// ── Keyboard Input ─────────────────────────────────────────
function handleKeyDown(e) {
  if (!gameStarted.value) return

  switch (e.code) {
    case 'ArrowLeft':
      e.preventDefault()
      moveLeft()
      break
    case 'ArrowRight':
      e.preventDefault()
      moveRight()
      break
    case 'ArrowUp':
      e.preventDefault()
      rotatePiece()
      break
    case 'ArrowDown':
      e.preventDefault()
      softDrop()
      break
    case 'Space':
      e.preventDefault()
      hardDrop()
      break
    case 'KeyP':
      e.preventDefault()
      togglePause()
      break
  }
}

// ── Start / Restart ────────────────────────────────────────
function startGame() {
  createBoard()
  score.value = 0
  level.value = 1
  linesCleared.value = 0
  gameOver.value = false
  paused.value = false
  pieceBag = []
  fillBag()
  nextPieceType.value = null
  currentPiece.type = null
  currentPiece.rotation = 0
  currentPiece.row = 0
  currentPiece.col = 0

  stopLoop()
  gameStarted.value = true
  spawnPiece()
  startLoop()
}

// ── Lifecycle ──────────────────────────────────────────────
onMounted(() => {
  nextTick(() => {
    const canvas = canvasRef.value
    if (canvas) {
      canvas.width = COLS * CELL_SIZE
      canvas.height = ROWS * CELL_SIZE
      ctx = canvas.getContext('2d')
    }
    const previewCanvas = previewCanvasRef.value
    if (previewCanvas) {
      previewCanvas.width = 6 * PREVIEW_CELL
      previewCanvas.height = 5 * PREVIEW_CELL
      previewCtx = previewCanvas.getContext('2d')
    }
    startGame()
  })

  window.addEventListener('keydown', handleKeyDown)
})

onUnmounted(() => {
  stopLoop()
  window.removeEventListener('keydown', handleKeyDown)
})
</script>

<template>
  <v-card flat class="fill-height d-flex flex-column" style="overflow: hidden;">
    <!-- Toolbar -->
    <v-toolbar density="compact" color="purple">
      <v-btn icon="mdi-arrow-left" @click="emit('back')" />
      <v-toolbar-title class="text-body-1 font-weight-bold">Bloques</v-toolbar-title>
      <v-spacer />
      <div class="text-body-2 mr-2">Puntos: {{ score }}</div>
      <div class="text-body-2 mr-2">Nivel: {{ level }}</div>
      <div class="text-body-2 mr-4">Lineas: {{ linesCleared }}</div>
      <v-btn v-if="!gameOver" icon @click="togglePause">
        <v-icon>{{ paused ? 'mdi-play' : 'mdi-pause' }}</v-icon>
      </v-btn>
    </v-toolbar>

    <!-- Game Area -->
    <div
      class="d-flex flex-column align-center justify-center flex-grow-1 pa-3"
      style="overflow-y: auto;"
    >
      <div class="d-flex align-start justify-center" style="gap: 12px;">
        <!-- Main Canvas -->
        <div
          style="border: 2px solid rgba(128,128,128,0.4); border-radius: 4px; line-height: 0;"
        >
          <canvas ref="canvasRef" style="display: block;" />
        </div>

        <!-- Side Panel: Next Piece + Stats -->
        <div class="d-flex flex-column" style="gap: 8px; min-width: 108px;">
          <!-- Next piece label -->
          <div
            class="text-caption font-weight-medium text-center"
            :style="{ color: textColor }"
          >
            SIGUIENTE
          </div>
          <div
            style="border: 1px solid rgba(128,128,128,0.3); border-radius: 4px; line-height: 0;"
          >
            <canvas ref="previewCanvasRef" style="display: block;" />
          </div>

          <!-- Stats cards -->
          <v-card
            variant="tonal"
            color="purple"
            class="pa-2 text-center"
            density="compact"
          >
            <div class="text-overline" style="line-height: 1.2;">PUNTOS</div>
            <div class="text-h6 font-weight-bold" style="line-height: 1.3;">{{ score }}</div>
          </v-card>
          <v-card
            variant="tonal"
            color="teal"
            class="pa-2 text-center"
            density="compact"
          >
            <div class="text-overline" style="line-height: 1.2;">NIVEL</div>
            <div class="text-h6 font-weight-bold" style="line-height: 1.3;">{{ level }}</div>
          </v-card>
          <v-card
            variant="tonal"
            color="cyan"
            class="pa-2 text-center"
            density="compact"
          >
            <div class="text-overline" style="line-height: 1.2;">LINEAS</div>
            <div class="text-h6 font-weight-bold" style="line-height: 1.3;">{{ linesCleared }}</div>
          </v-card>

          <!-- Restart button -->
          <v-btn
            v-if="gameOver"
            color="purple"
            variant="flat"
            block
            @click="startGame"
            prepend-icon="mdi-restart"
          >
            Reiniciar
          </v-btn>
        </div>
      </div>

      <!-- Mobile Touch Controls -->
      <div class="d-flex d-sm-none flex-column align-center mt-3" style="gap: 8px; width: 100%; max-width: 320px;">
        <!-- Top row: rotation -->
        <div class="d-flex justify-center" style="gap: 8px;">
          <v-btn
            icon
            size="large"
            color="purple"
            variant="tonal"
            @click="rotatePiece"
            :disabled="gameOver || paused"
          >
            <v-icon size="28">mdi-rotate-right</v-icon>
          </v-btn>
        </div>
        <!-- Middle row: left, hard drop, right -->
        <div class="d-flex justify-center align-center" style="gap: 8px;">
          <v-btn
            icon
            size="large"
            color="teal"
            variant="tonal"
            @click="moveLeft"
            :disabled="gameOver || paused"
          >
            <v-icon size="28">mdi-chevron-left</v-icon>
          </v-btn>
          <v-btn
            icon
            size="x-large"
            color="red"
            variant="flat"
            @click="hardDrop"
            :disabled="gameOver || paused"
          >
            <v-icon size="32">mdi-chevron-double-down</v-icon>
          </v-btn>
          <v-btn
            icon
            size="large"
            color="teal"
            variant="tonal"
            @click="moveRight"
            :disabled="gameOver || paused"
          >
            <v-icon size="28">mdi-chevron-right</v-icon>
          </v-btn>
        </div>
        <!-- Bottom row: soft drop -->
        <div class="d-flex justify-center" style="gap: 8px;">
          <v-btn
            icon
            size="large"
            color="amber"
            variant="tonal"
            @click="softDrop"
            :disabled="gameOver || paused"
          >
            <v-icon size="28">mdi-chevron-down</v-icon>
          </v-btn>
        </div>
      </div>

      <!-- Desktop keyboard hint -->
      <div
        class="d-none d-sm-block text-caption text-center mt-2"
        :style="{ color: textColor, opacity: 0.5 }"
      >
        Controles: Flechas = mover/rotar | Espacio = caida rapida | P = pausa
      </div>
    </div>
  </v-card>
</template>

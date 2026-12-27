<script setup>
import { ref, onMounted, onUnmounted, computed, watch, nextTick } from 'vue'
import { useTheme } from 'vuetify'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

// ── Emits & Props ──────────────────────────────────────────────────────
const emit = defineEmits(['game-over', 'back'])

const props = defineProps({
  initialHighScore: {
    type: Number,
    default: 0,
  },
})

// ── Theme ──────────────────────────────────────────────────────────────
const theme = useTheme()
const isDark = computed(() => theme.global.current.value.dark)

const colors = computed(() => {
  if (isDark.value) {
    return {
      background: '#1e1e1e',
      grid: '#2a2a2a',
      snake: '#26A69A',
      snakeHead: '#4DB6AC',
      snakeStroke: '#00897B',
      food: '#FFB300',
      foodGlow: 'rgba(255, 179, 0, 0.3)',
      text: '#E0E0E0',
      overlay: 'rgba(0, 0, 0, 0.75)',
    }
  }
  return {
    background: '#f5f5f5',
    grid: '#e0e0e0',
    snake: '#00897B',
    snakeHead: '#00695C',
    snakeStroke: '#004D40',
    food: '#FF8F00',
    foodGlow: 'rgba(255, 143, 0, 0.25)',
    text: '#212121',
    overlay: 'rgba(255, 255, 255, 0.80)',
  }
})

// ── Constants ──────────────────────────────────────────────────────────
const GRID_SIZE = 20
const CELL_SIZE = 20
const CANVAS_SIZE = GRID_SIZE * CELL_SIZE // 400px
const INITIAL_SPEED = 150
const SPEED_DECREMENT = 5
const FOODS_PER_SPEEDUP = 5
const MIN_SPEED = 60
const SCORE_PER_FOOD = 10
const INITIAL_LENGTH = 3

// ── Directions ─────────────────────────────────────────────────────────
const DIR = {
  UP: { x: 0, y: -1 },
  DOWN: { x: 0, y: 1 },
  LEFT: { x: -1, y: 0 },
  RIGHT: { x: 1, y: 0 },
}

// ── Reactive State ─────────────────────────────────────────────────────
const canvasRef = ref(null)
const score = ref(0)
const highScore = ref(props.initialHighScore)
const gameOver = ref(false)
const paused = ref(false)
const gameStarted = ref(false)
const foodsEaten = ref(0)
const snakeLength = ref(INITIAL_LENGTH)

let snake = []
let direction = { ...DIR.RIGHT }
let nextDirection = { ...DIR.RIGHT }
let food = { x: 0, y: 0 }
let gameInterval = null
let ctx = null
let animationFrame = null

// Pulse animation for food
let foodPulse = 0
let foodPulseDir = 1

// ── Computed ───────────────────────────────────────────────────────────
const currentSpeed = computed(() => {
  const speedups = Math.floor(foodsEaten.value / FOODS_PER_SPEEDUP)
  return Math.max(MIN_SPEED, INITIAL_SPEED - speedups * SPEED_DECREMENT)
})

const speedLabel = computed(() => {
  const pct = Math.round(((INITIAL_SPEED - currentSpeed.value) / (INITIAL_SPEED - MIN_SPEED)) * 100)
  return pct
})

// ── Snake Initialization ───────────────────────────────────────────────
function initSnake() {
  const centerX = Math.floor(GRID_SIZE / 2)
  const centerY = Math.floor(GRID_SIZE / 2)
  snake = []
  for (let i = INITIAL_LENGTH - 1; i >= 0; i--) {
    snake.push({ x: centerX - i, y: centerY })
  }
}

function spawnFood() {
  let candidate
  let attempts = 0
  do {
    candidate = {
      x: Math.floor(Math.random() * GRID_SIZE),
      y: Math.floor(Math.random() * GRID_SIZE),
    }
    attempts++
  } while (snake.some(s => s.x === candidate.x && s.y === candidate.y) && attempts < 400)
  food = candidate
}

// ── Game Loop ──────────────────────────────────────────────────────────
function tick() {
  if (paused.value || gameOver.value) return

  // Apply the queued direction
  direction = { ...nextDirection }

  // Calculate new head position
  const head = snake[snake.length - 1]
  const newHead = {
    x: head.x + direction.x,
    y: head.y + direction.y,
  }

  // Wall collision
  if (newHead.x < 0 || newHead.x >= GRID_SIZE || newHead.y < 0 || newHead.y >= GRID_SIZE) {
    endGame()
    return
  }

  // Self collision (check against all segments except the tail which will move)
  const willGrow = newHead.x === food.x && newHead.y === food.y
  const bodyToCheck = willGrow ? snake : snake.slice(1)
  if (bodyToCheck.some(s => s.x === newHead.x && s.y === newHead.y)) {
    endGame()
    return
  }

  // Move snake
  snake.push(newHead)

  if (willGrow) {
    // Ate food
    foodsEaten.value++
    score.value += SCORE_PER_FOOD
    snakeLength.value = snake.length
    if (score.value > highScore.value) {
      highScore.value = score.value
    }
    spawnFood()
    // Restart interval with new speed
    restartInterval()
  } else {
    snake.shift()
  }
}

function endGame() {
  gameOver.value = true
  clearGameInterval()
  cancelAnimationFrame(animationFrame)
  draw() // Final frame
  snakeLength.value = snake.length
  emit('game-over', score.value, { metadata: { length: snake.length } })
}

function restartInterval() {
  clearGameInterval()
  gameInterval = setInterval(tick, currentSpeed.value)
}

function clearGameInterval() {
  if (gameInterval) {
    clearInterval(gameInterval)
    gameInterval = null
  }
}

// ── Drawing ────────────────────────────────────────────────────────────
function draw() {
  if (!ctx) return
  const c = colors.value

  // Background
  ctx.fillStyle = c.background
  ctx.fillRect(0, 0, CANVAS_SIZE, CANVAS_SIZE)

  // Grid lines
  ctx.strokeStyle = c.grid
  ctx.lineWidth = 0.5
  for (let i = 0; i <= GRID_SIZE; i++) {
    ctx.beginPath()
    ctx.moveTo(i * CELL_SIZE, 0)
    ctx.lineTo(i * CELL_SIZE, CANVAS_SIZE)
    ctx.stroke()
    ctx.beginPath()
    ctx.moveTo(0, i * CELL_SIZE)
    ctx.lineTo(CANVAS_SIZE, i * CELL_SIZE)
    ctx.stroke()
  }

  // Food with pulse effect
  foodPulse += 0.06 * foodPulseDir
  if (foodPulse > 1) foodPulseDir = -1
  if (foodPulse < 0) foodPulseDir = 1
  const pulseRadius = 2 + foodPulse * 3

  // Food glow
  const foodCenterX = food.x * CELL_SIZE + CELL_SIZE / 2
  const foodCenterY = food.y * CELL_SIZE + CELL_SIZE / 2
  const gradient = ctx.createRadialGradient(
    foodCenterX, foodCenterY, 2,
    foodCenterX, foodCenterY, CELL_SIZE + pulseRadius,
  )
  gradient.addColorStop(0, c.foodGlow)
  gradient.addColorStop(1, 'transparent')
  ctx.fillStyle = gradient
  ctx.fillRect(
    food.x * CELL_SIZE - pulseRadius,
    food.y * CELL_SIZE - pulseRadius,
    CELL_SIZE + pulseRadius * 2,
    CELL_SIZE + pulseRadius * 2,
  )

  // Food body (rounded)
  ctx.fillStyle = c.food
  ctx.beginPath()
  ctx.arc(foodCenterX, foodCenterY, CELL_SIZE / 2 - 2, 0, Math.PI * 2)
  ctx.fill()

  // Snake body
  snake.forEach((segment, index) => {
    const isHead = index === snake.length - 1
    const x = segment.x * CELL_SIZE
    const y = segment.y * CELL_SIZE
    const padding = 1

    // Body gradient: tail fades slightly
    const alpha = 0.6 + 0.4 * (index / (snake.length - 1))

    if (isHead) {
      // Head is distinct
      ctx.fillStyle = c.snakeHead
      roundRect(ctx, x + padding, y + padding, CELL_SIZE - padding * 2, CELL_SIZE - padding * 2, 5)
      ctx.fill()
      ctx.strokeStyle = c.snakeStroke
      ctx.lineWidth = 1.5
      roundRect(ctx, x + padding, y + padding, CELL_SIZE - padding * 2, CELL_SIZE - padding * 2, 5)
      ctx.stroke()

      // Eyes
      drawEyes(ctx, x, y)
    } else {
      ctx.globalAlpha = alpha
      ctx.fillStyle = c.snake
      roundRect(ctx, x + padding, y + padding, CELL_SIZE - padding * 2, CELL_SIZE - padding * 2, 4)
      ctx.fill()
      ctx.globalAlpha = 1
    }
  })

  // Game Over overlay
  if (gameOver.value) {
    ctx.fillStyle = c.overlay
    ctx.fillRect(0, 0, CANVAS_SIZE, CANVAS_SIZE)

    ctx.fillStyle = c.food
    ctx.font = 'bold 28px "Inter", "DM Sans", sans-serif'
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    ctx.fillText(tr('Game Over'), CANVAS_SIZE / 2, CANVAS_SIZE / 2 - 20)

    ctx.fillStyle = c.text
    ctx.font = '16px "Inter", "DM Sans", sans-serif'
    ctx.fillText(tr`Puntos: ${score.value}`, CANVAS_SIZE / 2, CANVAS_SIZE / 2 + 15)
  }

  // Paused overlay
  if (paused.value && !gameOver.value) {
    ctx.fillStyle = c.overlay
    ctx.fillRect(0, 0, CANVAS_SIZE, CANVAS_SIZE)

    ctx.fillStyle = c.text
    ctx.font = 'bold 24px "Inter", "DM Sans", sans-serif'
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    ctx.fillText(tr('Pausa'), CANVAS_SIZE / 2, CANVAS_SIZE / 2)
  }

  if (!gameOver.value) {
    animationFrame = requestAnimationFrame(draw)
  }
}

function roundRect(context, x, y, w, h, r) {
  context.beginPath()
  context.moveTo(x + r, y)
  context.lineTo(x + w - r, y)
  context.quadraticCurveTo(x + w, y, x + w, y + r)
  context.lineTo(x + w, y + h - r)
  context.quadraticCurveTo(x + w, y + h, x + w - r, y + h)
  context.lineTo(x + r, y + h)
  context.quadraticCurveTo(x, y + h, x, y + h - r)
  context.lineTo(x, y + r)
  context.quadraticCurveTo(x, y, x + r, y)
  context.closePath()
}

function drawEyes(context, x, y) {
  const eyeSize = 3
  const pupilSize = 1.5

  // Eye positions based on direction
  let eye1, eye2
  if (direction.x === 1) { // Right
    eye1 = { x: x + 14, y: y + 5 }
    eye2 = { x: x + 14, y: y + 13 }
  } else if (direction.x === -1) { // Left
    eye1 = { x: x + 6, y: y + 5 }
    eye2 = { x: x + 6, y: y + 13 }
  } else if (direction.y === -1) { // Up
    eye1 = { x: x + 5, y: y + 6 }
    eye2 = { x: x + 13, y: y + 6 }
  } else { // Down
    eye1 = { x: x + 5, y: y + 14 }
    eye2 = { x: x + 13, y: y + 14 }
  }

  // White of eyes
  context.fillStyle = '#FFFFFF'
  context.beginPath()
  context.arc(eye1.x, eye1.y, eyeSize, 0, Math.PI * 2)
  context.fill()
  context.beginPath()
  context.arc(eye2.x, eye2.y, eyeSize, 0, Math.PI * 2)
  context.fill()

  // Pupils
  context.fillStyle = '#212121'
  context.beginPath()
  context.arc(eye1.x, eye1.y, pupilSize, 0, Math.PI * 2)
  context.fill()
  context.beginPath()
  context.arc(eye2.x, eye2.y, pupilSize, 0, Math.PI * 2)
  context.fill()
}

// ── Controls ───────────────────────────────────────────────────────────
function handleKeydown(e) {
  if (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', ' '].includes(e.key)) {
    e.preventDefault()
  }

  if (gameOver.value) {
    if (e.key === 'Enter' || e.key === ' ') {
      restartGame()
    }
    return
  }

  if (e.key === ' ' || e.key === 'Escape') {
    togglePause()
    return
  }

  if (paused.value) return

  switch (e.key) {
    case 'ArrowUp':
    case 'w':
    case 'W':
      if (direction.y !== 1) nextDirection = { ...DIR.UP }
      break
    case 'ArrowDown':
    case 's':
    case 'S':
      if (direction.y !== -1) nextDirection = { ...DIR.DOWN }
      break
    case 'ArrowLeft':
    case 'a':
    case 'A':
      if (direction.x !== 1) nextDirection = { ...DIR.LEFT }
      break
    case 'ArrowRight':
    case 'd':
    case 'D':
      if (direction.x !== -1) nextDirection = { ...DIR.RIGHT }
      break
  }
}

function changeDirection(dir) {
  if (gameOver.value || paused.value) return

  switch (dir) {
    case 'up':
      if (direction.y !== 1) nextDirection = { ...DIR.UP }
      break
    case 'down':
      if (direction.y !== -1) nextDirection = { ...DIR.DOWN }
      break
    case 'left':
      if (direction.x !== 1) nextDirection = { ...DIR.LEFT }
      break
    case 'right':
      if (direction.x !== -1) nextDirection = { ...DIR.RIGHT }
      break
  }
}

// ── Touch / Swipe Support ──────────────────────────────────────────────
let touchStartX = 0
let touchStartY = 0
let touchStartTime = 0

function handleTouchStart(e) {
  const touch = e.touches[0]
  touchStartX = touch.clientX
  touchStartY = touch.clientY
  touchStartTime = Date.now()
}

function handleTouchEnd(e) {
  const touch = e.changedTouches[0]
  const dx = touch.clientX - touchStartX
  const dy = touch.clientY - touchStartY
  const dt = Date.now() - touchStartTime

  // Only register swipes that are fast enough and long enough
  if (dt > 500 || (Math.abs(dx) < 20 && Math.abs(dy) < 20)) return

  if (Math.abs(dx) > Math.abs(dy)) {
    // Horizontal swipe
    if (dx > 0) {
      changeDirection('right')
    } else {
      changeDirection('left')
    }
  } else {
    // Vertical swipe
    if (dy > 0) {
      changeDirection('down')
    } else {
      changeDirection('up')
    }
  }
}

// ── Game Control ───────────────────────────────────────────────────────
function togglePause() {
  if (gameOver.value) return
  paused.value = !paused.value
  if (!paused.value) {
    restartInterval()
  } else {
    clearGameInterval()
  }
}

function startGame() {
  gameStarted.value = true
  score.value = 0
  foodsEaten.value = 0
  gameOver.value = false
  paused.value = false

  direction = { ...DIR.RIGHT }
  nextDirection = { ...DIR.RIGHT }
  foodPulse = 0
  foodPulseDir = 1

  initSnake()
  spawnFood()
  snakeLength.value = snake.length

  nextTick(() => {
    const canvas = canvasRef.value
    if (canvas) {
      ctx = canvas.getContext('2d')
      cancelAnimationFrame(animationFrame)
      draw()
      restartInterval()
    }
  })
}

function restartGame() {
  clearGameInterval()
  cancelAnimationFrame(animationFrame)
  startGame()
}

// ── Lifecycle ──────────────────────────────────────────────────────────
onMounted(() => {
  window.addEventListener('keydown', handleKeydown)
  startGame()
})

onUnmounted(() => {
  window.removeEventListener('keydown', handleKeydown)
  clearGameInterval()
  cancelAnimationFrame(animationFrame)
})

// Redraw when theme changes
watch(isDark, () => {
  if (!gameOver.value && !paused.value) return
  // Force a single redraw for static screens
  nextTick(() => draw())
})
</script>

<template>
  <v-card flat class="fill-height d-flex flex-column" rounded="lg">
    <!-- Toolbar -->
    <v-toolbar density="compact" color="teal">
      <v-btn icon="mdi-arrow-left" variant="text" @click="emit('back')" />
      <v-toolbar-title class="text-body-1 font-weight-bold">
        Serpiente
      </v-toolbar-title>
      <v-spacer />
      <v-chip
        size="small"
        variant="tonal"
        color="white"
        class="mr-2"
        prepend-icon="mdi-trophy"
      >
        {{ highScore }}
      </v-chip>
      <v-chip
        size="small"
        variant="elevated"
        color="amber"
        class="mr-2"
        prepend-icon="mdi-star"
      >
        {{ score }}
      </v-chip>
      <v-btn
        v-if="!gameOver"
        icon
        variant="text"
        size="small"
        @click="togglePause"
      >
        <v-icon>{{ paused ? 'mdi-play' : 'mdi-pause' }}</v-icon>
      </v-btn>
    </v-toolbar>

    <!-- Stats Bar -->
    <div class="d-flex align-center justify-space-between px-4 py-2" style="min-height: 36px;">
      <div class="d-flex align-center ga-3">
        <span class="text-caption text-medium-emphasis">
          <v-icon size="14" class="mr-1">mdi-snake</v-icon>
          Largo: {{ snakeLength }}
        </span>
        <span class="text-caption text-medium-emphasis">
          <v-icon size="14" class="mr-1">mdi-speedometer</v-icon>
          Velocidad: +{{ speedLabel }}%
        </span>
      </div>
      <span class="text-caption text-medium-emphasis">
        <v-icon size="14" class="mr-1">mdi-food-apple</v-icon>
        Comida: {{ foodsEaten }}
      </span>
    </div>

    <v-divider />

    <!-- Game Canvas Area -->
    <div class="d-flex flex-column align-center justify-center flex-grow-1 pa-4">
      <div
        style="position: relative; line-height: 0;"
        @touchstart.passive="handleTouchStart"
        @touchend.passive="handleTouchEnd"
      >
        <canvas
          ref="canvasRef"
          :width="CANVAS_SIZE"
          :height="CANVAS_SIZE"
          :style="{
            borderRadius: '8px',
            border: `2px solid ${isDark ? '#333' : '#ccc'}`,
            maxWidth: '100%',
            touchAction: 'none',
          }"
        />

        <!-- Game Over Overlay Buttons -->
        <div
          v-if="gameOver"
          style="position: absolute; bottom: 40px; left: 50%; transform: translateX(-50%); z-index: 2;"
          class="d-flex ga-2"
        >
          <v-btn
            color="teal"
            variant="elevated"
            prepend-icon="mdi-restart"
            @click="restartGame"
          >
            Reiniciar
          </v-btn>
        </div>
      </div>

      <!-- Mobile Directional Buttons -->
      <div class="d-flex d-sm-none flex-column align-center mt-4">
        <v-btn
          icon="mdi-chevron-up"
          color="teal"
          variant="tonal"
          size="large"
          class="mb-1"
          @click="changeDirection('up')"
        />
        <div class="d-flex ga-1">
          <v-btn
            icon="mdi-chevron-left"
            color="teal"
            variant="tonal"
            size="large"
            @click="changeDirection('left')"
          />
          <v-btn
            icon="mdi-circle-small"
            variant="text"
            size="large"
            disabled
          />
          <v-btn
            icon="mdi-chevron-right"
            color="teal"
            variant="tonal"
            size="large"
            @click="changeDirection('right')"
          />
        </div>
        <v-btn
          icon="mdi-chevron-down"
          color="teal"
          variant="tonal"
          size="large"
          class="mt-1"
          @click="changeDirection('down')"
        />
      </div>
    </div>

    <!-- Footer with keyboard hints (desktop only) -->
    <v-divider />
    <div class="d-none d-sm-flex align-center justify-center px-4 py-2 ga-4">
      <span class="text-caption text-medium-emphasis">
        <v-icon size="12" class="mr-1">mdi-keyboard</v-icon>
        Flechas / WASD para mover
      </span>
      <span class="text-caption text-medium-emphasis">
        <v-icon size="12" class="mr-1">mdi-keyboard-space</v-icon>
        Espacio para pausar
      </span>
      <span class="text-caption text-medium-emphasis">
        <v-icon size="12" class="mr-1">mdi-keyboard-return</v-icon>
        Enter para reiniciar
      </span>
    </div>
  </v-card>
</template>

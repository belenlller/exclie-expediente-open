<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue';
import { useBackgroundAnimation } from '@/composables/useBackgroundAnimation';

const { activeAnimation } = useBackgroundAnimation();

const container = ref(null);
let intervalId = null;

// ─── Sakura ───
function crearPetalo() {
  if (!container.value) return;
  const el = document.createElement('div');
  el.className = 'anim-petalo';

  el.style.left = Math.random() * 100 + 'vw';
  const size = Math.random() * 10 + 5;
  el.style.width = size + 'px';
  el.style.height = (size * 1.5) + 'px';

  const fall = Math.random() * 5 + 7;
  const sway = Math.random() * 3 + 2;
  el.style.animation = `anim-fall ${fall}s linear forwards, anim-sway ${sway}s ease-in-out infinite alternate`;

  container.value.appendChild(el);
  setTimeout(() => el.remove(), fall * 1000);
}

// ─── Lluvia ───
function crearGota() {
  if (!container.value) return;
  const el = document.createElement('div');
  el.className = 'anim-gota';

  el.style.left = (Math.random() * 110) + 'vw';
  const h = Math.random() * 20 + 15;
  el.style.height = h + 'px';

  const fall = Math.random() * 0.4 + 0.4;
  el.style.animation = `anim-rain ${fall}s linear forwards`;

  container.value.appendChild(el);
  setTimeout(() => el.remove(), fall * 1000);
}

// ─── Particulas AI ───
const COLORES_AI = ['#4285f4', '#a855f7', '#ec4899', '#06b6d4', '#8b5cf6'];

function crearParticulas() {
  if (!container.value) return;
  container.value.innerHTML = '';

  for (let i = 0; i < 25; i++) {
    const wrapper = document.createElement('div');
    wrapper.className = 'anim-orbit';
    wrapper.style.left = (Math.random() * 100) + 'vw';
    wrapper.style.top = (Math.random() * 100) + 'vh';

    const radio = Math.random() * 200 + 50;
    wrapper.style.setProperty('--radio', radio + 'px');

    const dur = Math.random() * 25 + 15;
    const dir = Math.random() > 0.5 ? 'normal' : 'reverse';
    wrapper.style.animation = `anim-rotate ${dur}s linear infinite ${dir}`;

    const dot = document.createElement('div');
    dot.className = 'anim-particle';
    const size = Math.random() * 70 + 30;
    dot.style.width = size + 'px';
    dot.style.height = size + 'px';
    dot.style.backgroundColor = COLORES_AI[Math.floor(Math.random() * COLORES_AI.length)];

    const pulse = Math.random() * 4 + 3;
    const delay = Math.random() * 5;
    dot.style.animation = `anim-pulse ${pulse}s ease-in-out infinite alternate ${delay}s`;

    wrapper.appendChild(dot);
    container.value.appendChild(wrapper);
  }
}

// ─── Motor de arranque / parada ───
function stop() {
  if (intervalId) {
    clearInterval(intervalId);
    intervalId = null;
  }
  if (container.value) container.value.innerHTML = '';
}

// Quien pidió «reducir movimiento» en su sistema no recibe el fondo animado (WCAG 2.3.3): ni se dibuja ni se crean
// elementos cada pocos milisegundos. La elección queda guardada y vuelve si el sistema deja de pedirlo.
const movimientoReducido = typeof window !== 'undefined'
  && typeof window.matchMedia === 'function'
  && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function start(type) {
  stop();
  if (movimientoReducido) return;
  if (type === 'sakura') {
    intervalId = setInterval(crearPetalo, 400);
  } else if (type === 'lluvia') {
    intervalId = setInterval(crearGota, 20);
  } else if (type === 'particulas') {
    crearParticulas();
  }
}

watch(activeAnimation, (newVal) => {
  if (newVal === 'off') {
    stop();
  } else {
    start(newVal);
  }
});

onMounted(() => {
  if (activeAnimation.value !== 'off') {
    start(activeAnimation.value);
  }
});

onBeforeUnmount(() => {
  stop();
});
</script>

<template>
  <div
    v-show="activeAnimation !== 'off'"
    ref="container"
    class="bg-animation-container"
  />
</template>

<style>
/* ─── Contenedor fijo ─── */
.bg-animation-container {
  position: fixed;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  pointer-events: none;
  z-index: 0;
  overflow: hidden;
}

/* ─── Sakura ─── */
.anim-petalo {
  position: absolute;
  background-color: #ffb7c5;
  border-radius: 15px 0 15px 0;
  opacity: 0.45;
  filter: drop-shadow(0 0 2px rgba(255, 183, 197, 0.35));
}

@keyframes anim-fall {
  0%   { top: -10%; }
  100% { top: 110%; }
}

@keyframes anim-sway {
  0%   { transform: translateX(0) rotate(0deg); }
  50%  { transform: translateX(25px) rotate(45deg); }
  100% { transform: translateX(-25px) rotate(90deg); }
}

/* ─── Lluvia ─── */
.anim-gota {
  position: absolute;
  background: linear-gradient(to bottom, rgba(148, 163, 184, 0), rgba(148, 163, 184, 0.35));
  width: 2px;
  border-radius: 50%;
}

@keyframes anim-rain {
  0%   { transform: translateY(-10vh) translateX(0); }
  100% { transform: translateY(110vh) translateX(-5vh); }
}

/* ─── Particulas AI ─── */
.anim-orbit {
  position: absolute;
}

.anim-particle {
  border-radius: 50%;
  filter: blur(15px);
  opacity: 0.25;
  mix-blend-mode: multiply;
}

.v-theme--dark .anim-particle {
  mix-blend-mode: screen;
}

@keyframes anim-rotate {
  from { transform: rotate(0deg) translateX(var(--radio)); }
  to   { transform: rotate(360deg) translateX(var(--radio)); }
}

@keyframes anim-pulse {
  0%   { transform: scale(0.8); opacity: 0.15; }
  100% { transform: scale(1.4); opacity: 0.45; }
}
</style>

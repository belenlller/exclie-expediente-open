<script setup>
/**
 * Marco común de las pantallas de acceso (login, registro, activación, contraseñas), con el lenguaje visual de la
 * landing: fondo noche, acento menta, marca 継 (continuidad). Tema Vuetify `exclieNight`. 2026-10-19.
 */
defineProps({
  maxWidth: { type: [Number, String], default: 440 },
  // Panel de marca a la izquierda en pantallas anchas.
  brand: { type: Boolean, default: true },
})
</script>

<template>
  <v-app theme="exclieNight">
    <v-main class="auth-shell">
      <div class="auth-glow" aria-hidden="true" />
      <div class="auth-grid" :class="{ 'auth-grid--brand': brand }">
        <section v-if="brand" class="auth-brand d-none d-md-flex">
          <a href="https://exclie.com" class="auth-logo" aria-label="Exclie">
            <span class="auth-kanji">継</span>
            <span class="auth-wordmark">Exclie</span>
          </a>
          <div>
            <p class="auth-eyebrow"><span class="auth-dot" />Expediente clínico electrónico</p>
            <h1 class="auth-headline">El expediente clínico,<br>gratis. De por vida.</h1>
            <p class="auth-sub">
              Consultas, recetas, agenda y portal del paciente. Tus datos siempre son tuyos.
            </p>
          </div>
          <p class="auth-foot">NOM-004 · NOM-024 · LFPDPPP 2025</p>
        </section>

        <section class="auth-form">
          <a href="https://exclie.com" class="auth-logo d-md-none mb-6" aria-label="Exclie">
            <span class="auth-kanji">継</span>
            <span class="auth-wordmark">Exclie</span>
          </a>
          <v-card class="auth-card w-100" :max-width="maxWidth" rounded="lg" variant="flat">
            <slot />
          </v-card>
          <p class="auth-legal">
            <a href="/politica-de-privacidad" target="_blank" rel="noopener">Aviso de privacidad</a>
            <span aria-hidden="true">·</span>
            <a href="/condiciones-del-servicio" target="_blank" rel="noopener">Condiciones del servicio</a>
          </p>
        </section>
      </div>
    </v-main>
  </v-app>
</template>

<style scoped>
.auth-shell {
  min-height: 100vh;
  background: rgb(var(--v-theme-background));
  color: rgb(var(--v-theme-on-background));
  position: relative;
  overflow: hidden;
}
.auth-glow {
  position: absolute;
  inset: -20% -10% auto auto;
  width: 70vmax;
  height: 70vmax;
  background: radial-gradient(closest-side, rgba(var(--v-theme-primary), 0.14), transparent 70%);
  pointer-events: none;
}
.auth-grid {
  position: relative;
  min-height: 100vh;
  display: grid;
  grid-template-columns: 1fr;
}
@media (min-width: 960px) {
  .auth-grid--brand { grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); }
}
.auth-brand {
  flex-direction: column;
  justify-content: space-between;
  padding: clamp(32px, 5vw, 64px);
  border-right: 1px solid rgb(var(--v-theme-outline-variant));
}
.auth-form {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 32px 16px;
}
.auth-logo {
  display: inline-flex;
  align-items: center;
  gap: 12px;
  color: inherit;
  text-decoration: none;
}
.auth-kanji {
  font-family: "Noto Serif JP", "Hiragino Mincho ProN", "Yu Mincho", serif;
  font-weight: 500;
  font-size: 30px;
  line-height: 1;
  color: rgb(var(--v-theme-primary));
}
.auth-wordmark { font-size: 18px; font-weight: 600; letter-spacing: -0.01em; }
.auth-eyebrow {
  font-family: "JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 11px;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: rgb(var(--v-theme-on-surface-variant));
  margin-bottom: 20px;
}
.auth-dot {
  display: inline-block;
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: rgb(var(--v-theme-primary));
  margin-right: 8px;
  vertical-align: middle;
  animation: auth-pulse 2.4s ease-in-out infinite;
}
@keyframes auth-pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.4; } }
@media (prefers-reduced-motion: reduce) { .auth-dot { animation: none; } }
.auth-headline {
  font-size: clamp(36px, 4.4vw, 60px);
  font-weight: 600;
  letter-spacing: -0.035em;
  line-height: 1.04;
  margin: 0 0 20px;
}
.auth-sub {
  max-width: 440px;
  font-size: 17px;
  line-height: 1.55;
  color: rgb(var(--v-theme-on-surface-variant));
}
.auth-foot {
  font-family: "JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 11px;
  letter-spacing: 0.12em;
  color: rgb(var(--v-theme-outline));
}
.auth-card {
  background: rgb(var(--v-theme-surface));
  border: 1px solid rgb(var(--v-theme-outline-variant));
}
.auth-card :deep(.v-btn) { letter-spacing: 0; }
.auth-card :deep(.v-divider) { flex: 1 1 auto; }
.auth-legal {
  margin-top: 20px;
  font-size: 12px;
  color: rgb(var(--v-theme-outline));
  display: flex;
  gap: 8px;
}
.auth-legal a { color: rgb(var(--v-theme-on-surface-variant)); text-decoration: none; }
.auth-legal a:hover { color: rgb(var(--v-theme-primary)); }
</style>

import { ref, readonly } from 'vue';

const STORAGE_KEY = 'exclie-bg-animation';
const ANIMATIONS = ['sakura', 'lluvia', 'particulas'];

// Estado reactivo compartido (singleton fuera del composable)
const activeAnimation = ref(initFromStorage());

function initFromStorage() {
  const saved = localStorage.getItem(STORAGE_KEY);

  // Si explícitamente apagó las animaciones, respetar
  if (saved === 'off') return 'off';

  // Si tiene una animación válida guardada, usarla
  if (saved && ANIMATIONS.includes(saved)) return saved;

  // Primera vez (medico nuevo): desactivado por defecto
  localStorage.setItem(STORAGE_KEY, 'off');
  return 'off';
}

export function useBackgroundAnimation() {
  const setAnimation = (type) => {
    if (type === 'off' || ANIMATIONS.includes(type)) {
      activeAnimation.value = type;
      localStorage.setItem(STORAGE_KEY, type);
    }
  };

  const toggleOff = () => {
    if (activeAnimation.value === 'off') {
      // Re-activar con random
      const random = ANIMATIONS[Math.floor(Math.random() * ANIMATIONS.length)];
      setAnimation(random);
    } else {
      setAnimation('off');
    }
  };

  const isActive = (type) => activeAnimation.value === type;
  const isAnyActive = () => activeAnimation.value !== 'off';

  return {
    activeAnimation: readonly(activeAnimation),
    animations: ANIMATIONS,
    setAnimation,
    toggleOff,
    isActive,
    isAnyActive,
  };
}

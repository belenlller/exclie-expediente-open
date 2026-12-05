// Velora-inspired app configuration composable
// Manages layout settings, theme, and navigation state

import { ref, computed } from 'vue';
import { useTheme } from 'vuetify';

// Reactive configuration state
const isVerticalNavMini = ref(localStorage.getItem('exclie-nav-mini') === 'true');
const isNavbarFixed = ref(true);

export function useAppConfig() {
  const theme = useTheme();

  // Toggle vertical nav mini mode (rail)
  const toggleNavMini = () => {
    isVerticalNavMini.value = !isVerticalNavMini.value;
    localStorage.setItem('exclie-nav-mini', isVerticalNavMini.value);
  };

  // Toggle theme (light/dark)
  const toggleTheme = () => {
    const newTheme = theme.global.current.value.dark ? 'light' : 'dark';
    theme.change(newTheme);
    localStorage.setItem('exclie-theme', newTheme);
  };

  // Initialize theme from localStorage
  const initTheme = () => {
    const savedTheme = localStorage.getItem('exclie-theme');
    if (savedTheme) {
      theme.change(savedTheme);
    }
  };

  // Computed: check if dark mode is active
  const isDark = computed(() => theme.global.current.value.dark);

  return {
    isVerticalNavMini,
    isNavbarFixed,
    toggleNavMini,
    toggleTheme,
    initTheme,
    isDark,
  };
}

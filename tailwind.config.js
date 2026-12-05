import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            keyframes: {
                // Animaciones originales (mantener compatibilidad)
                fadeInUp: {
                    '0%': { opacity: '0', transform: 'translateY(10px)' },
                    '100%': { opacity: '1', transform: 'translateY(0)' },
                },
                fadeIn: {
                    '0%': { opacity: '0' },
                    '100%': { opacity: '1' },
                },
                // Sistema de Animaciones Aleatorias
                enterExecutive: {
                    '0%': { opacity: '0', transform: 'translateY(10px)', filter: 'blur(4px)' },
                    '100%': { opacity: '1', transform: 'translateY(0)', filter: 'blur(0)' }
                },
                enterKinetic: {
                    '0%': { opacity: '0', transform: 'scale(0.95)' },
                    '60%': { opacity: '1', transform: 'scale(1.02)' },
                    '100%': { transform: 'scale(1)' }
                },
                enterLateral: {
                    '0%': { opacity: '0', transform: 'translateX(-20px)' },
                    '100%': { opacity: '1', transform: 'translateX(0)' }
                }
            },
            animation: {
                // Animaciones originales
                'fade-in-up': 'fadeInUp 0.5s ease-out forwards',
                'fade-in': 'fadeIn 0.3s ease-out forwards',
                // Sistema de Animaciones Aleatorias
                'enter-executive': 'enterExecutive 0.6s cubic-bezier(0.23, 1, 0.32, 1) forwards',
                'enter-kinetic': 'enterKinetic 0.5s ease-out forwards',
                'enter-lateral': 'enterLateral 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94) forwards',
            },
            colors: {
                // Azul Institucional (Estilo Sakai)
                primary: {
                    50: '#eff6ff',
                    100: '#dbeafe',
                    200: '#bfdbfe',
                    300: '#93c5fd',
                    400: '#60a5fa',
                    500: '#3b82f6',
                    600: '#2563eb',
                    700: '#1d4ed8',
                    800: '#1e40af',
                    900: '#1e3a8a',
                    950: '#172554',
                    DEFAULT: '#3b82f6',
                },
                // Superficies Neutras (Slate) para contraste óptimo
                surface: {
                    0: '#ffffff',
                    50: '#f8fafc',
                    100: '#f1f5f9',
                    200: '#e2e8f0',
                    300: '#cbd5e1',
                    400: '#94a3b8',
                    500: '#64748b',
                    600: '#475569',
                    700: '#334155',
                    800: '#1e293b',
                    900: '#0f172a',
                    950: '#020617',
                    border: '#e2e8f0',
                    card: '#ffffff',
                }
            },
            borderColor: {
                'surface-border': '#e2e8f0',
            },
            backgroundColor: {
                'surface-card': '#ffffff',
            }
        },
    },
    plugins: [forms],
};

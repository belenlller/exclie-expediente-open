import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import vuetify from 'vite-plugin-vuetify';
import AutoImport from 'unplugin-auto-import/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/app-v2.js'],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        // Vuetify plugin (optimizes Vuetify imports via tree-shaking)
        vuetify({
            autoImport: true,
        }),
        // Auto-import plugin for Vue composables in V2
        // This is SAFE because it only adds global availability of ref, computed, etc.
        // V1 won't break because it already imports these explicitly
        AutoImport({
            imports: ['vue'],
            dts: 'auto-imports.d.ts',
            eslintrc: {
                enabled: false,
            },
        }),
    ],
    build: {
        chunkSizeWarningLimit: 2000,
        cssMinify: 'esbuild',
    },
    server: {
        host: '0.0.0.0',
        port: 5173,
        hmr: {
            host: 'localhost',
        },
        watch: {
            usePolling: true,
        },
    },
    resolve: {
        alias: {
            '@': '/resources/js',
        },
    },
});

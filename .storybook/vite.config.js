import { defineConfig } from 'vite';
import { fileURLToPath, URL } from 'node:url';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

// Storybook's Vite config: the root vite.config.js without laravel-vite-plugin, plus the Inertia mock.
export default defineConfig({
    plugins: [
        vue({
            template: {
                transformAssetUrls: { base: null, includeAbsolute: false },
            },
        }),
        tailwindcss(),
    ],
    resolve: {
        alias: [
            // A component that imports Inertia gets the stand-in, so it renders with no Laravel behind it.
            { find: /^@inertiajs\/vue3$/, replacement: fileURLToPath(new URL('./mocks/inertia.js', import.meta.url)) },
            // `@/` → resources/js, as in vite.config.js and vitest.config.js.
            { find: '@', replacement: fileURLToPath(new URL('../resources/js', import.meta.url)) },
        ],
    },
});

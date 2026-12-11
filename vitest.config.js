import { defineConfig } from 'vitest/config';
import { fileURLToPath, URL } from 'node:url';
import vue from '@vitejs/plugin-vue';

// Vitest runs Vue component unit tests in isolation — no Laravel/Vite dev server,
// no PHP, no DB. The Laravel plugin is intentionally omitted (it resolves a build
// manifest that doesn't exist under test). Browser-level checks live in Playwright.
export default defineConfig({
    // Match Vite's asset handling: root-absolute `/assets/*` URLs are served from
    // public/ and must not become filesystem imports in component tests.
    plugins: [vue({
        template: {
            transformAssetUrls: { base: null, includeAbsolute: false },
        },
    })],
    // `@/` → resources/js, the alias shadcn-vue's generated components import through
    // (components.json, jsconfig.json).
    resolve: {
        alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) },
    },
    test: {
        environment: 'happy-dom',
        // The console bridge's own tests (#834) run here too; they pick the node environment per file.
        include: ['resources/js/**/*.{test,spec}.js', 'console-bridge/test/**/*.test.js'],
        globals: true,
    },
});

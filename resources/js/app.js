import '@fontsource-variable/geist-mono';
import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { quietHttpException } from './lib/httpError';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { resolveLayout } from './Layouts/resolveLayout';
import { withAppProviders } from './lib/appProviders';
import { printConsoleFlags } from './lib/consoleFlags';

printConsoleFlags();

// A refused request that came back as a plain error page (not a page of this app) would fill the screen with Inertia's
// own white dialog. It becomes a short toast instead, in the app's own style (live feedback 11DEC26).
router.on('httpException', (event) => quietHttpException(event.detail.response, (message) => toast.error(message)));

createInertiaApp({
    // Pages load on demand, so each one builds to its own chunk instead of one bundle.
    resolve: (name) => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
    layout: resolveLayout,
    setup({ el, App, props, plugin }) {
        createApp({ render: () => withAppProviders(() => h(App, props)) })
            .use(plugin)
            .mount(el);
    },
});

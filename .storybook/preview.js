import { h } from 'vue';
import '@fontsource-variable/geist-mono';
import './preview.css';
import { useTheme } from '@/composables/useTheme';
import { withAppProviders } from '@/lib/appProviders';
import { setPage } from './mocks/inertia.js';

// Light/dark the way the portal does it: the `.dark` class on <html>, which every token in app.css keys off.
// Kept in sync with useTheme so a component that reads it (the Toaster story, as AppLayout's toaster) follows the toggle.
const withTheme = (story, context) => {
    document.documentElement.classList.toggle('dark', context.globals.theme === 'dark');
    useTheme().syncFromDocument();

    return story();
};

// The shared Inertia page a story renders against: `parameters: { inertia: { url, props } }`.
const withInertiaPage = (story, context) => {
    setPage(context.parameters.inertia);

    return story();
};

// The same reka-ui config as the portal (lib/appProviders.js), so opening a menu in a story does not shift it either.
const withAppConfig = (story) => {
    const Story = story();

    return { render: () => withAppProviders(() => h(Story)) };
};

export default {
    globalTypes: {
        theme: {
            description: 'Light or dark theme',
            toolbar: {
                title: 'Theme',
                icon: 'mirror',
                items: [
                    { value: 'light', title: 'Light', icon: 'sun' },
                    { value: 'dark', title: 'Dark', icon: 'moon' },
                ],
                dynamicTitle: true,
            },
        },
    },
    initialGlobals: { theme: 'light' },
    decorators: [withTheme, withInertiaPage, withAppConfig],
    parameters: {
        layout: 'padded',
        controls: { expanded: true },
    },
};

// Storybook (#795): the portal's components on their own, with the portal's own CSS, as the base for the UI rework.
// It builds from .storybook/vite.config.js rather than the root vite.config.js, which carries laravel-vite-plugin and
// expects a Laravel build manifest (the same reason vitest.config.js leaves it out).
export default {
    stories: ['../resources/js/**/*.stories.js'],
    // The crest and rank insignia, at the same /assets/ path the portal serves them from.
    staticDirs: [{ from: '../public/assets', to: '/assets' }],
    framework: {
        name: '@storybook/vue3-vite',
        options: {
            builder: { viteConfigPath: '.storybook/vite.config.js' },
        },
    },
    // The repo is public and Storybook is a local tool: nothing about it is sent anywhere.
    core: { disableTelemetry: true },
};

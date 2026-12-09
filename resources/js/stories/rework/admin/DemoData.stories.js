import DemoData from './DemoData.vue';
import '../systems.css';

// UI rework, Demo data inside the picked Epic 1 shell, built as recommended (no variant round).
const screen = (name) => ({
    render: () => ({
        components: { DemoData },
        setup: () => ({ name }),
        template: '<DemoData :screen="name" />',
    }),
});

export default {
    title: 'Rework/Demo data/Recommended',
    parameters: { layout: 'fullscreen', docs: { description: { component: "Built straight as the recommended design: one plain form (unit, weeks back, Generate or Purge), what is in the portal now as a small table, the last run as a notice, and a purge dialog that names exactly what goes." } } },
};

export const Ready = { name: "Ready to generate", ...screen('ready') };
export const Generated = { name: "Just generated", ...screen('generated') };
export const Purge = { name: "Purging, asked first", ...screen('purge') };

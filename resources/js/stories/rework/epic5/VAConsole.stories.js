import VAConsole from './VAConsole.vue';
import '../systems.css';

// UI rework, Epic 5 (Weekly reports and command roll-up, stories 5.3 to 5.11) inside the picked Epic 1 shell.
// The console applied to reports: six KPI tiles with 30-day lines, the worklist beside the platoons table, a report as a record page with checks and notes left and the live document right, a confirm dialog, and the roll-up as a tree grid with the selected unit docked.
const screen = (name) => ({
    render: () => ({
        components: { VAConsole },
        setup: () => ({ name }),
        template: '<VAConsole :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 5 Reports and roll-up/Variant A Command console',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The console applied to reports: six KPI tiles with 30-day lines, the worklist beside the platoons table, a report as a record page with checks and notes left and the live document right, a confirm dialog, and the roll-up as a tree grid with the selected unit docked." } } },
};

export const Home = { name: 'Home dashboard', ...screen('home') };
export const HomeNew = { name: 'Home · new company, all clear', ...screen('home-new') };
export const Report = { name: 'Section report · draft', ...screen('report') };
export const ReportEmpty = { name: 'Section report · first, nothing marked', ...screen('report-empty') };
export const PreSend = { name: 'Section report · pre-send overview', ...screen('presend') };
export const Sent = { name: 'Section report · sent and frozen', ...screen('sent') };
export const Rollup = { name: 'Command roll-up', ...screen('rollup') };

import VPicked from './VPicked.vue';
import '../systems.css';

// UI rework, Epic 5 (Weekly reports and command roll-up, stories 5.3 to 5.11) inside the picked Epic 1 shell.
// The picked mix for Epic 5: Home and the roll-up from variant B, the section report screens from variant A.
const screen = (name) => ({
    render: () => ({
        components: { VPicked },
        setup: () => ({ name }),
        template: '<VPicked :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 5 Reports and roll-up/Picked B home and roll-up, A report',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The picked mix for Epic 5: Home and the command roll-up from variant B (the brief, and the chain as an outline), the section report screens from variant A (checks and notes beside the live preview, confirm dialog)." } } },
};

export const Home = { name: 'Home dashboard', ...screen('home') };
export const HomeNew = { name: 'Home · new company, all clear', ...screen('home-new') };
export const Report = { name: 'Section report · draft', ...screen('report') };
export const ReportEmpty = { name: 'Section report · first, nothing marked', ...screen('report-empty') };
export const PreSend = { name: 'Section report · pre-send overview', ...screen('presend') };
export const Sent = { name: 'Section report · sent and frozen', ...screen('sent') };
export const Rollup = { name: 'Command roll-up', ...screen('rollup') };

import VCCommandBoard from './VCCommandBoard.vue';
import '../systems.css';

// UI rework, Epic 5 (Weekly reports and command roll-up, stories 5.3 to 5.11) inside the picked Epic 1 shell.
// Dense and split: Home is the whole chain in one table with heat on the rates and a rail of figures and worklist; the report keeps checks, notes and the send in a right rail; the roll-up is drawn as the chain, company to sections, left to right.
const screen = (name) => ({
    render: () => ({
        components: { VCCommandBoard },
        setup: () => ({ name }),
        template: '<VCCommandBoard :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 5 Reports and roll-up/Variant C Command board',
    parameters: { layout: 'fullscreen', docs: { description: { component: "Dense and split: Home is the whole chain in one table with heat on the rates and a rail of figures and worklist; the report keeps checks, notes and the send in a right rail; the roll-up is drawn as the chain, company to sections, left to right." } } },
};

export const Home = { name: 'Home dashboard', ...screen('home') };
export const HomeNew = { name: 'Home · new company, all clear', ...screen('home-new') };
export const Report = { name: 'Section report · draft', ...screen('report') };
export const ReportEmpty = { name: 'Section report · first, nothing marked', ...screen('report-empty') };
export const PreSend = { name: 'Section report · pre-send overview', ...screen('presend') };
export const Sent = { name: 'Section report · sent and frozen', ...screen('sent') };
export const Rollup = { name: 'Command roll-up', ...screen('rollup') };

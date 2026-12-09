import VBBriefing from './VBBriefing.vue';
import '../systems.css';

// UI rework, Epic 5 (Weekly reports and command roll-up, stories 5.3 to 5.11) inside the picked Epic 1 shell.
// Calm and document-first: Home reads like a brief with one sentence, a numbered Needs you list, a quiet band of 30-day figures and the platoons last; the report is the document written in place, sending is a last look at the page; the roll-up says in words what each unit waits on.
const screen = (name) => ({
    render: () => ({
        components: { VBBriefing },
        setup: () => ({ name }),
        template: '<VBBriefing :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 5 Reports and roll-up/Variant B Briefing',
    parameters: { layout: 'fullscreen', docs: { description: { component: "Calm and document-first: Home reads like a brief with one sentence, a numbered Needs you list, a quiet band of 30-day figures and the platoons last; the report is the document written in place, sending is a last look at the page; the roll-up says in words what each unit waits on." } } },
};

export const Home = { name: 'Home dashboard', ...screen('home') };
export const HomeNew = { name: 'Home · new company, all clear', ...screen('home-new') };
export const Report = { name: 'Section report · draft', ...screen('report') };
export const ReportEmpty = { name: 'Section report · first, nothing marked', ...screen('report-empty') };
export const PreSend = { name: 'Section report · pre-send overview', ...screen('presend') };
export const Sent = { name: 'Section report · sent and frozen', ...screen('sent') };
export const Rollup = { name: 'Command roll-up', ...screen('rollup') };

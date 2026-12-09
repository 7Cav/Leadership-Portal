import VCHeatWorkspace from './VCHeatWorkspace.vue';
import '../systems.css';

// UI rework, Epic 4 (Section overview and at-risk detection, stories 4.3 to 4.9) inside the picked Epic 1 shell.
// The 20-week picture is the page: large split cells grouped by at risk, away and the rest, KPI tiles that filter, and a pane that keeps the selected trooper or the section line in view; the platoon is a heat row per section.
const screen = (name) => ({
    render: () => ({
        components: { VCHeatWorkspace },
        setup: () => ({ name }),
        template: '<VCHeatWorkspace :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 4 Attendance and at risk/Variant C Heat map workspace',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The 20-week picture is the page: large split cells grouped by at risk, away and the rest, KPI tiles that filter, and a pane that keeps the selected trooper or the section line in view; the platoon is a heat row per section." } } },
};

export const Section = { name: 'Section attendance', ...screen('section') };
export const Trooper = { name: 'Trooper detail', ...screen('trooper') };
export const Platoon = { name: 'Platoon · sections as rows', ...screen('platoon') };
export const LoaStale = { name: 'LOA sync failing · stale leave', ...screen('loa-stale') };
export const LoaNever = { name: 'LOA never synced', ...screen('loa-never') };
export const LoaReview = { name: 'Admin · LOA sync and threads in review', ...screen('loa-review') };

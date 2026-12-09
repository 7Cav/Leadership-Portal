import VBExceptionsFirst from './VBExceptionsFirst.vue';
import '../systems.css';

// UI rework, Epic 4 (Section overview and at-risk detection, stories 4.3 to 4.9) inside the picked Epic 1 shell.
// The section opens on who needs the leader, at risk with the reason in words and the next action, then who is away, then everyone with an 8-week strip; the 20 weeks live on the trooper page; a platoon is a card per section.
const screen = (name) => ({
    render: () => ({
        components: { VBExceptionsFirst },
        setup: () => ({ name }),
        template: '<VBExceptionsFirst :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 4 Attendance and at risk/Variant B Exceptions first',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The section opens on who needs the leader, at risk with the reason in words and the next action, then who is away, then everyone with an 8-week strip; the 20 weeks live on the trooper page; a platoon is a card per section." } } },
};

export const Section = { name: 'Section attendance', ...screen('section') };
export const Trooper = { name: 'Trooper detail', ...screen('trooper') };
export const Platoon = { name: 'Platoon · sections as rows', ...screen('platoon') };
export const LoaStale = { name: 'LOA sync failing · stale leave', ...screen('loa-stale') };
export const LoaNever = { name: 'LOA never synced', ...screen('loa-never') };
export const LoaReview = { name: 'Admin · LOA sync and threads in review', ...screen('loa-review') };

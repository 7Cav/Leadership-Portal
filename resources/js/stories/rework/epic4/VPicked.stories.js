import VPicked from './VPicked.vue';
import '../systems.css';

// UI rework, Epic 4 (Section overview and at-risk detection, stories 4.3 to 4.9) inside the picked Epic 1 shell.
// The picked Epic 4: variant A's attendance tab of the roster for section, platoon and LOA states, the trooper page from Epic 6 variant A (picked there, it replaces variant B's), and the LOA sync admin in the layout of the Roster sync page picked in Epic 2.
const screen = (name) => ({
    render: () => ({
        components: { VPicked },
        setup: () => ({ name }),
        template: '<VPicked :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 4 Attendance and at risk/Picked A grid and Epic 6 trooper page',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The picked Epic 4: variant A's attendance tab of the roster for section, platoon and LOA states, the trooper page from Epic 6 variant A (picked there, it replaces variant B's), and the LOA sync admin in the layout of the Roster sync page picked in Epic 2." } } },
};

export const Section = { name: 'Section attendance', ...screen('section') };
export const Trooper = { name: 'Trooper detail', ...screen('trooper') };
export const Platoon = { name: 'Platoon · sections as rows', ...screen('platoon') };
export const LoaStale = { name: 'LOA sync failing · stale leave', ...screen('loa-stale') };
export const LoaNever = { name: 'LOA never synced', ...screen('loa-never') };
export const LoaReview = { name: 'Admin · LOA sync and threads in review', ...screen('loa-review') };

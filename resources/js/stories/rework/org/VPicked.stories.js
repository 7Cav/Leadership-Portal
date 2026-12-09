import VPicked from './VPicked.vue';
import '../systems.css';

// UI rework, Org structure (Settings: Org structure, the Units tab) inside the picked Epic 1 shell.
const screen = (name) => ({
    render: () => ({
        components: { VPicked },
        setup: () => ({ name }),
        template: '<VPicked :screen="name" />',
    }),
});

export default {
    title: 'Rework/Org structure/Picked C with A move dialog',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The picked Org structure: variant C's explorer tree with the Needs a look inbox pinned above it and the selected unit as lines edited in place, with variant A's dialog for a move (where it goes, the designation before and after, what changes, a reason)." } } },
};

export const Overview = { name: 'Overview · the inbox open', ...screen('overview') };
export const Tree = { name: 'A platoon selected', ...screen('tree') };
export const Battalion = { name: 'A battalion · game and accountability', ...screen('battalion') };
export const Billets = { name: 'Billets that need a look', ...screen('billets') };
export const Move = { name: 'Moving a section', ...screen('move') };
export const FirstRun = { name: 'First run · nothing imported', ...screen('first-run') };

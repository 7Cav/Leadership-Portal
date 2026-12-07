import VCWorkspace from './VCWorkspace.vue';
import '../systems.css';

// UI rework, Org structure (Settings: Org structure, the Units tab) inside the picked Epic 1 shell.
const screen = (name) => ({
    render: () => ({
        components: { VCWorkspace },
        setup: () => ({ name }),
        template: '<VCWorkspace :screen="name" />',
    }),
});

export default {
    title: 'Rework/Org structure/Variant C Workspace',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The trees as an explorer on the left with an inbox pinned above them for what waits on an Admin, and the selected unit on the right as lines, each edited in place. A move happens on the unit's own Under line, with the new designation and what changes shown before saving." } } },
};

export const Overview = { name: 'Overview · the inbox open', ...screen('overview') };
export const Tree = { name: 'A platoon selected', ...screen('tree') };
export const Battalion = { name: 'A battalion · game and accountability', ...screen('battalion') };
export const Billets = { name: 'Billets that need a look', ...screen('billets') };
export const Move = { name: 'Moving a section', ...screen('move') };
export const FirstRun = { name: 'First run · nothing imported', ...screen('first-run') };

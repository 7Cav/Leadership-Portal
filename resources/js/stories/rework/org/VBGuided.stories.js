import VBGuided from './VBGuided.vue';
import '../systems.css';

// UI rework, Org structure (Settings: Org structure, the Units tab) inside the picked Epic 1 shell.
const screen = (name) => ({
    render: () => ({
        components: { VBGuided },
        setup: () => ({ name }),
        template: '<VBGuided :screen="name" />',
    }),
});

export default {
    title: 'Rework/Org structure/Variant B Guided',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The page opens on what needs an Admin (billets to sort, troopers to place, units with no lead), then both trees as a plain outline. A unit is its own page that reads as sentences with its actions at the end; a move is a page that shows the designation before and after; billets are sorted one at a time; a fresh portal is the import, then what to check after it." } } },
};

export const Overview = { name: 'Overview · what needs a look', ...screen('overview') };
export const Tree = { name: 'A platoon', ...screen('tree') };
export const Battalion = { name: 'A battalion · game and accountability', ...screen('battalion') };
export const Billets = { name: 'Billets that need a look', ...screen('billets') };
export const Move = { name: 'Moving a section', ...screen('move') };
export const FirstRun = { name: 'First run · nothing imported', ...screen('first-run') };

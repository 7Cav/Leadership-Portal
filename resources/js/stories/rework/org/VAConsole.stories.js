import VAConsole from './VAConsole.vue';
import '../systems.css';

// UI rework, Org structure (Settings: Org structure, the Units tab) inside the picked Epic 1 shell.
const screen = (name) => ({
    render: () => ({
        components: { VAConsole },
        setup: () => ({ name }),
        template: '<VAConsole :screen="name" />',
    }),
});

export default {
    title: 'Rework/Org structure/Variant A Console',
    parameters: { layout: 'fullscreen', docs: { description: { component: "Both trees as one tree-table (unit, lead, game, troopers), with one line above it for what waits on an Admin. The selected unit opens in a flyout with its command, game and billets and the actions on it; billets that wait open in the same flyout; a move is a dialog that says what changes before anything does." } } },
};

export const Overview = { name: 'Overview · nothing selected', ...screen('overview') };
export const Tree = { name: 'A platoon selected', ...screen('tree') };
export const Battalion = { name: 'A battalion · game and accountability', ...screen('battalion') };
export const Billets = { name: 'Billets that need a look', ...screen('billets') };
export const Move = { name: 'Moving a section', ...screen('move') };
export const FirstRun = { name: 'First run · nothing imported', ...screen('first-run') };

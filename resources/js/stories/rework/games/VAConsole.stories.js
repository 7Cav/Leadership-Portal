import VAConsole from './VAConsole.vue';
import '../systems.css';

// UI rework, Games and servers (Settings: Games and Servers as one admin page) inside the picked Epic 1 shell.
const screen = (name) => ({
    render: () => ({
        components: { VAConsole },
        setup: () => ({ name }),
        template: '<VAConsole :screen="name" />',
    }),
});

export default {
    title: 'Rework/Games and servers/Variant A Console',
    parameters: { layout: 'fullscreen', docs: { description: { component: "One admin page with two tabs. Games is a table with one Reading column for how attendance reading stands; adding, editing and a game's connections open in a flyout. Servers is the fetched list edited in place, a row with unsaved changes tinted and saved on its own." } } },
};

export const Games = { name: 'Games · all reading', ...screen('games') };
export const GameEdit = { name: 'Games · editing one', ...screen('game-edit') };
export const Servers = { name: 'Servers · after a fetch', ...screen('servers') };
export const FeedDown = { name: 'Games · a feed is down', ...screen('feed-down') };
export const FirstRun = { name: 'First run · nothing set up', ...screen('first-run') };

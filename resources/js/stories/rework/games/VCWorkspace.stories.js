import VCWorkspace from './VCWorkspace.vue';
import '../systems.css';

// UI rework, Games and servers (Settings: Games and Servers as one admin page) inside the picked Epic 1 shell.
const screen = (name) => ({
    render: () => ({
        components: { VCWorkspace },
        setup: () => ({ name }),
        template: '<VCWorkspace :screen="name" />',
    }),
});

export default {
    title: 'Rework/Games and servers/Variant C Workspace',
    parameters: { layout: 'fullscreen', docs: { description: { component: "A list on the left, each game with a status dot and the fetched servers below them, and the selected one on the right. A game's page holds its settings as lines, each edited in place, and the servers it is read from with how each last went and Test connection beside them. The fetched servers are a table split into what needs a decision and what is selected." } } },
};

export const Games = { name: 'Games · all reading', ...screen('games') };
export const GameEdit = { name: 'Games · editing one', ...screen('game-edit') };
export const Servers = { name: 'Servers · after a fetch', ...screen('servers') };
export const FeedDown = { name: 'Games · a feed is down', ...screen('feed-down') };
export const FirstRun = { name: 'First run · nothing set up', ...screen('first-run') };

import VBGuided from './VBGuided.vue';
import '../systems.css';

// UI rework, Games and servers (Settings: Games and Servers as one admin page) inside the picked Epic 1 shell.
const screen = (name) => ({
    render: () => ({
        components: { VBGuided },
        setup: () => ({ name }),
        template: '<VBGuided :screen="name" />',
    }),
});

export default {
    title: 'Rework/Games and servers/Variant B Guided',
    parameters: { layout: 'fullscreen', docs: { description: { component: "Every game is a card that reads as its setup, a short checklist from player IDs to a training server, so what is missing says itself; a feed that is down shows inside its card with the test result. Editing is its own page in plain sections. Fetched servers are sorted into what needs a decision, what is read and what is only known. A fresh portal is three numbered steps." } } },
};

export const Games = { name: 'Games · all reading', ...screen('games') };
export const GameEdit = { name: 'Games · editing one', ...screen('game-edit') };
export const Servers = { name: 'Servers · after a fetch', ...screen('servers') };
export const FeedDown = { name: 'Games · a feed is down', ...screen('feed-down') };
export const FirstRun = { name: 'First run · nothing set up', ...screen('first-run') };

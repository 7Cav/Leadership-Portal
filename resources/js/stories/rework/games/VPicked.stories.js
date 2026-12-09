import VPicked from './VPicked.vue';
import '../systems.css';

// UI rework, Games and servers (Settings: Games and Servers as one admin page) inside the picked Epic 1 shell.
const screen = (name) => ({
    render: () => ({
        components: { VPicked },
        setup: () => ({ name }),
        template: '<VPicked :screen="name" />',
    }),
});

export default {
    title: 'Rework/Games and servers/Picked A with B servers',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The picked Games and servers: variant A's page (Games and Servers tabs, one Reading column, a flyout for adding, editing and a failing feed's connections), with variant B's Servers tab sorted into needs a decision, read for attendance and known but never read, and B's three numbered steps when nothing is set up." } } },
};

export const Games = { name: 'Games · all reading', ...screen('games') };
export const GameEdit = { name: 'Games · editing one', ...screen('game-edit') };
export const Servers = { name: 'Servers · after a fetch', ...screen('servers') };
export const FeedDown = { name: 'Games · a feed is down', ...screen('feed-down') };
export const FirstRun = { name: 'First run · nothing set up', ...screen('first-run') };

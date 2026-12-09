import ConsoleHistory from './ConsoleHistory.vue';
import '../systems.css';

// Console history mockup: every Admin reads what console users opened and entered.
const screen = (name) => ({
    render: () => ({
        components: { ConsoleHistory },
        setup: () => ({ name }),
        template: '<ConsoleHistory :screen="name" />',
    }),
});

export default {
    title: 'Rework/Developer console/Console history',
    parameters: {
        layout: 'fullscreen',
        docs: { description: { component: 'Administration › Console history, for every Admin: the console sessions by day (who, why, how long, how many lines, how it ended), one session\'s lines in order in a flyout. Built like the Audit log.' } },
    },
};

export const List = { name: 'Sessions this week', ...screen('list') };
export const Session = { name: 'A session open', ...screen('session') };

import VARecordConsole from './VARecordConsole.vue';
import '../systems.css';

// UI rework, Epic 3 (Weekly roll call and attendance, stories 3.4 to 3.11) inside the picked Epic 1 shell: variant a record console.
// The roll call as a record in the Epic 1 console: a grid of this week's roll calls with saved views and earlier weeks below, a create flyout, a stage path across the record, the marks as a grid and the forum post live in a side panel.
const screen = (name) => ({
    render: () => ({
        components: { VARecordConsole },
        setup: () => ({ name }),
        template: '<VARecordConsole :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 3 Roll call/Variant A Record console',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The roll call as a record in the Epic 1 console: a grid of this week's roll calls with saved views and earlier weeks below, a create flyout, a stage path across the record, the marks as a grid and the forum post live in a side panel." } } },
};

export const List = { name: 'Roll call list · this week and earlier', ...screen('list') };
export const Create = { name: 'Create a roll call', ...screen('create') };
export const Post = { name: 'Post to the forum', ...screen('post') };
export const Mark = { name: 'Sign and mark · pre-filled', ...screen('mark') };
export const MarkNoPrior = { name: 'Sign and mark · nothing pre-filled', ...screen('mark-noprior') };
export const MarkEmpty = { name: 'Sign and mark · empty roster', ...screen('mark-empty') };
export const NoTemplate = { name: 'No active template', ...screen('no-template') };
export const Close = { name: 'Close for review', ...screen('close') };
export const Templates = { name: 'Admin · Template, versions and resolution', ...screen('templates') };

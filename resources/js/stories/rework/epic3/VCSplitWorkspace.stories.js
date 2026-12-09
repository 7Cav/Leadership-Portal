import VCSplitWorkspace from './VCSplitWorkspace.vue';
import '../systems.css';

// UI rework, Epic 3 (Weekly roll call and attendance, stories 3.4 to 3.11) inside the picked Epic 1 shell: variant c split workspace.
// What you mark is what you post: a rail of weeks beside the week's sections, and a roll call as two panes that never leave the screen, the marks left and the forum post right, keyboard-first, one primary button naming the next step.
const screen = (name) => ({
    render: () => ({
        components: { VCSplitWorkspace },
        setup: () => ({ name }),
        template: '<VCSplitWorkspace :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 3 Roll call/Variant C Split workspace',
    parameters: { layout: 'fullscreen', docs: { description: { component: "What you mark is what you post: a rail of weeks beside the week's sections, and a roll call as two panes that never leave the screen, the marks left and the forum post right, keyboard-first, one primary button naming the next step." } } },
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

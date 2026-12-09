import VBGuidedWeek from './VBGuidedWeek.vue';
import '../systems.css';

// UI rework, Epic 3 (Weekly roll call and attendance, stories 3.4 to 3.11) inside the picked Epic 1 shell: variant b guided week.
// The week as four steps, one on screen at a time: the list says what is next per section with one button, marking puts the troopers who need a look first and folds the rest, the forum post follows under the marks.
const screen = (name) => ({
    render: () => ({
        components: { VBGuidedWeek },
        setup: () => ({ name }),
        template: '<VBGuidedWeek :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 3 Roll call/Variant B Guided week',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The week as four steps, one on screen at a time: the list says what is next per section with one button, marking puts the troopers who need a look first and folds the rest, the forum post follows under the marks." } } },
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

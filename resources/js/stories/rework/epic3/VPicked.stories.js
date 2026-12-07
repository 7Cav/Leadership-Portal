import VPicked from './VPicked.vue';
import '../systems.css';

// UI rework, Epic 3 (Weekly roll call and attendance, stories 3.4 to 3.11) as picked on 7 December 2026.
// The picked Epic 3: the week list of variant C and the guided week of variant B, with two required choices per trooper, the roll call signing and the attendance at SP.
const screen = (name) => ({
    render: () => ({
        components: { VPicked },
        setup: () => ({ name }),
        template: '<VPicked :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 3 Roll call/Picked C list and B flow',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The picked Epic 3: the week list of variant C and the guided week of variant B, with two required choices per trooper, the roll call signing and the attendance at SP." } } },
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

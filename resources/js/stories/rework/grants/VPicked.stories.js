import VPicked from './VPicked.vue';
import '../systems.css';

// UI rework, Staff grants (Settings: Staff grants, with the Admin billets) inside the picked Epic 1 shell.
const screen = (name) => ({
    render: () => ({
        components: { VPicked },
        setup: () => ({ name }),
        template: '<VPicked :screen="name" />',
    }),
});

export default {
    title: 'Rework/Staff grants/Picked C with A Admin billets',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The picked Staff grants: variant C, by person (everyone with access beyond their billet on the left, one person's access in full on the right with renew, change end and revoke in place), with variant A's Admin billets table as its own entry under the people." } } },
};

export const Grants = { name: 'Grants · two need renewing', ...screen('grants') };
export const GrantNew = { name: 'Granting scope', ...screen('grant-new') };
export const Revoke = { name: 'Revoking a grant', ...screen('revoke') };
export const Admins = { name: 'Admins · one billet waiting', ...screen('admins') };
export const Empty = { name: 'No grants yet', ...screen('empty') };

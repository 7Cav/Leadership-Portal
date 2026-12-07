import VCWorkspace from './VCWorkspace.vue';
import '../systems.css';

// UI rework, Staff grants (Settings: Staff grants, with the Admin billets) inside the picked Epic 1 shell.
const screen = (name) => ({
    render: () => ({
        components: { VCWorkspace },
        setup: () => ({ name }),
        template: '<VCWorkspace :screen="name" />',
    }),
});

export default {
    title: 'Rework/Staff grants/Variant C Workspace',
    parameters: { layout: 'fullscreen', docs: { description: { component: "By person, not by grant: everyone with access beyond their billet on the left, a dot on whoever needs an Admin, and one person's access in full on the right, from their billet and from each grant, with renew, change end and revoke in place; an Admin billet waiting shows on the person who holds it." } } },
};

export const Grants = { name: 'Grants · two need renewing', ...screen('grants') };
export const GrantNew = { name: 'Granting scope', ...screen('grant-new') };
export const Revoke = { name: 'Revoking a grant', ...screen('revoke') };
export const Admins = { name: 'Admins · one billet waiting', ...screen('admins') };
export const Empty = { name: 'No grants yet', ...screen('empty') };

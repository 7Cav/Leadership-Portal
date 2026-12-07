import VAConsole from './VAConsole.vue';
import '../systems.css';

// UI rework, Staff grants (Settings: Staff grants, with the Admin billets) inside the picked Epic 1 shell.
const screen = (name) => ({
    render: () => ({
        components: { VAConsole },
        setup: () => ({ name }),
        template: '<VAConsole :screen="name" />',
    }),
});

export default {
    title: 'Rework/Staff grants/Variant A Console',
    parameters: { layout: 'fullscreen', docs: { description: { component: "Two tabs, Grants and Admins. Grants is one table with the ones lapsing or ending within a week first; a new grant opens in a flyout and revoking is a small dialog asking the reason. Admins lists the billets waiting for a decision and the approved Admin billets, with the actions on the row." } } },
};

export const Grants = { name: 'Grants · two need renewing', ...screen('grants') };
export const GrantNew = { name: 'Granting scope', ...screen('grant-new') };
export const Revoke = { name: 'Revoking a grant', ...screen('revoke') };
export const Admins = { name: 'Admins · one billet waiting', ...screen('admins') };
export const Empty = { name: 'No grants yet', ...screen('empty') };

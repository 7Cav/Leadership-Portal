import VBGuided from './VBGuided.vue';
import '../systems.css';

// UI rework, Staff grants (Settings: Staff grants, with the Admin billets) inside the picked Epic 1 shell.
const screen = (name) => ({
    render: () => ({
        components: { VBGuided },
        setup: () => ({ name }),
        template: '<VBGuided :screen="name" />',
    }),
});

export default {
    title: 'Rework/Staff grants/Variant B Guided',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The page reads as sentences: what waits on an Admin first (grants about to lapse, an Admin billet to decide), then every grant as who sees what, until when, then who is an Admin. Granting is its own page ending on a plain preview of what they will see; revoking is a page that says what they lose and what they keep." } } },
};

export const Grants = { name: 'Grants · two need renewing', ...screen('grants') };
export const GrantNew = { name: 'Granting scope', ...screen('grant-new') };
export const Revoke = { name: 'Revoking a grant', ...screen('revoke') };
export const Admins = { name: 'Admins · one billet waiting', ...screen('admins') };
export const Empty = { name: 'No grants yet', ...screen('empty') };

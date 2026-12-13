import AccountMenuVariants from './AccountMenuVariants.vue';

// Look and feel 0.11.0: the account menu (top right of the global header), drawn open. Current is the live menu; A to D
// are the variants to pick from. Each keeps every function: identity, roster sync line (Admins), access scope, View as,
// Exit view, Act as, Light/Dark, Help and release notes, Sign out.
const menu = (variant, viewing = false) => ({
    render: () => ({
        components: { AccountMenuVariants },
        setup: () => ({ variant, viewing }),
        template: '<AccountMenuVariants :variant="variant" :viewing="viewing" />',
    }),
});

export default {
    title: 'Rework/Look and feel/Account menu',
    parameters: { layout: 'fullscreen' },
};

export const Current = { name: 'Current', ...menu('current') };
export const CurrentViewing = { name: 'Current · viewing as', ...menu('current', true) };
export const A = { name: 'A Tidied', ...menu('a') };
export const AViewing = { name: 'A Tidied · viewing as', ...menu('a', true) };
export const B = { name: 'B Profile card', ...menu('b') };
export const BViewing = { name: 'B Profile card · viewing as', ...menu('b', true) };
export const C = { name: 'C Grouped', ...menu('c') };
export const CViewing = { name: 'C Grouped · viewing as', ...menu('c', true) };
export const D = { name: 'D Minimal', ...menu('d') };
export const DViewing = { name: 'D Minimal · viewing as', ...menu('d', true) };

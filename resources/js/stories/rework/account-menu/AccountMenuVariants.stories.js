import AccountMenu from '@/Layouts/partials/AccountMenu.vue';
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
export const A = { name: 'A Tidied (picked)', ...menu('a') };
export const AViewing = { name: 'A Tidied (picked) · viewing as', ...menu('a', true) };
export const B = { name: 'B Profile card', ...menu('b') };
export const BViewing = { name: 'B Profile card · viewing as', ...menu('b', true) };
export const C = { name: 'C Grouped', ...menu('c') };
export const CViewing = { name: 'C Grouped · viewing as', ...menu('c', true) };
export const D = { name: 'D Minimal', ...menu('d') };
export const DViewing = { name: 'D Minimal · viewing as', ...menu('d', true) };

// The built menu (Layouts/partials/AccountMenu.vue) on the same header, opened, to check against A side by side.

const props = (viewAs) => ({
    auth: {
        user: { id: 1, username: 'Hale.S', is_admin: true },
        profile: { rank_short: 'WO1', rank_full: 'Warrant Officer 1', billet: 'S1 Personnel NCO', mos: '42A', source: 'Cav roster (api.7cav.us)', fetched_at: new Date().toISOString() },
    },
    scopeTop: [],
    canActAs: true,
    features: { docs: true },
    viewAs: viewAs ? { kind: 'user', id: 7, label: 'MAJ Swanson.B', designation: '1-7', unitName: '1-7', admin: false } : null,
});
const built = (viewing) => ({
    parameters: { inertia: { url: '/home', props: props(viewing) } },
    render: () => ({
        components: { AccountMenu },
        template: '<div class="min-h-[560px] bg-background"><header class="flex h-14 items-center justify-end border-b px-4"><AccountMenu /></header></div>',
    }),
    play: async ({ canvasElement }) => {
        canvasElement.querySelector('[data-testid="user-menu"]').dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, button: 0, pointerType: 'mouse' }));
    },
});
export const Built = { name: 'Built · account menu', ...built(false) };
export const BuiltViewing = { name: 'Built · account menu · viewing as', ...built(true) };

import BookmarkLand from './BookmarkLand.vue';

// Bookmarking a page: the bookmark button fills and the page takes its place in the sidebar's Bookmarks group
// (11 December 2026). Each variant comes twice: with bookmarks already there, and as the first bookmark (the group
// opens too). With motion reduced (the OS setting), every variant shows the end state with no movement.
const variant = (v, first = false) => ({
    render: () => ({
        components: { BookmarkLand },
        setup: () => ({ v, first }),
        template: '<BookmarkLand :variant="v" :first="first" />',
    }),
});

export default {
    title: 'Rework/Animations/Bookmarking',
    parameters: { layout: 'fullscreen' },
};

export const DropSparksF = { name: 'F Drop in with sparks (picked)', ...variant('f') };
export const FirstF = { name: 'First bookmark · F Drop in with sparks (picked)', ...variant('f', true) };
export const FlyA = { name: 'A Fly in an arc', ...variant('a') };
export const DropB = { name: 'B Drop in', ...variant('b') };
export const PageC = { name: 'C Page flies in', ...variant('c') };
export const SparksD = { name: 'D Arc and sparks', ...variant('d') };
export const PopE = { name: 'E Pop only (live today)', ...variant('e') };
export const FirstA = { name: 'First bookmark · A Fly in an arc', ...variant('a', true) };
export const FirstB = { name: 'First bookmark · B Drop in', ...variant('b', true) };
export const FirstC = { name: 'First bookmark · C Page flies in', ...variant('c', true) };
export const FirstD = { name: 'First bookmark · D Arc and sparks', ...variant('d', true) };

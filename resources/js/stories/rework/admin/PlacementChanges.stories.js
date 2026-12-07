import PlacementChanges from './PlacementChanges.vue';
import '../systems.css';

// UI rework, Org structure inside the picked Epic 1 shell, built as recommended (no variant round).
const screen = (name) => ({
    render: () => ({
        components: { PlacementChanges },
        setup: () => ({ name }),
        template: '<PlacementChanges :screen="name" />',
    }),
});

export default {
    title: 'Rework/Org structure/Placement changes',
    parameters: { layout: 'fullscreen', docs: { description: { component: "Built straight as the recommended design: Org structure's second tab, every move between units by day, from and to, with who made it; an undone move is struck through and the move that undid it says so." } } },
};

export const List = { name: "The last 14 days", ...screen('list') };
export const Empty = { name: "No moves", ...screen('empty') };

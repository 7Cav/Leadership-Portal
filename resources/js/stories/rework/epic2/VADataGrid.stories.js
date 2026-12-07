import VADataGrid from './VADataGrid.vue';
import '../systems.css';

// UI rework, Epic 2 (Roster & trooper sync, stories 2.3 to 2.9) inside the picked Epic 1 shell: variant A Data grid.
// The roster is one grid grouped by section; unplaced troopers are a saved view of the roster; placing one opens the record flyout with section and required reason.
const screen = (name) => ({
    render: () => ({
        components: { VADataGrid },
        setup: () => ({ name }),
        template: '<VADataGrid :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 2 Roster and sync/Variant A Data grid',
    parameters: { layout: 'fullscreen', docs: { description: { component: 'The roster is one grid grouped by section; unplaced troopers are a saved view of the roster; placing one opens the record flyout with section and required reason.' } } },
};

export const Roster = { name: 'Roster', ...screen('roster') };
export const RosterStale = { name: 'Roster · last sync failed', ...screen('roster-stale') };
export const Unplaced = { name: 'Unplaced · placing a trooper', ...screen('unplaced') };
export const UnplacedNone = { name: 'Unplaced · none', ...screen('unplaced-none') };
export const Sync = { name: 'Admin · Roster sync and import', ...screen('sync') };

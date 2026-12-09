import VBOrderOfBattle from './VBOrderOfBattle.vue';
import '../systems.css';

// UI rework, Epic 2 (Roster & trooper sync, stories 2.3 to 2.9) inside the picked Epic 1 shell: variant B Order of battle.
// The platoon drawn as an order of battle, one block per section with its leader on top; unplaced troopers wait in a tray; placing one is a short dialog. The sync page leads with its problems.
const screen = (name) => ({
    render: () => ({
        components: { VBOrderOfBattle },
        setup: () => ({ name }),
        template: '<VBOrderOfBattle :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 2 Roster and sync/Variant B Order of battle',
    parameters: { layout: 'fullscreen', docs: { description: { component: 'The platoon drawn as an order of battle, one block per section with its leader on top; unplaced troopers wait in a tray; placing one is a short dialog. The sync page leads with its problems.' } } },
};

export const Roster = { name: 'Roster', ...screen('roster') };
export const RosterStale = { name: 'Roster · last sync failed', ...screen('roster-stale') };
export const Unplaced = { name: 'Unplaced · placing a trooper', ...screen('unplaced') };
export const UnplacedNone = { name: 'Unplaced · none', ...screen('unplaced-none') };
export const Sync = { name: 'Admin · Roster sync and import', ...screen('sync') };

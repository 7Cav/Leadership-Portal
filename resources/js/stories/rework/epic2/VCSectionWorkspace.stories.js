import VCSectionWorkspace from './VCSectionWorkspace.vue';
import '../systems.css';

// UI rework, Epic 2 (Roster & trooper sync, stories 2.3 to 2.9) inside the picked Epic 1 shell: variant C Section workspace.
// Master and detail: pick a section, read its roster; leavers listed apart. Unplaced troopers are an admin queue worked one at a time. The sync page shows what each run changed.
const screen = (name) => ({
    render: () => ({
        components: { VCSectionWorkspace },
        setup: () => ({ name }),
        template: '<VCSectionWorkspace :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 2 Roster and sync/Variant C Section workspace',
    parameters: { layout: 'fullscreen', docs: { description: { component: 'Master and detail: pick a section, read its roster; leavers listed apart. Unplaced troopers are an admin queue worked one at a time. The sync page shows what each run changed.' } } },
};

export const Roster = { name: 'Roster', ...screen('roster') };
export const RosterStale = { name: 'Roster · last sync failed', ...screen('roster-stale') };
export const Unplaced = { name: 'Unplaced · placing a trooper', ...screen('unplaced') };
export const UnplacedNone = { name: 'Unplaced · none', ...screen('unplaced-none') };
export const Sync = { name: 'Admin · Roster sync and import', ...screen('sync') };

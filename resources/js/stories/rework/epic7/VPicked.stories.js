import VPicked from './VPicked.vue';
import '../systems.css';

// UI rework, Epic 7 (Automatic SP attendance capture) as picked: Game identities from variant A, capture on the roll call from variant C.
const screen = (name) => ({
    render: () => ({
        components: { VPicked },
        setup: () => ({ name }),
        template: '<VPicked :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 7 Attendance capture/Picked A identities, C roll call',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The picked Epic 7: Game identities from variant A (a table with a column per game, coverage tiles, filter tabs and the add flyout), capture on the picked roll call from variant C (one status line for the server, a warning icon by a trooper with no game identity, opening a popup to link one)." } } },
};

export const Identities = { name: 'Game identities · adding one', ...screen('identities') };
export const IdentitiesCollision = { name: 'Game identities · ID already linked', ...screen('identities-collision') };
export const Capture = { name: 'Roll call · captured, one trooper not linked', ...screen('capture') };
export const UnmatchedLink = { name: 'Roll call · linking from the warning icon', ...screen('unmatched-link') };
export const TelemetryDown = { name: 'Roll call · server could not be read', ...screen('telemetry-down') };
export const NotConfigured = { name: 'Roll call · no server set up', ...screen('not-configured') };

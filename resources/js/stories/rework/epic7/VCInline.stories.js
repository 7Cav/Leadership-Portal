import VCInline from './VCInline.vue';
import '../systems.css';

// UI rework, Epic 7 (Automatic SP attendance capture, stories 7.2 and 7.7 to 7.9) inside the picked Epic 1 shell and,
// for capture, the picked Epic 3 roll call. The identities page as a trooper-by-game grid with the add form as a popover on the cell. On the picked roll call, the server is one status line, and a trooper with no game identity gets a warning icon by their name that opens a popup to link one, offering the players the server saw who match nobody.
const screen = (name) => ({
    render: () => ({
        components: { VCInline },
        setup: () => ({ name }),
        template: '<VCInline :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 7 Attendance capture/Variant C Inline',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The identities page as a trooper-by-game grid with the add form as a popover on the cell. On the picked roll call, the server is one status line, and a trooper with no game identity gets a warning icon by their name that opens a popup to link one, offering the players the server saw who match nobody." } } },
};

export const Identities = { name: 'Game identities · adding one', ...screen('identities') };
export const IdentitiesCollision = { name: 'Game identities · ID already linked', ...screen('identities-collision') };
export const Capture = { name: 'Roll call · captured, one trooper not linked', ...screen('capture') };
export const UnmatchedLink = { name: 'Roll call · linking from the warning icon', ...screen('unmatched-link') };
export const TelemetryDown = { name: 'Roll call · server could not be read', ...screen('telemetry-down') };
export const NotConfigured = { name: 'Roll call · no server set up', ...screen('not-configured') };

import VBGuided from './VBGuided.vue';
import '../systems.css';

// UI rework, Epic 7 (Automatic SP attendance capture, stories 7.2 and 7.7 to 7.9) inside the picked Epic 1 shell and,
// for capture, the picked Epic 3 roll call. The identities page as the roster in sections, each trooper with a slot per game saying what is linked and how, the add form opening in the row. On the picked roll call, capture is said in a sentence and the unmatched players come first as a short who-is-this step with the suggestion as a button; a server that cannot be read is said plainly, with when it is tried again.
const screen = (name) => ({
    render: () => ({
        components: { VBGuided },
        setup: () => ({ name }),
        template: '<VBGuided :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 7 Attendance capture/Variant B Guided',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The identities page as the roster in sections, each trooper with a slot per game saying what is linked and how, the add form opening in the row. On the picked roll call, capture is said in a sentence and the unmatched players come first as a short who-is-this step with the suggestion as a button; a server that cannot be read is said plainly, with when it is tried again." } } },
};

export const Identities = { name: 'Game identities · adding one', ...screen('identities') };
export const IdentitiesCollision = { name: 'Game identities · ID already linked', ...screen('identities-collision') };
export const Capture = { name: 'Roll call · captured, 2 players unmatched', ...screen('capture') };
export const UnmatchedLink = { name: 'Roll call · linking an unmatched player', ...screen('unmatched-link') };
export const TelemetryDown = { name: 'Roll call · server could not be read', ...screen('telemetry-down') };
export const NotConfigured = { name: 'Roll call · no server set up', ...screen('not-configured') };

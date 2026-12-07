import VAConsole from './VAConsole.vue';
import '../systems.css';

// UI rework, Epic 7 (Automatic SP attendance capture, stories 7.2 and 7.7 to 7.9) inside the picked Epic 1 shell and,
// for capture, the picked Epic 3 roll call. The identities page as a table of everyone in scope with a column per game, filter tabs and a flyout to add an ID. On the picked roll call, capture is a stats strip above the rows and the unmatched players a table below them, each with a trooper picker and Not one of ours; a server that cannot be read becomes a notice and marking is manual.
const screen = (name) => ({
    render: () => ({
        components: { VAConsole },
        setup: () => ({ name }),
        template: '<VAConsole :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 7 Attendance capture/Variant A Console',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The identities page as a table of everyone in scope with a column per game, filter tabs and a flyout to add an ID. On the picked roll call, capture is a stats strip above the rows and the unmatched players a table below them, each with a trooper picker and Not one of ours; a server that cannot be read becomes a notice and marking is manual." } } },
};

export const Identities = { name: 'Game identities · adding one', ...screen('identities') };
export const IdentitiesCollision = { name: 'Game identities · ID already linked', ...screen('identities-collision') };
export const Capture = { name: 'Roll call · captured, 2 players unmatched', ...screen('capture') };
export const UnmatchedLink = { name: 'Roll call · linking an unmatched player', ...screen('unmatched-link') };
export const TelemetryDown = { name: 'Roll call · server could not be read', ...screen('telemetry-down') };
export const NotConfigured = { name: 'Roll call · no server set up', ...screen('not-configured') };

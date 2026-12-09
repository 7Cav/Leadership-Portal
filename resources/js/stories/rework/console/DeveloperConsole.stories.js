import DeveloperConsole from './DeveloperConsole.vue';
import '../systems.css';

// Developer console mockup, for the console-access ticket: a real shell in portal-app from the portal, inside the
// picked Epic 1 shell and foundation A.
const screen = (name) => ({
    render: () => ({
        components: { DeveloperConsole },
        setup: () => ({ name }),
        template: '<DeveloperConsole :screen="name" />',
    }),
});

export default {
    title: 'Rework/Developer console/Console',
    parameters: {
        layout: 'fullscreen',
        docs: {
            description: {
                component:
                    "Settings › Developer console, for users granted console access from the host shell. A session opens after a reason and a 7cav.us sign-in from the last 15 minutes, runs `sh` in portal-app as www-data with tabs, a Ctrl+K command list and a Logs panel, and closes after 30 minutes without input or 4 hours. Every line entered is recorded in the audit log; the output is not.",
            },
        },
    },
};

export const Gate = { name: 'Opening · confirm on 7cav.us', ...screen('gate') };
export const GateFresh = { name: 'Opening · signed in recently', ...screen('gate-fresh') };
export const Shell = { name: 'A session open', ...screen('shell') };
export const Palette = { name: 'Commands (Ctrl+K)', ...screen('palette') };
export const Idle = { name: 'About to close for inactivity', ...screen('idle') };
export const Closed = { name: 'Closed after 30 minutes idle', ...screen('closed') };

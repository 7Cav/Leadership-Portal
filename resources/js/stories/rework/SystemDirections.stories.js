import SystemSpecimen from './SystemSpecimen.vue';
import { fieldManual, opsConsole, quietChrome } from './systems.js';
import './systems.css';

// UI rework, step 1 (December 2026): three design-system directions after the testers' "too cluttered" feedback.
// Each has a Foundations sheet (type, colour roles, rules, buttons, fields, status, the one Notice) and the same
// roll call screen in its own shell. Pick one; it moves into app.css and the ui/ primitives, the others are deleted.
const specimen = (sys, view) => ({
    render: () => ({
        components: { SystemSpecimen },
        setup: () => ({ sys, view }),
        template: '<SystemSpecimen :sys="sys" :view="view" />',
    }),
});

export default {
    title: 'Rework/1 System directions',
    parameters: { layout: 'fullscreen' },
};

export const AFieldManualFoundations = { name: 'A · Field manual · Foundations', ...specimen(fieldManual, 'primitives') };
export const AFieldManualScreen = { name: 'A · Field manual · Roll call screen', ...specimen(fieldManual, 'screen') };
export const BOpsConsoleFoundations = { name: 'B · Ops console · Foundations', ...specimen(opsConsole, 'primitives') };
export const BOpsConsoleScreen = { name: 'B · Ops console · Roll call screen', ...specimen(opsConsole, 'screen') };
export const CQuietChromeFoundations = { name: 'C · Quiet chrome · Foundations', ...specimen(quietChrome, 'primitives') };
export const CQuietChromeScreen = { name: 'C · Quiet chrome · Roll call screen', ...specimen(quietChrome, 'screen') };

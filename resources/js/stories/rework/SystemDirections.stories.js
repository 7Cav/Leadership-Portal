import SystemSpecimen from './SystemSpecimen.vue';
import { fieldManual } from './systems.js';
import './systems.css';

// UI rework, step 1 (December 2026): the picked design-system direction, A Field manual, kept as the reference: its
// Foundations sheet (type, colour roles, rules, buttons, fields, status, the one Notice) and the roll call screen in
// its shell. The two directions not picked were deleted in Story 10.25.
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

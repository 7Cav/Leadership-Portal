import ShellEntry from './ShellEntry.vue';

// Entering the tutorial, View as and Act as: how the mode's bar arrives (11 December 2026). Pick one per mode, or one
// for all three. With motion reduced (the OS setting), every variant shows the bar with no movement.
const variant = (mode, v) => ({
    render: () => ({
        components: { ShellEntry },
        setup: () => ({ mode, v }),
        template: '<ShellEntry :mode="mode" :variant="v" />',
    }),
});

export default {
    title: 'Rework/Animations/Entering a mode',
    parameters: { layout: 'fullscreen' },
};

const VARIANTS = { a: 'A Slide down', b: 'B Wipe', c: 'C Edge glow', d: 'D Slide and edge glow', e: 'E None (live today)' };
const MODES = { tutorial: 'Tutorial', view: 'View as', act: 'Act as' };

export const TutorialA = { name: `${MODES.tutorial} · ${VARIANTS.a}`, ...variant('tutorial', 'a') };
export const TutorialB = { name: `${MODES.tutorial} · ${VARIANTS.b}`, ...variant('tutorial', 'b') };
export const TutorialC = { name: `${MODES.tutorial} · C Frame draws in`, ...variant('tutorial', 'c') };
export const TutorialD = { name: `${MODES.tutorial} · D Slide and frame draws in (picked)`, ...variant('tutorial', 'd') };
export const TutorialE = { name: `${MODES.tutorial} · ${VARIANTS.e}`, ...variant('tutorial', 'e') };
export const ViewA = { name: `${MODES.view} · ${VARIANTS.a}`, ...variant('view', 'a') };
export const ViewB = { name: `${MODES.view} · ${VARIANTS.b}`, ...variant('view', 'b') };
export const ViewC = { name: `${MODES.view} · ${VARIANTS.c}`, ...variant('view', 'c') };
export const ViewD = { name: `${MODES.view} · ${VARIANTS.d} (picked)`, ...variant('view', 'd') };
export const ViewE = { name: `${MODES.view} · ${VARIANTS.e}`, ...variant('view', 'e') };
export const ActA = { name: `${MODES.act} · ${VARIANTS.a}`, ...variant('act', 'a') };
export const ActB = { name: `${MODES.act} · ${VARIANTS.b}`, ...variant('act', 'b') };
export const ActC = { name: `${MODES.act} · ${VARIANTS.c}`, ...variant('act', 'c') };
export const ActD = { name: `${MODES.act} · ${VARIANTS.d} (picked)`, ...variant('act', 'd') };
export const ActE = { name: `${MODES.act} · ${VARIANTS.e}`, ...variant('act', 'e') };

import ShellSwitch from './ShellSwitch.vue';

// Switching between View as and Act as, and leaving either (11 December 2026). Entering uses D (slide down and edge
// glow) for both, as picked. With motion reduced, every variant lands on its end state with no movement.
const variant = (change, v) => ({
    render: () => ({
        components: { ShellSwitch },
        setup: () => ({ change, v }),
        template: '<ShellSwitch :change="change" :variant="v" />',
    }),
});

export default {
    title: 'Rework/Animations/Switching and leaving a mode',
    parameters: { layout: 'fullscreen' },
};

export const ViewToActA = { name: 'View as → Act as · A Wipe over', ...variant('view-to-act', 'a') };
export const ViewToActB = { name: 'View as → Act as · B Swap, no edge glow (picked)', ...variant('view-to-act', 'b') };
export const ViewToActC = { name: 'View as → Act as · C Colour morph', ...variant('view-to-act', 'c') };
export const ActToViewA = { name: 'Act as → View only · A Wipe over', ...variant('act-to-view', 'a') };
export const ActToViewB = { name: 'Act as → View only · B Swap, no edge glow (picked)', ...variant('act-to-view', 'b') };
export const ActToViewC = { name: 'Act as → View only · C Colour morph', ...variant('act-to-view', 'c') };
export const LeaveViewA = { name: 'Exit view · A Collapse (picked)', ...variant('leave-view', 'a') };
export const LeaveViewB = { name: 'Exit view · B Wipe out', ...variant('leave-view', 'b') };
export const LeaveViewC = { name: 'Exit view · C Collapse and toast', ...variant('leave-view', 'c') };
export const LeaveActA = { name: 'Stop acting · A Collapse (picked)', ...variant('leave-act', 'a') };
export const LeaveActB = { name: 'Stop acting · B Wipe out', ...variant('leave-act', 'b') };
export const LeaveActC = { name: 'Stop acting · C Collapse and toast', ...variant('leave-act', 'c') };

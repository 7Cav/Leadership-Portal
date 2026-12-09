import VCWorkspace from './VCWorkspace.vue';
import '../systems.css';

// UI rework, Epic 6 (Trooper records and training readiness, stories 6.3 to 6.9) inside the picked Epic 1 shell.
// The trooper's unit stays in a list on the left so a leader walks the section without going back; the record is a set of cards, with training drawn as the trooper's own matrix row. The matrix is a heat grid of large marks, and choosing a course pins a pane naming who holds it, who is on it and who still needs it.
const screen = (name) => ({
    render: () => ({
        components: { VCWorkspace },
        setup: () => ({ name }),
        template: '<VCWorkspace :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 6 Trooper records and training/Variant C Workspace',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The trooper's unit stays in a list on the left so a leader walks the section without going back; the record is a set of cards, with training drawn as the trooper's own matrix row. The matrix is a heat grid of large marks, and choosing a course pins a pane naming who holds it, who is on it and who still needs it." } } },
};

export const Milpac = { name: 'Trooper page · at risk, in scope', ...screen('milpac') };
export const MilpacNew = { name: 'Trooper page · recruit, not placed yet', ...screen('milpac-new') };
export const MilpacDeparted = { name: 'Trooper page · discharged, roster sync failing', ...screen('milpac-departed') };
export const Denied = { name: 'Trooper page · outside your command', ...screen('denied') };
export const Matrix = { name: 'Training readiness matrix', ...screen('matrix') };
export const MatrixEmpty = { name: 'Training readiness · nobody placed yet', ...screen('matrix-empty') };

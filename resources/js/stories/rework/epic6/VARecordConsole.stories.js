import VARecordConsole from './VARecordConsole.vue';
import '../systems.css';

// UI rework, Epic 6 (Trooper records and training readiness, stories 6.3 to 6.9) inside the picked Epic 1 shell.
// The trooper's page as a record: a facts strip across the top with its source, attendance and the service record in the main column, courses and awards in a right rail. The matrix is a dense grid with sections as row groups, a coverage bar under every course and a toolbar to narrow it.
const screen = (name) => ({
    render: () => ({
        components: { VARecordConsole },
        setup: () => ({ name }),
        template: '<VARecordConsole :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 6 Trooper records and training/Variant A Record console',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The trooper's page as a record: a facts strip across the top with its source, attendance and the service record in the main column, courses and awards in a right rail. The matrix is a dense grid with sections as row groups, a coverage bar under every course and a toolbar to narrow it." } } },
};

export const Milpac = { name: 'Trooper page · at risk, in scope', ...screen('milpac') };
export const MilpacNew = { name: 'Trooper page · recruit, not placed yet', ...screen('milpac-new') };
export const MilpacDeparted = { name: 'Trooper page · discharged, roster sync failing', ...screen('milpac-departed') };
export const Denied = { name: 'Trooper page · outside your command', ...screen('denied') };
export const Matrix = { name: 'Training readiness matrix', ...screen('matrix') };
export const MatrixEmpty = { name: 'Training readiness · nobody placed yet', ...screen('matrix-empty') };

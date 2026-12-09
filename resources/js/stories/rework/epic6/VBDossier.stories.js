import VBDossier from './VBDossier.vue';
import '../systems.css';

// UI rework, Epic 6 (Trooper records and training readiness, stories 6.3 to 6.9) inside the picked Epic 1 shell.
// The picked Epic 4 trooper page carried on down one calm column: who they are in a sentence, what needs the leader, the weeks, then training said in words, awards, the service record as a timeline and the record facts last. The matrix leads with the gaps: every course as a row, worst coverage first, naming who still needs it, with the full grid below.
const screen = (name) => ({
    render: () => ({
        components: { VBDossier },
        setup: () => ({ name }),
        template: '<VBDossier :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 6 Trooper records and training/Variant B Dossier',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The picked Epic 4 trooper page carried on down one calm column: who they are in a sentence, what needs the leader, the weeks, then training said in words, awards, the service record as a timeline and the record facts last. The matrix leads with the gaps: every course as a row, worst coverage first, naming who still needs it, with the full grid below." } } },
};

export const Milpac = { name: 'Trooper page · at risk, in scope', ...screen('milpac') };
export const MilpacNew = { name: 'Trooper page · recruit, not placed yet', ...screen('milpac-new') };
export const MilpacDeparted = { name: 'Trooper page · discharged, roster sync failing', ...screen('milpac-departed') };
export const Denied = { name: 'Trooper page · outside your command', ...screen('denied') };
export const Matrix = { name: 'Training readiness matrix', ...screen('matrix') };
export const MatrixEmpty = { name: 'Training readiness · nobody placed yet', ...screen('matrix-empty') };

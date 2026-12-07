import VAAttendanceGrid from './VAAttendanceGrid.vue';
import '../systems.css';

// UI rework, Epic 4 (Section overview and at-risk detection, stories 4.3 to 4.9) inside the picked Epic 1 shell.
// Attendance is a view of the picked roster grid: status, RC and SP over 30 days pinned left, 20 split week cells right, saved filters for At risk and On LOA, the trooper in the record flyout, sections folding into aggregate rows at platoon scope.
const screen = (name) => ({
    render: () => ({
        components: { VAAttendanceGrid },
        setup: () => ({ name }),
        template: '<VAAttendanceGrid :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 4 Attendance and at risk/Variant A Attendance grid',
    parameters: { layout: 'fullscreen', docs: { description: { component: "Attendance is a view of the picked roster grid: status, RC and SP over 30 days pinned left, 20 split week cells right, saved filters for At risk and On LOA, the trooper in the record flyout, sections folding into aggregate rows at platoon scope." } } },
};

export const Section = { name: 'Section attendance', ...screen('section') };
export const Trooper = { name: 'Trooper detail', ...screen('trooper') };
export const Platoon = { name: 'Platoon · sections as rows', ...screen('platoon') };
export const LoaStale = { name: 'LOA sync failing · stale leave', ...screen('loa-stale') };
export const LoaNever = { name: 'LOA never synced', ...screen('loa-never') };
export const LoaReview = { name: 'Admin · LOA sync and threads in review', ...screen('loa-review') };

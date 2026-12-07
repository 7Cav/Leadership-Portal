import VCWorkspace from './VCWorkspace.vue';
import '../systems.css';

// UI rework, Staff report (pages/StaffReports.vue and StaffReport.vue) inside the picked Epic 1 shell.
// Everyone you read stays in a list on the left and the picked report on the right, so you walk the HQs without going back; your own reports list your weeks the same way. Writing a report is a checklist where each question folds to its answer once given.
const screen = (name) => ({
    render: () => ({
        components: { VCWorkspace },
        setup: () => ({ name }),
        template: '<VCWorkspace :screen="name" />',
    }),
});

export default {
    title: 'Rework/Staff report/Variant C Workspace',
    parameters: { layout: 'fullscreen', docs: { description: { component: "Everyone you read stays in a list on the left and the picked report on the right, so you walk the HQs without going back; your own reports list your weeks the same way. Writing a report is a checklist where each question folds to its answer once given." } } },
};

export const Overview = { name: 'Overview · this week', ...screen('overview') };
export const OverviewEmpty = { name: 'Overview · no staff to read', ...screen('overview-empty') };
export const Compose = { name: 'Your report · picking practices', ...screen('compose') };
export const ComposePresence = { name: 'Your report · presence, office hour', ...screen('compose-presence') };
export const Sent = { name: 'Your report · sent', ...screen('sent') };
export const Reader = { name: "A staff member's report · server disagrees", ...screen('reader') };
export const Locked = { name: 'Your report · locked, unlock asked', ...screen('locked') };

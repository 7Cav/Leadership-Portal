import VBGuided from './VBGuided.vue';
import '../systems.css';

// UI rework, Staff report (pages/StaffReports.vue and StaffReport.vue) inside the picked Epic 1 shell.
// The overview reads as a brief: who has not sent, where the game server or a section disagrees, who missed the rule, then the HQs as calm lists. Writing a report is one question at a time with the steps on the left, as in the picked roll call flow; a sent report reads as a short document.
const screen = (name) => ({
    render: () => ({
        components: { VBGuided },
        setup: () => ({ name }),
        template: '<VBGuided :screen="name" />',
    }),
});

export default {
    title: 'Rework/Staff report/Variant B Guided',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The overview reads as a brief: who has not sent, where the game server or a section disagrees, who missed the rule, then the HQs as calm lists. Writing a report is one question at a time with the steps on the left, as in the picked roll call flow; a sent report reads as a short document." } } },
};

export const Overview = { name: 'Overview · this week', ...screen('overview') };
export const OverviewEmpty = { name: 'Overview · no staff to read', ...screen('overview-empty') };
export const Compose = { name: 'Your report · picking practices', ...screen('compose') };
export const ComposePresence = { name: 'Your report · presence, office hour', ...screen('compose-presence') };
export const Sent = { name: 'Your report · sent', ...screen('sent') };
export const Reader = { name: "A staff member's report · server disagrees", ...screen('reader') };
export const Locked = { name: 'Your report · locked, unlock asked', ...screen('locked') };

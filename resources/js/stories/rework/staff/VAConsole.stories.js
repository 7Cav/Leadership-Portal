import VAConsole from './VAConsole.vue';
import '../systems.css';

// UI rework, Staff report (pages/StaffReports.vue and StaffReport.vue) inside the picked Epic 1 shell.
// The overview as one table per HQ with the same columns down the page, the HQ's unit health as a strip of figures with their 8-week lines and filter tabs. Writing a report is one form with numbered questions and the report as it will read beside it; a sent report is a record page with what the game server saw beside each answer.
const screen = (name) => ({
    render: () => ({
        components: { VAConsole },
        setup: () => ({ name }),
        template: '<VAConsole :screen="name" />',
    }),
});

export default {
    title: 'Rework/Staff report/Variant A Console',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The overview as one table per HQ with the same columns down the page, the HQ's unit health as a strip of figures with their 8-week lines and filter tabs. Writing a report is one form with numbered questions and the report as it will read beside it; a sent report is a record page with what the game server saw beside each answer." } } },
};

export const Overview = { name: 'Overview · this week', ...screen('overview') };
export const OverviewEmpty = { name: 'Overview · no staff to read', ...screen('overview-empty') };
export const Compose = { name: 'Your report · picking practices', ...screen('compose') };
export const ComposePresence = { name: 'Your report · presence, office hour', ...screen('compose-presence') };
export const Sent = { name: 'Your report · sent', ...screen('sent') };
export const Reader = { name: "A staff member's report · server disagrees", ...screen('reader') };
export const Locked = { name: 'Your report · locked, unlock asked', ...screen('locked') };

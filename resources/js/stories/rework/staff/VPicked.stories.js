import VPicked from './VPicked.vue';
import '../systems.css';

// UI rework, Staff report as picked: the overview from variant A, the rest from variant B.
const screen = (name) => ({
    render: () => ({
        components: { VPicked },
        setup: () => ({ name }),
        template: '<VPicked :screen="name" />',
    }),
});

export default {
    title: 'Rework/Staff report/Picked A overview, B report',
    parameters: { layout: 'fullscreen', docs: { description: { component: "The picked Staff report: the overview from variant A (one table per HQ, the HQ's health strip with 8-week lines, filter tabs), writing the report as variant B's five-step flow, and sent, locked and other staff members' reports read as B's document." } } },
};

export const Overview = { name: 'Overview · this week', ...screen('overview') };
export const OverviewEmpty = { name: 'Overview · no staff to read', ...screen('overview-empty') };
export const Compose = { name: 'Your report · picking practices', ...screen('compose') };
export const ComposePresence = { name: 'Your report · presence, office hour', ...screen('compose-presence') };
export const Sent = { name: 'Your report · sent', ...screen('sent') };
export const Reader = { name: "A staff member's report · server disagrees", ...screen('reader') };
export const Locked = { name: 'Your report · locked, unlock asked', ...screen('locked') };

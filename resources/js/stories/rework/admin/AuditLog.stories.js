import AuditLog from './AuditLog.vue';
import '../systems.css';

// UI rework, Audit log inside the picked Epic 1 shell, built as recommended (no variant round).
const screen = (name) => ({
    render: () => ({
        components: { AuditLog },
        setup: () => ({ name }),
        template: '<AuditLog :screen="name" />',
    }),
});

export default {
    title: 'Rework/Audit log/Recommended',
    parameters: { layout: 'fullscreen', docs: { description: { component: "Built straight as the recommended design: a slim filter bar and the entries by day, each a sentence (who did what to what, and why); the changes, target type and ID, the page and the digest open in a flyout." } } },
};

export const List = { name: "Entries this week", ...screen('list') };
export const Entry = { name: "An entry open", ...screen('entry') };
export const Empty = { name: "Nothing matches the filters", ...screen('empty') };

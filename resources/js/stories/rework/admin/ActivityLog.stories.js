import ActivityLog from './ActivityLog.vue';
import '../systems.css';

// UI rework, Activity log inside the picked Epic 1 shell, built as recommended (no variant round).
const screen = (name) => ({
    render: () => ({
        components: { ActivityLog },
        setup: () => ({ name }),
        template: '<ActivityLog :screen="name" />',
    }),
});

export default {
    title: 'Rework/Activity log/Recommended',
    parameters: { layout: 'fullscreen', docs: { description: { component: "Built straight as the recommended design: the audit log's frame for one job, retracing what a person opened before a bug report; a view-as in effect is a quiet tag on the visit." } } },
};

export const List = { name: "One person's visits", ...screen('list') };
export const Empty = { name: "No visits in the span", ...screen('empty') };

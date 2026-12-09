import Templates from './Templates.vue';
import '../systems.css';

// UI rework, Templates inside the picked Epic 1 shell, built as recommended (no variant round).
const screen = (name) => ({
    render: () => ({
        components: { Templates },
        setup: () => ({ name }),
        template: '<Templates :screen="name" />',
    }),
});

export default {
    title: 'Rework/Templates/Recommended',
    parameters: { layout: 'fullscreen', docs: { description: { component: "Built straight as the recommended design: the list and detail layout of Org structure and Staff grants; the open template has Edit (the text beside a live preview filled from a real section) and Versions (make an older one active again, with a reason)." } } },
};

export const Edit = { name: "Editing, with the preview", ...screen('edit') };
export const Versions = { name: "Versions \u00b7 going back to one", ...screen('versions') };
export const Empty = { name: "No companies yet", ...screen('empty') };

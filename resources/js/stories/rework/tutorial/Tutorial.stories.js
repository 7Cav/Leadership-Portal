import Tutorial from './Tutorial.vue';
import '../systems.css';

// UI rework, the tutorial area inside the picked Epic 1 shell, built as recommended (no variant round).
const screen = (name) => ({
    render: () => ({
        components: { Tutorial },
        setup: () => ({ name }),
        template: '<Tutorial :screen="name" />',
    }),
});

export default {
    title: 'Rework/Tutorial/Recommended',
    parameters: {
        layout: 'fullscreen',
        docs: {
            description: {
                component:
                    'The tutorial area on foundation A, same content and actions as today. The getting started guide gets plain panels, the 24px page title and one gold button per screen. The hands-on tutorial moves its notice back into a bar above the header, in the tutorial blue and in the same place as the view-as bar, so Start over and Exit tutorial stay on screen however far the page scrolls. The coach card is a floating panel whose Next step stays blue, apart from the page’s own gold button.',
            },
        },
    },
};

export const DocsHome = { name: 'Docs home · the way in', ...screen('docs-home') };
export const Step = { name: 'Guide step · in progress', ...screen('step') };
export const StepLast = { name: 'Guide step · last step', ...screen('step-last') };
export const Practice = { name: 'Hands-on · step in progress', ...screen('practice') };
export const PracticeReady = { name: 'Hands-on · step done, Next step open', ...screen('practice-ready') };
export const PracticeScrolled = { name: 'Hands-on · scrolled, card folded', ...screen('practice-scrolled') };
export const PracticeFinished = { name: 'Hands-on · finished', ...screen('practice-finished') };

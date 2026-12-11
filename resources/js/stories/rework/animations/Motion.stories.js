import Motion from './Motion.vue';

export default {
    title: 'Foundations/Motion',
    parameters: { layout: 'fullscreen' },
};

export const Tokens = { name: 'Tokens and animations', render: () => ({ components: { Motion }, template: '<Motion />' }) };

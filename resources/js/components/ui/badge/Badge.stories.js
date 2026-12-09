import { PhCheck, PhWarning } from '@phosphor-icons/vue';
import { Badge } from '.';

const variants = ['good', 'neutral', 'info', 'bad', 'warn', 'gold'];

export default {
    title: 'UI/Badge',
    component: Badge,
    argTypes: { variant: { control: 'select', options: variants } },
    args: { variant: 'neutral' },
};

export const Playground = {
    render: (args) => ({
        components: { Badge },
        setup: () => ({ args }),
        template: '<Badge v-bind="args">Excused</Badge>',
    }),
};

// A status always carries a word; the colour only repeats it. Gold is the one accent, so it is rare.
export const Variants = {
    render: () => ({
        components: { Badge },
        setup: () => ({ variants, words: { good: 'Sent', neutral: 'Expired', info: 'In review', bad: 'At risk · 2 missed', warn: 'Holding', gold: 'You' } }),
        template: `
            <div class="flex flex-wrap items-center gap-2">
                <Badge v-for="variant in variants" :key="variant" :variant="variant">{{ words[variant] }}</Badge>
            </div>`,
    }),
};

export const WithIcon = {
    render: () => ({
        components: { Badge, PhCheck, PhWarning },
        template: `
            <div class="flex flex-wrap items-center gap-2">
                <Badge variant="good"><PhCheck />Sent</Badge>
                <Badge variant="warn"><PhWarning />Last sync failed</Badge>
            </div>`,
    }),
};

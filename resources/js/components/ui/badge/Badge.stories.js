import { PhCheck } from '@phosphor-icons/vue';
import { Badge } from '.';

const variants = ['default', 'secondary', 'destructive', 'outline', 'success', 'warning', 'danger', 'info'];

export default {
    title: 'UI/Badge',
    component: Badge,
    argTypes: { variant: { control: 'select', options: variants } },
    args: { variant: 'default' },
};

export const Playground = {
    render: (args) => ({
        components: { Badge },
        setup: () => ({ args }),
        template: '<Badge v-bind="args">Present</Badge>',
    }),
};

// The tinted status variants (success / warning / danger / info) are the portal's own; `default` is the gold accent.
export const Variants = {
    render: () => ({
        components: { Badge },
        setup: () => ({ variants }),
        template: `
            <div class="flex flex-wrap items-center gap-2">
                <Badge v-for="variant in variants" :key="variant" :variant="variant">{{ variant }}</Badge>
            </div>`,
    }),
};

export const WithIcon = {
    render: () => ({
        components: { Badge, PhCheck },
        template: '<Badge variant="success"><PhCheck />Sent</Badge>',
    }),
};

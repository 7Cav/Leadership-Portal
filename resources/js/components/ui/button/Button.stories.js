import { PhFloppyDisk, PhPlus, PhTrash } from '@phosphor-icons/vue';
import { Button } from '.';

const variants = ['default', 'destructive', 'outline', 'secondary', 'ghost', 'link'];
const sizes = ['xs', 'sm', 'default', 'lg'];
const iconSizes = ['icon-xs', 'icon-sm', 'icon', 'icon-lg'];

export default {
    title: 'UI/Button',
    component: Button,
    argTypes: {
        variant: { control: 'select', options: variants },
        size: { control: 'select', options: [...sizes, ...iconSizes] },
        disabled: { control: 'boolean' },
    },
    args: { variant: 'default', size: 'default', disabled: false },
};

export const Playground = {
    render: (args) => ({
        components: { Button },
        setup: () => ({ args }),
        template: '<Button v-bind="args">Send report</Button>',
    }),
};

export const Variants = {
    render: () => ({
        components: { Button },
        setup: () => ({ variants }),
        template: `
            <div class="flex flex-wrap items-center gap-2">
                <Button v-for="variant in variants" :key="variant" :variant="variant">{{ variant }}</Button>
            </div>`,
    }),
};

export const Sizes = {
    render: () => ({
        components: { Button, PhPlus },
        setup: () => ({ sizes, iconSizes }),
        template: `
            <div class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <Button v-for="size in sizes" :key="size" :size="size">Size {{ size }}</Button>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Button v-for="size in iconSizes" :key="size" :size="size" variant="outline" :aria-label="size"><PhPlus /></Button>
                </div>
            </div>`,
    }),
};

export const WithIcon = {
    render: () => ({
        components: { Button, PhFloppyDisk, PhTrash },
        template: `
            <div class="flex flex-wrap items-center gap-2">
                <Button><PhFloppyDisk />Save draft</Button>
                <Button variant="destructive"><PhTrash />Remove</Button>
            </div>`,
    }),
};

export const Disabled = {
    render: () => ({
        components: { Button },
        setup: () => ({ variants }),
        template: `
            <div class="flex flex-wrap items-center gap-2">
                <Button v-for="variant in variants" :key="variant" :variant="variant" disabled>{{ variant }}</Button>
            </div>`,
    }),
};

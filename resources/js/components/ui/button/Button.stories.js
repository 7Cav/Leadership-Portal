import { PhFloppyDisk, PhPlus, PhTrash } from '@phosphor-icons/vue';
import { Button } from '.';

const variants = ['primary', 'secondary', 'ghost', 'danger', 'link'];
const sizes = ['xs', 'sm', 'md', 'lg'];
const iconSizes = ['icon-xs', 'icon-sm', 'icon', 'icon-lg'];

export default {
    title: 'UI/Button',
    component: Button,
    argTypes: {
        variant: { control: 'select', options: variants },
        size: { control: 'select', options: [...sizes, ...iconSizes] },
        disabled: { control: 'boolean' },
        loading: { control: 'boolean' },
        block: { control: 'boolean' },
    },
    args: { variant: 'secondary', size: 'md', disabled: false, loading: false, block: false },
};

export const Playground = {
    render: (args) => ({
        components: { Button },
        setup: () => ({ args }),
        template: '<Button v-bind="args">Send report</Button>',
    }),
};

// Gold `primary` appears once per screen, last in its row.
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
                    <Button v-for="size in iconSizes" :key="size" :size="size" :aria-label="size"><PhPlus /></Button>
                </div>
            </div>`,
    }),
};

export const WithIcon = {
    render: () => ({
        components: { Button, PhFloppyDisk, PhTrash },
        template: `
            <div class="flex flex-wrap items-center gap-2">
                <Button variant="danger"><PhTrash />Remove</Button>
                <Button variant="primary"><PhFloppyDisk />Save draft</Button>
            </div>`,
    }),
};

export const Loading = {
    render: () => ({
        components: { Button },
        template: `
            <div class="flex flex-wrap items-center gap-2">
                <Button loading>Syncing</Button>
                <Button variant="primary" loading>Sending</Button>
            </div>`,
    }),
};

// `href` renders a link with the button's look; `link` is underlined text for navigation.
export const AsLink = {
    render: () => ({
        components: { Button },
        template: `
            <div class="flex flex-wrap items-center gap-3">
                <Button href="#roster">Open the roster</Button>
                <Button href="#roster" disabled>Open the roster (disabled)</Button>
                <Button href="#runs" variant="link">See sync runs</Button>
            </div>`,
    }),
};

export const Block = {
    render: () => ({
        components: { Button },
        template: '<div class="w-80"><Button variant="primary" size="lg" block>Continue with 7Cav SSO</Button></div>',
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

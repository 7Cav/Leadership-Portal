import { PhTextB } from '@phosphor-icons/vue';
import { Toggle } from '.';

const variants = ['default', 'outline', 'segment'];
const sizes = ['sm', 'default', 'lg'];

export default {
    title: 'UI/Toggle',
    component: Toggle,
};

export const Variants = {
    render: () => ({
        components: { Toggle, PhTextB },
        setup: () => ({ variants }),
        template: `
            <div class="grid gap-3">
                <div v-for="variant in variants" :key="variant" class="flex items-center gap-2">
                    <Toggle :variant="variant" aria-label="Bold, off"><PhTextB /></Toggle>
                    <Toggle :variant="variant" :default-value="true" aria-label="Bold, on"><PhTextB /></Toggle>
                    <span class="text-caption text-muted-foreground">{{ variant }}</span>
                </div>
            </div>`,
    }),
};

export const Sizes = {
    render: () => ({
        components: { Toggle, PhTextB },
        setup: () => ({ sizes }),
        template: `
            <div class="flex items-center gap-2">
                <Toggle v-for="size in sizes" :key="size" :size="size" variant="outline" :aria-label="size"><PhTextB /></Toggle>
            </div>`,
    }),
};

export const Disabled = {
    render: () => ({
        components: { Toggle, PhTextB },
        template: '<Toggle variant="outline" disabled aria-label="Bold"><PhTextB /></Toggle>',
    }),
};

import { Progress } from '.';

export default {
    title: 'UI/Progress',
    component: Progress,
    argTypes: { modelValue: { control: { type: 'range', min: 0, max: 100 } } },
    args: { modelValue: 60 },
};

export const Playground = {
    render: (args) => ({
        components: { Progress },
        setup: () => ({ args }),
        template: '<div class="max-w-sm"><Progress v-bind="args" /></div>',
    }),
};

export const Values = {
    render: () => ({
        components: { Progress },
        template: `
            <div class="grid max-w-sm gap-3">
                <Progress :model-value="0" />
                <Progress :model-value="35" />
                <Progress :model-value="100" />
            </div>`,
    }),
};

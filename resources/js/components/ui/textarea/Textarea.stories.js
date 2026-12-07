import { Textarea } from '.';

export default {
    title: 'UI/Textarea',
    component: Textarea,
};

export const States = {
    render: () => ({
        components: { Textarea },
        template: `
            <div class="grid max-w-md gap-3">
                <Textarea placeholder="Why is this change needed?" />
                <Textarea default-value="Moved to 2nd Squad after the platoon reshuffle." />
                <Textarea default-value="Too short" aria-invalid="true" />
                <Textarea placeholder="Disabled" disabled />
            </div>`,
    }),
};

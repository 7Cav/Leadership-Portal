import { Label } from '.';
import { Checkbox } from '../checkbox';

export default {
    title: 'UI/Label',
    component: Label,
};

export const Default = {
    render: () => ({
        components: { Label },
        template: '<Label>Reason</Label>',
    }),
};

// A label beside a disabled control dims with it (`peer-disabled`).
export const WithDisabledControl = {
    render: () => ({
        components: { Label, Checkbox },
        template: `
            <div class="flex items-center gap-2">
                <Checkbox id="story-label-disabled" disabled />
                <Label for="story-label-disabled">Excused</Label>
            </div>`,
    }),
};

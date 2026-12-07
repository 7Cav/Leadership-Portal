import { Input } from '.';
import { Label } from '../label';

export default {
    title: 'UI/Input',
    component: Input,
};

export const Default = {
    render: () => ({
        components: { Input, Label },
        template: `
            <div class="grid max-w-xs gap-1.5">
                <Label for="story-input">Forum username</Label>
                <Input id="story-input" placeholder="Trooper.A" />
            </div>`,
    }),
};

export const States = {
    render: () => ({
        components: { Input },
        template: `
            <div class="grid max-w-xs gap-3">
                <Input placeholder="Empty" />
                <Input default-value="Filled in" />
                <Input default-value="Invalid value" aria-invalid="true" />
                <Input placeholder="Disabled" disabled />
            </div>`,
    }),
};

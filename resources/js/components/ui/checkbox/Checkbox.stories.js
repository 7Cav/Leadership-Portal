import { Checkbox } from '.';
import { Label } from '../label';

export default {
    title: 'UI/Checkbox',
    component: Checkbox,
};

export const States = {
    render: () => ({
        components: { Checkbox, Label },
        template: `
            <div class="grid gap-3">
                <div class="flex items-center gap-2"><Checkbox id="cb-off" /><Label for="cb-off">Unchecked</Label></div>
                <div class="flex items-center gap-2"><Checkbox id="cb-on" :default-value="true" /><Label for="cb-on">Checked</Label></div>
                <div class="flex items-center gap-2"><Checkbox id="cb-invalid" aria-invalid="true" /><Label for="cb-invalid">Invalid</Label></div>
                <div class="flex items-center gap-2"><Checkbox id="cb-disabled" disabled /><Label for="cb-disabled">Disabled</Label></div>
                <div class="flex items-center gap-2"><Checkbox id="cb-disabled-on" :default-value="true" disabled /><Label for="cb-disabled-on">Disabled, checked</Label></div>
            </div>`,
    }),
};

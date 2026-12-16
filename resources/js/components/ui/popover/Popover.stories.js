import { Popover, PopoverContent, PopoverTrigger } from '.';
import { Button } from '../button';

export default {
    title: 'UI/Popover',
    component: Popover,
    // Room below the trigger for the open panel.
    decorators: [() => ({ template: '<div class="min-h-56"><story /></div>' })],
};

export const Open = {
    render: () => ({
        components: { Popover, PopoverContent, PopoverTrigger, Button },
        template: `
            <Popover :default-open="true">
                <PopoverTrigger as-child><Button variant="secondary">Source</Button></PopoverTrigger>
                <PopoverContent class="text-compact">
                    Read from the Cav roster. Last synced 12 minutes ago.
                </PopoverContent>
            </Popover>`,
    }),
};

import { PhInfo } from '@phosphor-icons/vue';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '.';
import { Button } from '../button';

export default {
    title: 'UI/Tooltip',
    component: Tooltip,
    decorators: [() => ({ template: '<div class="pt-12"><story /></div>' })],
};

export const Open = {
    render: () => ({
        components: { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger, Button, PhInfo },
        template: `
            <TooltipProvider>
                <Tooltip :default-open="true">
                    <TooltipTrigger as-child>
                        <Button variant="ghost" size="icon-sm" aria-label="About this number"><PhInfo /></Button>
                    </TooltipTrigger>
                    <TooltipContent>Counts only troopers in their primary section.</TooltipContent>
                </Tooltip>
            </TooltipProvider>`,
    }),
};

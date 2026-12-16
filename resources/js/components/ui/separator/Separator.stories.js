import { Separator } from '.';

export default {
    title: 'UI/Separator',
    component: Separator,
};

export const Orientations = {
    render: () => ({
        components: { Separator },
        template: `
            <div class="max-w-sm text-compact">
                <p>Roster</p>
                <Separator class="my-3" />
                <div class="flex h-5 items-center gap-3">
                    <span>Week</span>
                    <Separator orientation="vertical" />
                    <span>Month</span>
                    <Separator orientation="vertical" />
                    <span>Quarter</span>
                </div>
            </div>`,
    }),
};

import { Skeleton } from '.';

export default {
    title: 'UI/Skeleton',
    component: Skeleton,
};

export const Row = {
    render: () => ({
        components: { Skeleton },
        template: `
            <div class="flex max-w-sm items-center gap-3">
                <Skeleton class="size-9 rounded-full" />
                <div class="grid flex-1 gap-2">
                    <Skeleton class="h-4 w-3/4" />
                    <Skeleton class="h-4 w-1/2" />
                </div>
            </div>`,
    }),
};

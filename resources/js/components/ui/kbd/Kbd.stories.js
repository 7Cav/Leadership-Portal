import { Kbd } from '.';

export default {
    title: 'UI/Kbd',
    component: Kbd,
};

export const Keys = {
    render: () => ({
        components: { Kbd },
        template: `
            <div class="flex flex-wrap items-center gap-3 text-body">
                <span>Search <Kbd>⌘K</Kbd></span>
                <span>Find trooper <Kbd>/</Kbd></span>
                <span>Next and previous trooper <Kbd>J</Kbd> <Kbd>K</Kbd></span>
                <span>Shortcuts <Kbd>?</Kbd></span>
            </div>`,
    }),
};

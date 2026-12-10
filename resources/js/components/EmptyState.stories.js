import { PhMagnifyingGlass } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import EmptyState from './EmptyState.vue';
import NoValue from './NoValue.vue';

export default {
    title: 'Patterns/Empty state',
    component: EmptyState,
    args: { title: 'No units yet' },
};

export const Playground = {
    render: (args) => ({
        components: { EmptyState },
        setup: () => ({ args }),
        template: '<EmptyState v-bind="args">Import the regiment from the Cav roster: it builds the units from regiment down to section.</EmptyState>',
    }),
};

// At most one action.
export const WithAction = {
    render: () => ({
        components: { EmptyState, Button },
        setup: () => ({ PhMagnifyingGlass }),
        template: `
            <EmptyState :icon="PhMagnifyingGlass" title="No troopers match these filters">
                Clear the filters to see everyone in this unit.
                <template #action><Button variant="secondary" size="sm">Clear filters</Button></template>
            </EmptyState>`,
    }),
};

export const TitleOnly = {
    render: () => ({
        components: { EmptyState },
        template: '<EmptyState title="No placement changes in the last 7 days" />',
    }),
};

// A missing value in a table or a figure: a muted dash, read out as words.
export const MissingValue = {
    render: () => ({
        components: { NoValue },
        template: `
            <table class="text-[14px]">
                <tbody>
                    <tr><th class="pr-6 text-left font-medium">RC 30d</th><td class="tabular-nums">92%</td></tr>
                    <tr><th class="pr-6 text-left font-medium">SP 30d</th><td><NoValue label="No practices yet" /></td></tr>
                </tbody>
            </table>`,
    }),
};

import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import Notice from '@/components/Notice.vue';
import BulkBar from './BulkBar.vue';
import GridToolbar from './GridToolbar.vue';
import PageHeader from './PageHeader.vue';
import Pagination from './Pagination.vue';
import RecordFlyout from './RecordFlyout.vue';
import RowMenu from './RowMenu.vue';
import SavedViews from './SavedViews.vue';

// The shared page patterns of Story 10.4. Each renders in light and dark through stories.spec.js.
export default { title: 'Patterns/Page' };

const VIEWS = [
    { key: 'all', label: 'All', count: 1284 },
    { key: 'at-risk', label: 'At risk', count: 12, tone: 'bad' },
    { key: 'on-loa', label: 'On LOA', count: 41, tone: 'warn' },
];
const FILTERS = [
    { key: 'unit', label: 'Unit', options: [{ value: 'a', label: 'A Troop' }, { value: 'b', label: 'B Troop' }] },
    { key: 'status', label: 'Status', options: [{ value: 'active', label: 'Active' }, { value: 'loa', label: 'On LOA' }] },
];
const COLUMNS = ['Name', 'Rank', 'Unit', 'Billet', 'RC %', 'SP %', 'Joined'].map((label) => ({ key: label.toLowerCase(), label }));

export const Header = {
    render: () => ({
        components: { PageHeader, Button, Notice, SavedViews },
        setup: () => ({ crumbs: [{ label: '1-7', href: '#' }, { label: 'A Troop', href: '#' }, { label: 'Roster' }], views: VIEWS, view: ref('all') }),
        template: `
            <PageHeader title="Roster" :crumbs="crumbs">
                <template #meta>A Troop, 1st Squadron. Week ending 10OCT26.</template>
                <template #actions><Button variant="secondary">Export</Button><Button>Send report</Button></template>
                <template #notice><Notice tone="warning" title="LOA stale">The LOA thread was last read 3 days ago.</Notice></template>
                <template #tabs><SavedViews v-model="view" :views="views" /></template>
            </PageHeader>`,
    }),
};

export const Toolbar = {
    render: () => ({
        components: { GridToolbar },
        setup: () => ({ filters: FILTERS, columns: COLUMNS, search: ref(''), values: ref({ unit: 'a' }) }),
        template: `<GridToolbar v-model:search="search" v-model:values="values" :filters="filters" :columns="columns" columns-key="story" placeholder="Search troopers" />`,
    }),
};

export const ToolbarEmpty = {
    name: 'Toolbar, nothing set',
    render: () => ({
        components: { GridToolbar },
        setup: () => ({ filters: FILTERS }),
        template: `<GridToolbar :filters="filters" placeholder="Search troopers" />`,
    }),
};

export const SelectionAndPaging = {
    render: () => ({
        components: { BulkBar, Pagination, Button, RowMenu, DropdownMenuItem },
        setup: () => ({ page: ref(1), perPage: ref(25) }),
        template: `
            <div class="space-y-4">
                <BulkBar :count="3"><Button variant="secondary" size="sm">Excuse</Button><Button variant="secondary" size="sm">Move</Button></BulkBar>
                <div class="flex items-center justify-between rounded-md border border-border px-3 py-2 text-body">
                    SGT Vasquez.R
                    <RowMenu label="Actions for SGT Vasquez.R"><DropdownMenuItem>Open</DropdownMenuItem><DropdownMenuItem>Excuse</DropdownMenuItem></RowMenu>
                </div>
                <Pagination v-model:page="page" v-model:per-page="perPage" :total="1284" />
            </div>`,
    }),
};

export const Flyout = {
    render: () => ({
        components: { RecordFlyout, Button },
        setup: () => ({
            open: ref(true),
            fields: [
                { label: 'Leader', value: 'SSG Hale.M' },
                { label: 'Strength', value: '14' },
                { label: 'Practice slot', value: 'Wed 2000Z' },
            ],
        }),
        template: `
            <div>
                <Button @click="open = true">Open platoon</Button>
                <RecordFlyout v-model:open="open" kind="Platoon" path="1-7 / A" title="1st Platoon" :fields="fields">
                    <template #footer><Button variant="secondary" @click="open = false">Close</Button><Button>Edit</Button></template>
                </RecordFlyout>
            </div>`,
    }),
};

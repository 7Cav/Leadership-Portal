<script setup>
import { computed } from 'vue';
import {
    PhArrowsDownUp,
    PhBell,
    PhCaretDown,
    PhCaretLeft,
    PhCaretRight,
    PhClipboardText,
    PhColumns,
    PhDotsThree,
    PhDownloadSimple,
    PhEye,
    PhFileCode,
    PhFileText,
    PhFootprints,
    PhGameController,
    PhHouse,
    PhKey,
    PhListMagnifyingGlass,
    PhLockSimple,
    PhMagnifyingGlass,
    PhMoon,
    PhPlus,
    PhQuestion,
    PhSidebarSimple,
    PhSignOut,
    PhTreeStructure,
    PhUsersThree,
    PhWarningOctagon,
    PhX,
} from '@phosphor-icons/vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { floating, input, kbd, panel, SCOPE, table } from '../foundation/foundation.js';
import { audit, billetsPending, GRANT_STATUS, grants, me, orgTree, selectedUnit, viewedAs } from './data.js';

// Epic 1, variant 4 "Enterprise console": what a top-10 company's staff already know from Microsoft 365 admin,
// Salesforce, ServiceNow, Stripe and Workday, executed without surprises. A global header (search, help,
// notifications, account), a grouped left nav that collapses, breadcrumbs, a page header with its actions, saved
// views over a data grid (toolbar, filters, columns, sorting, bulk select, pagination) and a record flyout. Sign-in is
// an identity-provider card (Okta, Entra) with a support reference on failure. View-as is the standard impersonation
// bar above everything.
const props = defineProps({
    screen: {
        type: String,
        required: true,
        validator: (value) => ['signin', 'signin-error', 'shell', 'shell-viewas', 'org', 'grants', 'audit'].includes(value),
    },
});

const signIn = computed(() => props.screen.startsWith('signin'));
const viewing = computed(() => props.screen === 'shell-viewas');
const page = computed(() => (['org', 'grants', 'audit'].includes(props.screen) ? props.screen : 'home'));

const navGroups = computed(() => [
    { label: null, items: [{ label: 'Home', icon: PhHouse, id: 'home' }] },
    {
        label: 'Operations',
        items: [
            { label: 'Roll call', icon: PhClipboardText },
            { label: 'Reports', icon: PhFileText },
            { label: 'Roster', icon: PhUsersThree },
        ],
    },
    ...(viewing.value
        ? []
        : [
              {
                  label: 'Administration',
                  items: [
                      { label: 'Org structure', icon: PhTreeStructure, id: 'org', count: billetsPending },
                      { label: 'Staff grants', icon: PhKey, id: 'grants' },
                      { label: 'Audit log', icon: PhListMagnifyingGlass, id: 'audit' },
                      { label: 'Templates', icon: PhFileCode },
                      { label: 'Games and servers', icon: PhGameController },
                      { label: 'Activity log', icon: PhFootprints },
                  ],
              },
          ]),
]);

const crumbs = { home: ['Home'], org: ['Administration', 'Org structure'], grants: ['Administration', 'Staff grants'], audit: ['Administration', 'Audit log'] };
const titles = { home: 'Week 49', org: 'Org structure', grants: 'Staff grants', audit: 'Audit log' };
const descriptions = {
    home: 'Sat 5 to Fri 11 Dec · report due Fri 23:59Z',
    org: 'Units, leaders and games for the regiment. Synced from the Cav roster at 09:12Z.',
    grants: 'Access the Cav roster cannot imply: acting billets, staff, cover during an LOA.',
    audit: 'Every change made in the portal, newest first.',
};

const views = {
    grants: [
        { label: 'All grants', count: grants.length, on: true },
        { label: 'Ends soon', count: 1 },
        { label: 'Expired', count: 1 },
    ],
    audit: [
        { label: 'All activity', on: true },
        { label: 'Attendance' },
        { label: 'Access and grants' },
        { label: 'Org changes' },
    ],
    org: [
        { label: 'All units', count: 8, on: true },
        { label: 'Vacant leader', count: 1 },
        { label: 'Billets to review', count: billetsPending },
    ],
};
</script>

<template>
    <div :class="[SCOPE, 'min-h-screen bg-background text-[14px] text-foreground']">
        <!-- Sign in: an identity-provider card. -->
        <main v-if="signIn" class="flex min-h-screen flex-col items-center justify-center bg-muted px-6 py-16">
            <div :class="[panel, 'w-full max-w-[400px] px-10 pt-10 pb-8 shadow-[0_1px_2px_hsl(75_20%_10%/0.06),0_12px_32px_-12px_hsl(75_20%_10%/0.18)]']">
                <img src="/assets/cav-shield.png" alt="7th Cavalry" class="h-12 w-auto" />
                <h1 class="mt-6 text-[20px] leading-7 font-semibold">Sign in to Leadership Portal</h1>
                <p class="mt-1 text-muted-foreground">7th Cavalry Gaming Regiment</p>

                <div v-if="screen === 'signin-error'" class="mt-6 rounded-md border border-destructive/40 bg-destructive/6 p-3" role="alert">
                    <p class="flex items-center gap-2 font-semibold"><PhWarningOctagon class="size-4 text-destructive" weight="fill" aria-hidden="true" />We couldn’t sign you in</p>
                    <p class="mt-1 text-foreground/80">7cav.us didn’t confirm your account. Try again, or contact S6 with this reference.</p>
                    <p class="mt-2 font-mono text-[12px] text-muted-foreground">Reference 7C-AUTH-401 · 07 Dec 18:22Z</p>
                </div>

                <FButton variant="primary" size="lg" block href="#" class="mt-6">Continue with 7Cav SSO</FButton>
                <p class="mt-4 flex items-start gap-2 text-[12px] text-muted-foreground">
                    <PhLockSimple class="mt-px size-3.5 shrink-0" aria-hidden="true" />
                    Single sign-on through your 7cav.us forum account. Access is limited to leadership billets and staff grants.
                </p>
            </div>
            <nav class="mt-6 flex gap-5 text-[12px] text-muted-foreground" aria-label="Footer">
                <a href="#" class="hover:text-foreground hover:underline">Help</a>
                <a href="#" class="hover:text-foreground hover:underline">System status</a>
                <a href="#" class="hover:text-foreground hover:underline">Privacy</a>
            </nav>
        </main>

        <div v-else class="flex min-h-screen flex-col">
            <!-- Impersonation bar: above everything, the standard place. -->
            <div v-if="viewing" class="flex h-9 items-center justify-center gap-3 bg-primary px-4 text-primary-foreground" role="status">
                <PhEye class="size-4" aria-hidden="true" />
                <p>You are viewing as <strong class="font-semibold">{{ viewedAs.rank }} {{ viewedAs.name }}</strong> ({{ viewedAs.billet }}). Changes are disabled.</p>
                <button type="button" class="ml-2 h-6 rounded border border-primary-foreground/40 px-2 font-semibold hover:bg-primary-foreground/10">Exit view</button>
            </div>

            <!-- Global header -->
            <header class="flex h-12 shrink-0 items-center gap-4 border-b border-border bg-card px-4">
                <div class="flex w-[224px] items-center gap-2.5">
                    <img src="/assets/cav-shield.png" alt="" class="size-6 object-contain" />
                    <span class="font-semibold">Leadership Portal</span>
                </div>
                <label class="mx-auto flex h-8 w-full max-w-[520px] items-center gap-2 rounded-md border border-input bg-background px-2.5 text-muted-foreground">
                    <PhMagnifyingGlass class="size-4" aria-hidden="true" />
                    <span class="sr-only">Search</span>
                    <input class="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground" placeholder="Search troopers, units and reports" />
                    <kbd :class="kbd">⌘K</kbd>
                </label>
                <div class="flex items-center gap-1">
                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Help"><PhQuestion class="size-[18px]" aria-hidden="true" /></button>
                    <button type="button" class="relative grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Notifications, 3 unread">
                        <PhBell class="size-[18px]" aria-hidden="true" />
                        <span class="absolute top-1 right-1 grid h-4 min-w-4 place-items-center rounded-full bg-destructive px-1 text-[10px] font-semibold text-white">3</span>
                    </button>
                    <div class="relative ml-2">
                        <button type="button" class="flex h-9 items-center gap-2.5 rounded-md pr-1.5 pl-1 hover:bg-muted" :aria-expanded="screen === 'shell'">
                            <span class="grid size-7 place-items-center rounded-full bg-[hsl(75_14%_22%)] text-[12px] font-semibold text-white">{{ viewing ? 'JM' : me.initials }}</span>
                            <span class="text-left leading-tight">
                                <span class="block font-medium">{{ viewing ? `${viewedAs.rank} ${viewedAs.name}` : `${me.rank} ${me.name}` }}</span>
                                <span class="block text-[12px] text-muted-foreground">{{ viewing ? viewedAs.scope : me.scope }}</span>
                            </span>
                            <PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                        </button>
                        <!-- Account menu, open on the Home story. -->
                        <div v-if="screen === 'shell'" :class="[floating, 'absolute top-full right-0 z-20 mt-1.5 w-[300px]']" role="menu" aria-label="Account">
                            <div class="flex gap-3 border-b border-border p-4">
                                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-[hsl(75_14%_22%)] font-semibold text-white">{{ me.initials }}</span>
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ me.rank }} {{ me.name }}</p>
                                    <p class="text-[12px] text-muted-foreground">{{ me.billet }}</p>
                                    <p class="mt-1 text-[12px] text-muted-foreground">Signed in with 7cav.us · Admin</p>
                                </div>
                            </div>
                            <div class="border-b border-border px-4 py-3">
                                <p class="text-[12px] text-muted-foreground">Access scope</p>
                                <p class="mt-0.5 font-medium">{{ me.scope }} and all units under it</p>
                                <p class="text-[12px] text-muted-foreground">{{ me.scopeSource }}</p>
                            </div>
                            <div class="py-1">
                                <a href="#" role="menuitem" class="flex h-9 items-center gap-2.5 px-4 hover:bg-muted"><PhEye class="size-4 text-muted-foreground" aria-hidden="true" />View as another leader</a>
                                <a href="#" role="menuitem" class="flex h-9 items-center gap-2.5 px-4 hover:bg-muted"><PhMoon class="size-4 text-muted-foreground" aria-hidden="true" />Appearance: System</a>
                                <a href="#" role="menuitem" class="flex h-9 items-center gap-2.5 px-4 hover:bg-muted"><PhQuestion class="size-4 text-muted-foreground" aria-hidden="true" />Help and release notes</a>
                            </div>
                            <a href="#" role="menuitem" class="flex h-10 items-center gap-2.5 border-t border-border px-4 hover:bg-muted"><PhSignOut class="size-4 text-muted-foreground" aria-hidden="true" />Sign out</a>
                        </div>
                    </div>
                </div>
            </header>

            <div class="flex min-h-0 flex-1">
                <!-- Left nav: grouped, collapsible. -->
                <aside class="flex w-[240px] shrink-0 flex-col border-r border-sidebar-border bg-sidebar" aria-label="Main">
                    <nav class="flex-1 overflow-auto px-3 py-3">
                        <div v-for="group in navGroups" :key="group.label ?? 'top'" class="mb-4">
                            <p v-if="group.label" class="mb-1 px-2 text-[12px] font-semibold text-muted-foreground">{{ group.label }}</p>
                            <ul class="space-y-0.5">
                                <li v-for="item in group.items" :key="item.label">
                                    <a
                                        href="#"
                                        class="relative flex h-8 items-center gap-2.5 rounded-md px-2 hover:bg-muted"
                                        :class="item.id === page ? 'bg-muted font-semibold before:absolute before:top-1.5 before:bottom-1.5 before:-left-3 before:w-1 before:rounded-r before:bg-primary' : ''"
                                        :aria-current="item.id === page ? 'page' : undefined"
                                    >
                                        <component :is="item.icon" class="size-4 text-muted-foreground" aria-hidden="true" />
                                        {{ item.label }}
                                        <span v-if="item.count" class="ml-auto rounded-full bg-warning/15 px-1.5 text-[12px] text-warning tabular-nums">{{ item.count }}</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </nav>
                    <button type="button" class="flex h-10 items-center gap-2.5 border-t border-sidebar-border px-5 text-muted-foreground hover:text-foreground">
                        <PhSidebarSimple class="size-4" aria-hidden="true" />
                        Collapse
                    </button>
                </aside>

                <main class="relative min-w-0 flex-1 px-8 py-6">
                    <nav class="mb-2 flex items-center gap-1.5 text-[12px] text-muted-foreground" aria-label="Breadcrumb">
                        <template v-for="(crumb, index) in crumbs[page]" :key="crumb">
                            <PhCaretRight v-if="index > 0" class="size-3" aria-hidden="true" />
                            <a v-if="index < crumbs[page].length - 1" href="#" class="hover:text-foreground hover:underline">{{ crumb }}</a>
                            <span v-else aria-current="page">{{ crumb }}</span>
                        </template>
                    </nav>
                    <div class="mb-5 flex flex-wrap items-start justify-between gap-4" :class="page === 'org' ? 'mr-[372px]' : ''">
                        <div>
                            <h1 class="text-[24px] leading-8 font-semibold">{{ titles[page] }}</h1>
                            <p class="mt-1 text-muted-foreground">{{ descriptions[page] }}</p>
                        </div>
                        <div class="flex gap-2">
                            <FButton v-if="page === 'grants' || page === 'audit'"><PhDownloadSimple class="size-4" aria-hidden="true" />Export</FButton>
                            <FButton v-if="page === 'org'">Sync from Cav roster</FButton>
                            <FButton v-if="page === 'grants'" variant="primary"><PhPlus class="size-4" weight="bold" aria-hidden="true" />New grant</FButton>
                            <FButton v-if="page === 'org'" variant="primary"><PhPlus class="size-4" weight="bold" aria-hidden="true" />New unit</FButton>
                        </div>
                    </div>

                    <div v-if="page === 'home'" class="grid h-80 place-items-center rounded-md border border-dashed border-border text-muted-foreground">Home content: designed in Epic 5 (dashboard)</div>

                    <template v-else>
                        <div :class="page === 'org' ? 'mr-[372px]' : ''">
                            <!-- Saved views -->
                            <nav class="mb-4 flex gap-6 border-b border-border" aria-label="Views">
                                <a
                                    v-for="view in views[page]"
                                    :key="view.label"
                                    href="#"
                                    class="-mb-px flex h-9 items-center gap-1.5 border-b-2"
                                    :class="view.on ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'"
                                    :aria-current="view.on ? 'page' : undefined"
                                >
                                    {{ view.label }}
                                    <span v-if="view.count !== undefined" class="rounded-full bg-muted px-1.5 text-[12px] font-normal text-muted-foreground tabular-nums">{{ view.count }}</span>
                                </a>
                            </nav>

                            <FNotice v-if="page === 'org'" tone="warning" :title="`${billetsPending} billets need review`" class="mb-4">
                                The Cav renamed one billet and added one no unit holds.
                                <template #action><FButton size="sm">Review billets</FButton></template>
                            </FNotice>

                            <!-- Grid toolbar -->
                            <div :class="[panel, 'overflow-hidden']">
                                <div class="flex flex-wrap items-center gap-2 border-b border-border px-3 py-2">
                                    <label class="flex h-8 w-[240px] items-center gap-2 rounded-md border border-input bg-card px-2.5 text-muted-foreground">
                                        <PhMagnifyingGlass class="size-4" aria-hidden="true" />
                                        <span class="sr-only">Filter rows</span>
                                        <input class="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground" :placeholder="page === 'audit' ? 'Search activity' : page === 'org' ? 'Search units' : 'Search people'" />
                                    </label>
                                    <button
                                        v-for="filter in page === 'audit' ? ['Last 7 days', 'Actor', 'Action', 'Unit'] : page === 'org' ? ['Kind', 'Game'] : ['Unit', 'Status']"
                                        :key="filter"
                                        type="button"
                                        class="flex h-8 items-center gap-1.5 rounded-md border border-dashed border-input px-2.5 text-muted-foreground hover:border-solid hover:text-foreground"
                                        :class="filter === 'Last 7 days' ? 'border-solid bg-muted text-foreground' : ''"
                                    >
                                        <PhPlus v-if="filter !== 'Last 7 days'" class="size-3.5" aria-hidden="true" />{{ filter }}
                                        <PhCaretDown v-if="filter === 'Last 7 days'" class="size-3.5" aria-hidden="true" />
                                    </button>
                                    <div class="ml-auto flex gap-1">
                                        <FButton size="sm" variant="ghost"><PhColumns class="size-4" aria-hidden="true" />Columns</FButton>
                                        <FButton size="sm" variant="ghost"><PhArrowsDownUp class="size-4" aria-hidden="true" />Density</FButton>
                                    </div>
                                </div>

                                <!-- Bulk bar (grants) -->
                                <div v-if="page === 'grants'" class="flex h-10 items-center gap-3 border-b border-border bg-primary/8 px-4" role="status">
                                    <span class="font-semibold">1 selected</span>
                                    <FButton size="sm">Extend</FButton>
                                    <FButton size="sm" variant="danger">Revoke</FButton>
                                </div>

                                <table :class="table.table">
                                    <thead>
                                        <tr :class="table.headRow">
                                            <th v-if="page === 'grants'" scope="col" :class="[table.th, 'w-10']"><input type="checkbox" aria-label="Select all" class="accent-[var(--primary)]" /></th>
                                            <th
                                                v-for="column in page === 'grants' ? ['Person', 'Unit', 'Reason', 'Ends', 'Status'] : page === 'org' ? ['Unit', 'Leader', 'Game', 'Troopers'] : ['Time (Zulu)', 'Actor', 'Event', 'Unit']"
                                                :key="column"
                                                scope="col"
                                                :class="[table.th, column === 'Troopers' ? 'text-right' : '']"
                                                :aria-sort="column === 'Ends' || column === 'Time (Zulu)' ? (column === 'Ends' ? 'ascending' : 'descending') : undefined"
                                            >
                                                <span class="inline-flex items-center gap-1">
                                                    {{ column }}
                                                    <PhArrowsDownUp v-if="column === 'Ends' || column === 'Time (Zulu)'" class="size-3 text-foreground" aria-hidden="true" />
                                                </span>
                                            </th>
                                            <th scope="col" :class="[table.th, 'w-12']"><span class="sr-only">Row actions</span></th>
                                        </tr>
                                    </thead>
                                    <tbody v-if="page === 'grants'">
                                        <tr v-for="grant in grants" :key="grant.id" :class="[table.row, grant.id === 1 ? 'bg-primary/6' : '']">
                                            <td :class="table.td"><input type="checkbox" :checked="grant.id === 1" :aria-label="`Select ${grant.person}`" class="accent-[var(--primary)]" /></td>
                                            <td :class="table.td"><a href="#" class="font-semibold hover:underline">{{ grant.person }}</a></td>
                                            <td :class="table.td">{{ grant.unit }}</td>
                                            <td :class="[table.td, 'text-muted-foreground']">{{ grant.reason }}</td>
                                            <td :class="[table.td, 'whitespace-nowrap tabular-nums']">{{ grant.ends }}</td>
                                            <td :class="table.td"><FBadge :tone="GRANT_STATUS[grant.status].tone">{{ GRANT_STATUS[grant.status].label }}</FBadge></td>
                                            <td :class="[table.td, 'text-right']"><button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" :aria-label="`Actions for ${grant.person}`"><PhDotsThree class="size-5" weight="bold" aria-hidden="true" /></button></td>
                                        </tr>
                                    </tbody>
                                    <tbody v-else-if="page === 'org'">
                                        <tr v-for="unit in orgTree" :key="unit.id" :class="[table.row, unit.selected ? 'bg-muted' : '']" :aria-selected="unit.selected || undefined">
                                            <td :class="table.td">
                                                <span class="flex items-center gap-1.5" :style="{ paddingLeft: `${unit.depth * 18}px` }">
                                                    <component :is="unit.open ? PhCaretDown : PhCaretRight" class="size-3.5 text-muted-foreground" aria-hidden="true" />
                                                    <span class="font-semibold">{{ unit.label }}</span>
                                                </span>
                                            </td>
                                            <td :class="table.td"><FBadge v-if="unit.vacant" tone="warn">Vacant</FBadge><template v-else>{{ unit.leader }}</template></td>
                                            <td :class="[table.td, 'text-muted-foreground']">{{ unit.game ?? '—' }}</td>
                                            <td :class="[table.td, 'text-right tabular-nums']">{{ unit.troopers.toLocaleString('en-US') }}</td>
                                            <td :class="[table.td, 'text-right']"><button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" :aria-label="`Actions for ${unit.label}`"><PhDotsThree class="size-5" weight="bold" aria-hidden="true" /></button></td>
                                        </tr>
                                    </tbody>
                                    <tbody v-else>
                                        <tr v-for="entry in audit" :key="entry.id" :class="table.row">
                                            <td :class="[table.td, 'whitespace-nowrap font-mono text-[13px] text-muted-foreground']">{{ entry.day.includes('Mon') ? '07 Dec' : '06 Dec' }} {{ entry.time }}</td>
                                            <td :class="[table.td, 'whitespace-nowrap font-semibold']">{{ entry.who }}</td>
                                            <td :class="table.td">
                                                <span class="block">{{ entry.sentence }} {{ entry.target }}</span>
                                                <span class="font-mono text-[12px] text-muted-foreground">{{ entry.action }}</span>
                                            </td>
                                            <td :class="[table.td, 'text-muted-foreground']">{{ entry.unit }}</td>
                                            <td :class="[table.td, 'text-right']"><button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" :aria-label="`Open entry ${entry.id}`"><PhCaretRight class="size-4" aria-hidden="true" /></button></td>
                                        </tr>
                                    </tbody>
                                </table>

                                <!-- Pagination -->
                                <div class="flex items-center justify-between border-t border-border px-4 py-2 text-[12px] text-muted-foreground">
                                    <span class="tabular-nums">{{ page === 'audit' ? '1–6 of 1,284' : page === 'org' ? '1–8 of 64' : '1–5 of 5' }}</span>
                                    <div class="flex items-center gap-3">
                                        <span>Rows per page <strong class="font-medium text-foreground">25</strong></span>
                                        <div class="flex gap-1">
                                            <button type="button" class="grid size-7 place-items-center rounded border border-border opacity-50" disabled aria-label="Previous page"><PhCaretLeft class="size-3.5" aria-hidden="true" /></button>
                                            <button type="button" class="grid size-7 place-items-center rounded border border-border hover:bg-muted" :disabled="page === 'grants'" aria-label="Next page"><PhCaretRight class="size-3.5" aria-hidden="true" /></button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Record flyout (org structure) -->
                        <aside v-if="page === 'org'" class="absolute top-0 right-0 bottom-0 w-[352px] border-l border-border bg-card" aria-label="Unit details">
                            <div class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                                <div>
                                    <p class="text-[12px] text-muted-foreground">{{ selectedUnit.kind }} · {{ selectedUnit.path }}</p>
                                    <h2 class="mt-0.5 text-[18px] font-semibold">{{ selectedUnit.label }}</h2>
                                </div>
                                <button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" aria-label="Close details"><PhX class="size-4" aria-hidden="true" /></button>
                            </div>
                            <nav class="flex gap-5 border-b border-border px-5" aria-label="Record">
                                <a v-for="(tab, index) in ['Details', 'Grants', 'History']" :key="tab" href="#" class="-mb-px flex h-10 items-center border-b-2" :class="index === 0 ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground'">{{ tab }}</a>
                            </nav>
                            <dl class="space-y-4 px-5 py-5">
                                <div><dt class="text-[12px] text-muted-foreground">Leader</dt><dd>{{ selectedUnit.leader }}, {{ selectedUnit.leaderBillet }}</dd></div>
                                <div><dt class="text-[12px] text-muted-foreground">Game</dt><dd>{{ selectedUnit.game }}</dd></div>
                                <div><dt class="text-[12px] text-muted-foreground">Section practice</dt><dd>{{ selectedUnit.practice }}</dd></div>
                                <div><dt class="text-[12px] text-muted-foreground">Troopers</dt><dd class="tabular-nums">{{ selectedUnit.troopers }}</dd></div>
                                <div><dt class="text-[12px] text-muted-foreground">Roll call template</dt><dd><a href="#" class="underline underline-offset-2">{{ selectedUnit.template }}</a></dd></div>
                                <div><dt class="text-[12px] text-muted-foreground">Units under it</dt><dd>{{ selectedUnit.children.join(', ') }}</dd></div>
                            </dl>
                            <div class="absolute right-0 bottom-0 left-0 flex justify-end gap-2 border-t border-border bg-card px-5 py-3">
                                <FButton variant="danger">Delete</FButton>
                                <FButton>Edit unit</FButton>
                            </div>
                        </aside>
                    </template>
                </main>
            </div>
        </div>
    </div>
</template>

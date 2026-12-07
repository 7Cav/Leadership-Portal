<script setup>
import { computed } from 'vue';
import {
    PhArrowLeft,
    PhCaretRight,
    PhCircle,
    PhClipboardText,
    PhEye,
    PhFileText,
    PhGear,
    PhHouse,
    PhKey,
    PhListMagnifyingGlass,
    PhMagnifyingGlass,
    PhTreeStructure,
    PhUsersThree,
    PhX,
} from '@phosphor-icons/vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import FPageHeader from '../foundation/FPageHeader.vue';
import { floating, kbd, panel, SCOPE, table } from '../foundation/foundation.js';
import { audit, billetsPending, GRANT_STATUS, grants, me, myUnits, orgTree, viewedAs } from './data.js';

// Epic 1, variant 3 "Unit workspace": you navigate by unit, not by feature. The sidebar is your command (company,
// platoons, squads); each unit opens on its week with Roll call, Report and Roster as its tabs. Everything else is
// one keystroke away in the command palette (⌘K): find a trooper, view as, jump to a unit. Admin is a separate
// console that swaps the sidebar. Sign-in shows the live state of the services it depends on (Story 1.7).
const props = defineProps({
    screen: {
        type: String,
        required: true,
        validator: (value) => ['signin', 'signin-error', 'shell', 'shell-viewas', 'org', 'grants', 'audit'].includes(value),
    },
});

const signIn = computed(() => props.screen.startsWith('signin'));
const admin = computed(() => ['org', 'grants', 'audit'].includes(props.screen));
const viewing = computed(() => props.screen === 'shell-viewas');
const units = computed(() => (viewing.value ? [{ id: 'a12', label: '2nd Squad', depth: 0 }] : myUnits));

const services = computed(() => [
    { label: '7cav.us forum sign-in', ok: true, note: 'Online' },
    { label: 'Cav roster', ok: props.screen !== 'signin-error', note: props.screen === 'signin-error' ? 'Not answering since 16:40Z' : 'Synced 17:02Z' },
    { label: 'Game servers', ok: true, note: 'Last capture Sun 20:00Z' },
]);

const adminNav = [
    { label: 'Org structure', icon: PhTreeStructure, screen: 'org', count: billetsPending },
    { label: 'Staff grants', icon: PhKey, screen: 'grants' },
    { label: 'Audit log', icon: PhListMagnifyingGlass, screen: 'audit' },
    { label: 'Templates' },
    { label: 'Games and servers' },
    { label: 'Activity log' },
];

// Miller columns for the org tree: regiment › battalion › company › platoon.
const columns = [
    { title: '1st Battalion', items: [{ label: 'Alpha Company', meta: 'CPT R. Hale', selected: true }, { label: 'Bravo Company', meta: 'CPT M. Okoye' }, { label: 'Battalion HQ', meta: '6 troopers' }] },
    { title: 'Alpha Company', items: [{ label: '1st Platoon', meta: '1LT S. Varga', selected: true }, { label: '2nd Platoon', meta: 'Vacant', warn: true }, { label: 'Company HQ', meta: '5 troopers' }] },
    { title: '1st Platoon', items: [{ label: '1st Squad', meta: 'SSG B. Ruiz' }, { label: '2nd Squad', meta: 'SGT J. Miller' }, { label: 'Platoon HQ', meta: '3 troopers' }] },
];
</script>

<template>
    <div :class="[SCOPE, 'min-h-screen bg-background text-[14px] text-foreground']">
        <!-- Sign in: one card, with the services it depends on. -->
        <main v-if="signIn" class="grid min-h-screen place-items-center px-6 py-16">
            <div class="w-full max-w-[400px]">
                <div :class="panel">
                    <div class="flex items-center gap-3 border-b border-border px-6 py-5">
                        <img src="/assets/cav-shield.png" alt="" class="size-10 object-contain" />
                        <div>
                            <p class="font-semibold">7Cav Leadership Portal</p>
                            <p class="text-[12px] text-muted-foreground">7th Cavalry Gaming Regiment</p>
                        </div>
                    </div>
                    <div class="px-6 py-6">
                        <h1 class="text-[20px] font-semibold">Sign in</h1>
                        <p class="mt-1 text-muted-foreground">With your 7cav.us forum account.</p>
                        <FNotice v-if="screen === 'signin-error'" tone="warning" title="The Cav roster is not answering" class="mt-5">
                            You can still sign in. Your rank and billet stay empty until it is back.
                        </FNotice>
                        <FButton variant="primary" size="lg" block href="#" class="mt-5">
                            <img src="/assets/cav-shield.png" alt="" class="size-5" />
                            Continue with 7Cav
                        </FButton>
                    </div>
                    <ul class="border-t border-border bg-muted/60 px-6 py-3" aria-label="Service status">
                        <li v-for="service in services" :key="service.label" class="flex items-center gap-2 py-1 text-[12px]">
                            <PhCircle class="size-2" :class="service.ok ? 'text-success' : 'text-warning'" weight="fill" aria-hidden="true" />
                            <span class="flex-1">{{ service.label }}</span>
                            <span class="text-muted-foreground tabular-nums">{{ service.note }}</span>
                        </li>
                    </ul>
                </div>
                <p class="mt-4 text-center text-[12px] text-muted-foreground">
                    Trouble signing in? Ask S6 in <a href="#" class="underline underline-offset-2">#tech-support</a>.
                </p>
            </div>
        </main>

        <!-- The app. View-as frames the whole window in gold: a mode, not a message. -->
        <div v-else class="grid min-h-screen grid-cols-[248px_1fr]">
            <div v-if="viewing" class="pointer-events-none fixed inset-0 z-30 shadow-[inset_0_0_0_3px_var(--primary)]" aria-hidden="true" />
            <aside class="flex flex-col border-r border-sidebar-border bg-sidebar px-3 py-4" :aria-label="admin ? 'Admin' : 'Your command'">
                <div class="mb-4 flex items-center gap-2 px-2">
                    <img src="/assets/cav-shield.png" alt="" class="size-6 object-contain" />
                    <span class="font-semibold">{{ admin ? 'Admin console' : 'Leadership Portal' }}</span>
                </div>

                <button type="button" class="mb-4 flex h-8 items-center gap-2 rounded-md border border-input bg-card px-2.5 text-muted-foreground hover:border-ring">
                    <PhMagnifyingGlass class="size-4" aria-hidden="true" />
                    <span class="flex-1 text-left">Search or jump to</span>
                    <kbd :class="kbd">⌘K</kbd>
                </button>

                <template v-if="!admin">
                    <a href="#" class="relative mb-3 flex h-8 items-center gap-2.5 rounded-md bg-muted px-2 font-semibold before:absolute before:top-1.5 before:bottom-1.5 before:-left-3 before:w-1 before:rounded-r before:bg-primary" aria-current="page">
                        <PhHouse class="size-4 text-muted-foreground" aria-hidden="true" />
                        This week
                    </a>
                    <p class="mb-1 px-2 text-[12px] font-semibold text-muted-foreground">{{ viewing ? 'Their command' : 'Your command' }}</p>
                    <ul>
                        <li v-for="unit in units" :key="unit.id">
                            <a href="#" class="flex h-8 items-center gap-2 rounded-md pr-2 hover:bg-muted" :style="{ paddingLeft: `${8 + unit.depth * 14}px` }">
                                <span class="size-1.5 shrink-0 rounded-full" :class="unit.id === 'a12' ? 'bg-warning' : 'bg-success'" :aria-label="unit.id === 'a12' ? 'Needs you' : 'On track'" />
                                <span class="truncate" :class="unit.depth === 0 ? 'font-semibold' : ''">{{ unit.label }}</span>
                            </a>
                        </li>
                    </ul>
                </template>

                <template v-else>
                    <a href="#" class="mb-3 flex h-8 items-center gap-2 rounded-md px-2 text-muted-foreground hover:bg-muted hover:text-foreground">
                        <PhArrowLeft class="size-4" aria-hidden="true" />
                        Back to the portal
                    </a>
                    <ul class="space-y-0.5">
                        <li v-for="item in adminNav" :key="item.label">
                            <a
                                href="#"
                                class="relative flex h-8 items-center gap-2.5 rounded-md px-2 hover:bg-muted"
                                :class="item.screen === screen ? 'bg-muted font-semibold before:absolute before:top-1.5 before:bottom-1.5 before:-left-3 before:w-1 before:rounded-r before:bg-primary' : ''"
                                :aria-current="item.screen === screen ? 'page' : undefined"
                            >
                                <component :is="item.icon ?? PhGear" class="size-4 text-muted-foreground" aria-hidden="true" />
                                {{ item.label }}
                                <span v-if="item.count" class="ml-auto rounded-full bg-warning/15 px-1.5 text-[12px] text-warning tabular-nums">{{ item.count }}</span>
                            </a>
                        </li>
                    </ul>
                </template>

                <div class="mt-auto space-y-1 border-t border-border pt-3">
                    <a v-if="!admin && !viewing" href="#" class="flex h-8 items-center gap-2.5 rounded-md px-2 hover:bg-muted"><PhGear class="size-4 text-muted-foreground" aria-hidden="true" />Admin console</a>
                    <div v-if="viewing" class="rounded-md bg-primary/12 px-2 py-2" role="status">
                        <p class="flex items-center gap-1.5 font-semibold"><PhEye class="size-4 text-gold-ink" aria-hidden="true" />Viewing as</p>
                        <p>{{ viewedAs.rank }} {{ viewedAs.name }}, read-only</p>
                        <FButton size="sm" class="mt-2">Stop viewing</FButton>
                    </div>
                    <div v-else class="flex items-center gap-2.5 px-2 py-1">
                        <span class="grid size-7 shrink-0 place-items-center rounded-full bg-muted text-[12px] font-semibold">{{ me.initials }}</span>
                        <span class="min-w-0">
                            <span class="block truncate font-medium">{{ me.rank }} {{ me.name }}</span>
                            <span class="block truncate text-[12px] text-muted-foreground">{{ me.billet }}</span>
                        </span>
                    </div>
                </div>
            </aside>

            <main class="relative min-w-0 px-8 py-8">
                <!-- This week: the frame; Epic 5 designs the content. -->
                <template v-if="!admin">
                    <FPageHeader :crumb="viewing ? viewedAs.scope : me.scope" title="This week">
                        <template #meta>Week 49 · Sat 5 to Fri 11 Dec · report due Fri 23:59Z</template>
                    </FPageHeader>
                    <nav class="mb-6 flex gap-6 border-b border-border" aria-label="Unit">
                        <a
                            v-for="(tab, index) in [{ label: 'Overview', icon: PhHouse }, { label: 'Roll call', icon: PhClipboardText }, { label: 'Report', icon: PhFileText }, { label: 'Roster', icon: PhUsersThree }]"
                            :key="tab.label"
                            href="#"
                            class="-mb-px flex h-10 items-center gap-1.5 border-b-2"
                            :class="index === 0 ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'"
                            :aria-current="index === 0 ? 'page' : undefined"
                        >
                            {{ tab.label }}
                        </a>
                    </nav>
                    <div class="grid h-72 place-items-center rounded-md border border-dashed border-border text-muted-foreground">Unit overview: designed in Epic 5 (dashboard)</div>

                    <!-- The command palette, open on the Home story. -->
                    <div v-if="screen === 'shell'" class="fixed inset-0 z-20 bg-foreground/10">
                        <div :class="[floating, 'mx-auto mt-24 w-[560px] overflow-hidden']" role="dialog" aria-label="Search or jump to">
                            <div class="flex items-center gap-2 border-b border-border px-4">
                                <PhMagnifyingGlass class="size-4 text-muted-foreground" aria-hidden="true" />
                                <input class="h-12 flex-1 bg-transparent text-[16px] outline-none placeholder:text-muted-foreground" value="mil" aria-label="Search" />
                                <kbd :class="kbd">Esc</kbd>
                            </div>
                            <div class="max-h-[320px] overflow-auto py-2">
                                <p class="px-4 pt-1 pb-1 text-[12px] font-semibold text-muted-foreground">Troopers</p>
                                <a href="#" class="flex h-10 items-center gap-3 bg-muted px-4">
                                    <span class="font-semibold">SGT J. Miller</span><span class="text-muted-foreground">2nd Squad Leader · 2nd Squad</span>
                                    <PhCaretRight class="ml-auto size-4 text-muted-foreground" aria-hidden="true" />
                                </a>
                                <a href="#" class="flex h-10 items-center gap-3 px-4 hover:bg-muted">
                                    <span class="font-semibold">PFC O. Milne</span><span class="text-muted-foreground">Rifleman · 1st Squad</span>
                                </a>
                                <p class="px-4 pt-3 pb-1 text-[12px] font-semibold text-muted-foreground">Actions</p>
                                <a href="#" class="flex h-10 items-center gap-3 px-4 hover:bg-muted">
                                    <PhEye class="size-4 text-muted-foreground" aria-hidden="true" />View as SGT J. Miller
                                </a>
                                <a href="#" class="flex h-10 items-center gap-3 px-4 hover:bg-muted">
                                    <PhClipboardText class="size-4 text-muted-foreground" aria-hidden="true" />Open 2nd Squad roll call, week 49
                                </a>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Org structure: columns, one level each. -->
                <template v-if="screen === 'org'">
                    <FPageHeader crumb="Admin console" title="Org structure">
                        <template #meta>7th Cavalry Regiment, imported from the Cav roster at 09:12Z today.</template>
                        <template #actions><FButton>Import from Cav roster</FButton><FButton variant="primary">Add unit</FButton></template>
                    </FPageHeader>
                    <FNotice tone="warning" :title="`${billetsPending} billets wait for your decision`" class="mb-5">
                        <template #action><FButton size="sm">Review</FButton></template>
                    </FNotice>
                    <div :class="[panel, 'grid grid-cols-[repeat(3,minmax(0,1fr))_minmax(0,1.2fr)] divide-x divide-border overflow-hidden']">
                        <div v-for="column in columns" :key="column.title" class="min-w-0">
                            <p class="border-b border-border bg-muted px-3 py-2 text-[12px] font-semibold text-muted-foreground">{{ column.title }}</p>
                            <ul class="py-1">
                                <li v-for="item in column.items" :key="item.label">
                                    <a href="#" class="mx-1 flex items-center gap-2 rounded-md px-2 py-1.5" :class="item.selected ? 'bg-muted' : 'hover:bg-muted/60'" :aria-current="item.selected ? 'true' : undefined">
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate" :class="item.selected ? 'font-semibold' : ''">{{ item.label }}</span>
                                            <span class="block truncate text-[12px]" :class="item.warn ? 'text-warning' : 'text-muted-foreground'">{{ item.meta }}</span>
                                        </span>
                                        <PhCaretRight class="size-3.5 text-muted-foreground" aria-hidden="true" />
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <div class="min-w-0 p-4">
                            <p class="text-[12px] text-muted-foreground">Platoon</p>
                            <h2 class="text-[16px] font-semibold">1st Platoon</h2>
                            <dl class="mt-3 space-y-2">
                                <div><dt class="text-[12px] text-muted-foreground">Leader</dt><dd>1LT S. Varga</dd></div>
                                <div><dt class="text-[12px] text-muted-foreground">Game · practice</dt><dd>Arma Reforger · Sun 20:00Z</dd></div>
                                <div><dt class="text-[12px] text-muted-foreground">Troopers</dt><dd class="tabular-nums">31</dd></div>
                            </dl>
                            <div class="mt-4 flex gap-2"><FButton size="sm">Edit</FButton><FButton size="sm" variant="danger">Delete</FButton></div>
                        </div>
                    </div>
                </template>

                <!-- Staff grants: a table you can act on in bulk. -->
                <template v-if="screen === 'grants'">
                    <FPageHeader crumb="Admin console" title="Staff grants">
                        <template #meta>Access the Cav roster cannot imply: acting billets, staff, cover during an LOA.</template>
                        <template #actions><FButton variant="primary">Add grant</FButton></template>
                    </FPageHeader>
                    <div class="mb-2 flex h-10 items-center gap-3 rounded-md bg-muted px-3" role="status">
                        <span class="font-semibold">2 selected</span>
                        <FButton size="sm">Extend 30 days</FButton>
                        <FButton size="sm" variant="danger">Revoke</FButton>
                        <button type="button" class="ml-auto text-muted-foreground underline underline-offset-2">Clear</button>
                    </div>
                    <div :class="table.wrap">
                        <table :class="table.table">
                            <thead>
                                <tr :class="table.headRow">
                                    <th scope="col" :class="[table.th, 'w-10']"><input type="checkbox" aria-label="Select all" class="accent-[var(--primary)]" /></th>
                                    <th scope="col" :class="table.th">Person</th>
                                    <th scope="col" :class="table.th">Unit</th>
                                    <th scope="col" :class="table.th">Why</th>
                                    <th scope="col" :class="table.th">Ends</th>
                                    <th scope="col" :class="table.th">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="grant in grants" :key="grant.id" :class="[table.row, grant.id < 3 ? 'bg-primary/6' : '']">
                                    <td :class="table.td"><input type="checkbox" :checked="grant.id < 3" :aria-label="`Select ${grant.person}`" class="accent-[var(--primary)]" /></td>
                                    <td :class="[table.td, 'font-semibold']">{{ grant.person }}</td>
                                    <td :class="table.td">{{ grant.unit }}</td>
                                    <td :class="[table.td, 'text-muted-foreground']">{{ grant.reason }}</td>
                                    <td :class="[table.td, 'tabular-nums whitespace-nowrap']">{{ grant.ends }}</td>
                                    <td :class="table.td"><FBadge :tone="GRANT_STATUS[grant.status].tone">{{ GRANT_STATUS[grant.status].label }}</FBadge></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>

                <!-- Audit log: a table and a detail drawer. -->
                <template v-if="screen === 'audit'">
                    <div class="mr-[340px]">
                        <FPageHeader crumb="Admin console" title="Audit log">
                            <template #meta>Every change anyone made, newest first.</template>
                        </FPageHeader>
                        <div :class="table.wrap">
                            <table :class="table.table">
                                <thead>
                                    <tr :class="table.headRow">
                                        <th scope="col" :class="table.th">When</th>
                                        <th scope="col" :class="table.th">Who</th>
                                        <th scope="col" :class="table.th">What</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="entry in audit" :key="entry.id" :class="[table.row, 'cursor-pointer', entry.id === 3 ? 'bg-muted' : '']" :aria-selected="entry.id === 3">
                                        <td :class="[table.td, 'whitespace-nowrap text-muted-foreground tabular-nums']">{{ entry.day.replace('Today, ', '') }} · {{ entry.time }}</td>
                                        <td :class="[table.td, 'whitespace-nowrap font-semibold']">{{ entry.who }}</td>
                                        <td :class="table.td">{{ entry.sentence }} {{ entry.target }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <aside class="absolute top-0 right-0 bottom-0 w-[320px] border-l border-border bg-card p-5" aria-label="Entry details">
                        <div class="flex items-center justify-between">
                            <h2 class="font-semibold">Attendance marked</h2>
                            <button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" aria-label="Close details"><PhX class="size-4" aria-hidden="true" /></button>
                        </div>
                        <p class="mt-1 text-muted-foreground tabular-nums">Mon 7 Dec · 16:05Z</p>
                        <dl class="mt-5 space-y-3">
                            <div><dt class="text-[12px] text-muted-foreground">Who</dt><dd>SGT J. Miller, 2nd Squad Leader</dd></div>
                            <div><dt class="text-[12px] text-muted-foreground">Trooper</dt><dd>PV2 T. Kowalski</dd></div>
                            <div><dt class="text-[12px] text-muted-foreground">Change</dt><dd>Not marked → <strong class="font-semibold">Missed</strong></dd></div>
                            <div><dt class="text-[12px] text-muted-foreground">Where</dt><dd><a href="#" class="underline underline-offset-2">2nd Squad roll call, week 49</a></dd></div>
                            <div><dt class="text-[12px] text-muted-foreground">Action</dt><dd class="font-mono text-[13px]">attendance.marked</dd></div>
                            <div><dt class="text-[12px] text-muted-foreground">Fingerprint</dt><dd class="font-mono text-[13px] text-muted-foreground">c07d1e88a2b4</dd></div>
                        </dl>
                    </aside>
                </template>
            </main>
        </div>
    </div>
</template>

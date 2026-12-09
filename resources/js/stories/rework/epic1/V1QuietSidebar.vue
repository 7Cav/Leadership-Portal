<script setup>
import { computed } from 'vue';
import {
    PhCaretDown,
    PhCaretRight,
    PhClipboardText,
    PhEye,
    PhFileText,
    PhGear,
    PhHouse,
    PhMoon,
    PhQuestion,
    PhSignOut,
    PhUsersThree,
} from '@phosphor-icons/vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import FPageHeader from '../foundation/FPageHeader.vue';
import { floating, input, panel, select, SCOPE, table } from '../foundation/foundation.js';
import { audit, billetsPending, GRANT_STATUS, grants, me, orgTree, viewedAs } from './data.js';

// Epic 1, variant 1 "Quiet sidebar": today's structure, distilled. The sidebar keeps four destinations and one Admin
// entry; everything else (Staff report, Game identities, Docs, Changelog, view-as, theme) moves into the page it
// belongs to or the user menu. Admin pages share one tab row. Every banner becomes a single Notice or the view-as bar.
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

const nav = [
    { label: 'Home', icon: PhHouse, screen: 'shell' },
    { label: 'Roll call', icon: PhClipboardText },
    { label: 'Reports', icon: PhFileText },
    { label: 'Roster', icon: PhUsersThree },
];
const adminTabs = [
    { label: 'Org structure', screen: 'org', count: billetsPending },
    { label: 'Staff grants', screen: 'grants' },
    { label: 'Templates' },
    { label: 'Games and servers' },
    { label: 'Audit log', screen: 'audit' },
    { label: 'Activity log' },
];
</script>

<template>
    <div :class="[SCOPE, 'min-h-screen bg-background text-[14px] text-foreground']">
        <!-- Sign in: one column, one button. -->
        <main v-if="signIn" class="grid min-h-screen place-items-center px-6 py-16">
            <div class="w-full max-w-[360px]">
                <img src="/assets/cav-shield.png" alt="" class="mb-6 h-14 w-auto" />
                <h1 class="text-[24px] leading-8 font-semibold">7Cav Leadership Portal</h1>
                <p class="mt-2 text-muted-foreground">For section leaders and above. Sign in with your 7cav.us forum account.</p>

                <FNotice v-if="screen === 'signin-error'" tone="critical" title="Sign-in did not finish" class="mt-6">
                    You cancelled on 7cav.us, or the forum did not answer. Try again in a minute.
                </FNotice>

                <FButton variant="primary" size="lg" block href="#" class="mt-6">
                    <img src="/assets/cav-shield.png" alt="" class="size-5" />
                    Continue with 7Cav
                </FButton>
                <p class="mt-3 text-[12px] text-muted-foreground">You go to 7cav.us to confirm. The portal never sees your password.</p>

                <p class="mt-10 border-t border-border pt-4 text-[12px] text-muted-foreground">
                    Trouble signing in? Ask S6 in <a href="#" class="underline underline-offset-2">#tech-support</a> on Discord.
                </p>
            </div>
        </main>

        <!-- The app: sidebar plus page. -->
        <div v-else class="grid min-h-screen grid-cols-[232px_1fr]">
            <aside class="flex flex-col border-r border-sidebar-border bg-sidebar px-3 py-4" aria-label="Main">
                <div class="mb-1 flex items-center gap-2 px-2">
                    <img src="/assets/cav-shield.png" alt="" class="size-6 object-contain" />
                    <span class="font-semibold">Leadership Portal</span>
                </div>
                <p class="mb-5 px-2 pl-10 text-[12px] text-muted-foreground">{{ viewing ? viewedAs.scope : me.scope }}</p>

                <nav>
                    <ul class="space-y-0.5">
                        <li v-for="item in nav" :key="item.label">
                            <a
                                href="#"
                                class="relative flex h-8 items-center gap-2.5 rounded-md px-2 hover:bg-muted"
                                :class="item.screen && !admin ? 'bg-muted font-semibold before:absolute before:top-1.5 before:bottom-1.5 before:-left-3 before:w-1 before:rounded-r before:bg-primary' : ''"
                                :aria-current="item.screen && !admin ? 'page' : undefined"
                            >
                                <component :is="item.icon" class="size-4 text-muted-foreground" aria-hidden="true" />
                                {{ item.label }}
                            </a>
                        </li>
                    </ul>
                    <ul v-if="me.admin && !viewing" class="mt-4 border-t border-border pt-4">
                        <li>
                            <a
                                href="#"
                                class="relative flex h-8 items-center gap-2.5 rounded-md px-2 hover:bg-muted"
                                :class="admin ? 'bg-muted font-semibold before:absolute before:top-1.5 before:bottom-1.5 before:-left-3 before:w-1 before:rounded-r before:bg-primary' : ''"
                                :aria-current="admin ? 'page' : undefined"
                            >
                                <PhGear class="size-4 text-muted-foreground" aria-hidden="true" />
                                Admin
                                <span class="ml-auto rounded-full bg-muted px-1.5 text-[12px] text-muted-foreground tabular-nums" :aria-label="`${billetsPending} waiting`">
                                    {{ billetsPending }}
                                </span>
                            </a>
                        </li>
                    </ul>
                </nav>

                <div class="relative mt-auto border-t border-border pt-3">
                    <!-- The user menu, shown open on the Home story. -->
                    <div v-if="screen === 'shell'" :class="[floating, 'absolute bottom-full left-0 mb-2 w-[260px] py-1']" role="menu" aria-label="Account">
                        <div class="border-b border-border px-3 py-2.5">
                            <p class="font-semibold">{{ me.rank }} {{ me.name }}</p>
                            <p class="text-[12px] text-muted-foreground">{{ me.billet }}</p>
                            <p class="mt-1.5 text-[12px] text-muted-foreground">
                                You lead <span class="text-foreground">{{ me.scope }}</span>. {{ me.scopeSource }}.
                            </p>
                        </div>
                        <a href="#" role="menuitem" class="flex h-8 items-center gap-2.5 px-3 hover:bg-muted"><PhEye class="size-4 text-muted-foreground" aria-hidden="true" />View as another leader…</a>
                        <a href="#" role="menuitem" class="flex h-8 items-center gap-2.5 px-3 hover:bg-muted"><PhMoon class="size-4 text-muted-foreground" aria-hidden="true" />Dark theme</a>
                        <a href="#" role="menuitem" class="flex h-8 items-center gap-2.5 px-3 hover:bg-muted"><PhQuestion class="size-4 text-muted-foreground" aria-hidden="true" />Help and what’s new</a>
                        <a href="#" role="menuitem" class="flex h-8 items-center gap-2.5 border-t border-border px-3 hover:bg-muted"><PhSignOut class="size-4 text-muted-foreground" aria-hidden="true" />Sign out</a>
                    </div>
                    <button type="button" class="flex w-full items-center gap-2.5 rounded-md px-2 py-1.5 text-left hover:bg-muted" :aria-expanded="screen === 'shell'">
                        <span class="grid size-7 shrink-0 place-items-center rounded-full bg-muted text-[12px] font-semibold">{{ me.initials }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium">{{ me.rank }} {{ me.name }}</span>
                            <span class="block truncate text-[12px] text-muted-foreground">{{ me.billet }}</span>
                        </span>
                        <PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                    </button>
                </div>
            </aside>

            <div class="min-w-0">
                <!-- View-as: the only full-width bar the app keeps. Read-only while it shows. -->
                <div v-if="viewing" class="flex items-center gap-3 border-b border-[color-mix(in_oklab,var(--primary)_55%,var(--border))] bg-primary/12 px-8 py-2" role="status">
                    <PhEye class="size-4 text-gold-ink" aria-hidden="true" />
                    <p>
                        Viewing as <strong class="font-semibold">{{ viewedAs.rank }} {{ viewedAs.name }}</strong>, {{ viewedAs.billet }}. Read-only.
                    </p>
                    <FButton size="sm" class="ml-auto">Stop viewing</FButton>
                </div>

                <main class="mx-auto max-w-[1120px] px-8 py-8">
                    <!-- Home: only the frame here; Epic 5 designs the dashboard. -->
                    <template v-if="screen === 'shell' || screen === 'shell-viewas'">
                        <FPageHeader :crumb="viewing ? viewedAs.scope : me.scope" title="Week 49">
                            <template #meta>Sat 5 to Fri 11 Dec · report due Fri 23:59Z</template>
                        </FPageHeader>
                        <div class="grid h-80 place-items-center rounded-md border border-dashed border-border text-muted-foreground">
                            Home content: designed in Epic 5 (dashboard)
                        </div>
                    </template>

                    <template v-else>
                        <p class="text-[14px] text-muted-foreground">Admin</p>
                        <nav class="mt-1 mb-6 flex gap-6 border-b border-border" aria-label="Admin">
                            <a
                                v-for="tab in adminTabs"
                                :key="tab.label"
                                href="#"
                                class="-mb-px flex h-10 items-center gap-1.5 border-b-2 whitespace-nowrap"
                                :class="tab.screen === screen ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'"
                                :aria-current="tab.screen === screen ? 'page' : undefined"
                            >
                                {{ tab.label }}
                                <span v-if="tab.count" class="rounded-full bg-warning/15 px-1.5 text-[12px] text-warning tabular-nums">{{ tab.count }}</span>
                            </a>
                        </nav>

                        <!-- Org structure: the tree as a table. -->
                        <template v-if="screen === 'org'">
                            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                                <p class="max-w-[70ch] text-muted-foreground">Units, their leaders and their game. Imported from the Cav roster at 09:12Z today.</p>
                                <div class="flex gap-2">
                                    <FButton>Import from Cav roster</FButton>
                                    <FButton variant="primary">Add unit</FButton>
                                </div>
                            </div>
                            <FNotice tone="warning" :title="`${billetsPending} billets wait for your decision`" class="mb-4">
                                The Cav renamed a billet and added one that no unit holds yet.
                                <template #action><FButton size="sm">Review billets</FButton></template>
                            </FNotice>
                            <div :class="table.wrap">
                                <table :class="table.table">
                                    <thead>
                                        <tr :class="table.headRow">
                                            <th scope="col" :class="table.th">Unit</th>
                                            <th scope="col" :class="table.th">Leader</th>
                                            <th scope="col" :class="table.th">Game</th>
                                            <th scope="col" :class="[table.th, 'text-right']">Troopers</th>
                                            <th scope="col" :class="table.th"><span class="sr-only">Actions</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="unit in orgTree" :key="unit.id" :class="table.row">
                                            <td :class="table.td">
                                                <span class="flex items-center gap-1.5" :style="{ paddingLeft: `${unit.depth * 20}px` }">
                                                    <component :is="unit.open ? PhCaretDown : PhCaretRight" class="size-3.5 text-muted-foreground" aria-hidden="true" />
                                                    <span class="font-semibold">{{ unit.label }}</span>
                                                    <span class="text-[12px] text-muted-foreground">{{ unit.kind }}</span>
                                                </span>
                                            </td>
                                            <td :class="table.td"><FBadge v-if="unit.vacant" tone="warn">Vacant</FBadge><template v-else>{{ unit.leader }}</template></td>
                                            <td :class="[table.td, 'text-muted-foreground']">{{ unit.game ?? '—' }}</td>
                                            <td :class="[table.td, 'text-right tabular-nums']">{{ unit.troopers }}</td>
                                            <td :class="[table.td, 'text-right']"><a href="#" class="underline underline-offset-2">Edit</a></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </template>

                        <!-- Staff grants: one table, actions as text. -->
                        <template v-if="screen === 'grants'">
                            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                                <p class="max-w-[70ch] text-muted-foreground">Access the Cav roster cannot imply: acting billets, staff, cover during an LOA.</p>
                                <FButton variant="primary">Add grant</FButton>
                            </div>
                            <div :class="table.wrap">
                                <table :class="table.table">
                                    <thead>
                                        <tr :class="table.headRow">
                                            <th scope="col" :class="table.th">Person</th>
                                            <th scope="col" :class="table.th">Unit</th>
                                            <th scope="col" :class="table.th">Why</th>
                                            <th scope="col" :class="table.th">Ends</th>
                                            <th scope="col" :class="table.th">Status</th>
                                            <th scope="col" :class="table.th"><span class="sr-only">Actions</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="grant in grants" :key="grant.id" :class="[table.row, grant.status === 'expired' ? 'text-muted-foreground' : '']">
                                            <td :class="[table.td, 'font-semibold']">{{ grant.person }}</td>
                                            <td :class="table.td">{{ grant.unit }}</td>
                                            <td :class="[table.td, 'text-muted-foreground']">{{ grant.reason }}</td>
                                            <td :class="[table.td, 'tabular-nums whitespace-nowrap']">{{ grant.ends }}</td>
                                            <td :class="table.td"><FBadge :tone="GRANT_STATUS[grant.status].tone">{{ GRANT_STATUS[grant.status].label }}</FBadge></td>
                                            <td :class="[table.td, 'text-right whitespace-nowrap']">
                                                <a href="#" class="underline underline-offset-2">Renew</a>
                                                <a v-if="grant.status !== 'expired'" href="#" class="ml-4 text-destructive underline underline-offset-2">Revoke</a>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </template>

                        <!-- Audit log: filters, then a table; a row opens in place. -->
                        <template v-if="screen === 'audit'">
                            <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                                <label class="text-[12px] font-semibold">Who<select :class="[select, 'mt-1 font-normal']"><option>Anyone</option></select></label>
                                <label class="text-[12px] font-semibold">Action<select :class="[select, 'mt-1 font-normal']"><option>Any action</option></select></label>
                                <label class="text-[12px] font-semibold">Unit<select :class="[select, 'mt-1 font-normal']"><option>Any unit</option></select></label>
                                <label class="text-[12px] font-semibold">Since<input :class="[input, 'mt-1 font-normal']" value="Mon 30 Nov" /></label>
                            </div>
                            <div :class="table.wrap">
                                <table :class="table.table">
                                    <thead>
                                        <tr :class="table.headRow">
                                            <th scope="col" :class="table.th">When</th>
                                            <th scope="col" :class="table.th">Who</th>
                                            <th scope="col" :class="table.th">What</th>
                                            <th scope="col" :class="table.th">Unit</th>
                                            <th scope="col" :class="table.th"><span class="sr-only">Details</span></th>
                                        </tr>
                                    </thead>
                                    <tbody v-for="entry in audit" :key="entry.id">
                                        <tr :class="[table.row, entry.id === 3 ? 'border-b-0 bg-muted/50' : '']">
                                            <td :class="[table.td, 'whitespace-nowrap text-muted-foreground tabular-nums']">{{ entry.day.replace('Today, ', '') }} · {{ entry.time }}</td>
                                            <td :class="[table.td, 'whitespace-nowrap font-semibold']">{{ entry.who }}</td>
                                            <td :class="table.td">{{ entry.sentence }} {{ entry.target }}</td>
                                            <td :class="[table.td, 'text-muted-foreground']">{{ entry.unit }}</td>
                                            <td :class="[table.td, 'text-right']">
                                                <button type="button" class="rounded p-1 hover:bg-muted" :aria-expanded="entry.id === 3" :aria-label="`Details of entry ${entry.id}`">
                                                    <component :is="entry.id === 3 ? PhCaretDown : PhCaretRight" class="size-4 text-muted-foreground" aria-hidden="true" />
                                                </button>
                                            </td>
                                        </tr>
                                        <tr v-if="entry.id === 3" class="border-b border-border bg-muted/50">
                                            <td colspan="5" class="px-4 pb-4">
                                                <dl :class="[panel, 'grid grid-cols-[140px_1fr] gap-x-4 gap-y-2 p-4 text-[14px]']">
                                                    <dt class="text-muted-foreground">Action</dt>
                                                    <dd class="font-mono text-[13px]">{{ entry.action }}</dd>
                                                    <dt class="text-muted-foreground">Changed</dt>
                                                    <dd>{{ entry.before }} → <strong class="font-semibold">{{ entry.after }}</strong></dd>
                                                    <dt class="text-muted-foreground">Record</dt>
                                                    <dd><a href="#" class="underline underline-offset-2">Open the roll call for week 49</a></dd>
                                                    <dt class="text-muted-foreground">Fingerprint</dt>
                                                    <dd class="font-mono text-[13px] text-muted-foreground">{{ entry.digest }}</dd>
                                                </dl>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </template>
                    </template>
                </main>
            </div>
        </div>
    </div>
</template>

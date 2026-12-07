<script setup>
import { computed } from 'vue';
import {
    PhArrowRight,
    PhCaretDown,
    PhCaretUpDown,
    PhCheck,
    PhClipboardText,
    PhEye,
    PhFileText,
    PhKey,
    PhListMagnifyingGlass,
    PhMagnifyingGlass,
    PhTreeStructure,
    PhUserCirclePlus,
    PhX,
} from '@phosphor-icons/vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { floating, input, kbd, panel, SCOPE, table } from '../foundation/foundation.js';
import { audit, billetsPending, GRANT_STATUS, grants, me, myUnits, orgTree, selectedUnit, viewedAs } from './data.js';

// Epic 1, variant 2 "Top bar and scope": GitHub-style. One header carries the unit you are looking at (a scope
// switcher, which is also where view-as lives), four tabs, search and your account. No sidebar, so the page gets the
// full width. Admin is a settings area with its own side list, reached from the account menu. Sign-in is a GOV.UK
// start page: say what the service is for, who can use it, then one start button.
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

const tabs = ['Home', 'Roll call', 'Reports', 'Roster'];
const adminNav = [
    { label: 'Org structure', icon: PhTreeStructure, screen: 'org', count: billetsPending },
    { label: 'Staff grants', icon: PhKey, screen: 'grants' },
    { label: 'Audit log', icon: PhListMagnifyingGlass, screen: 'audit' },
];
const adminMore = ['Templates', 'Games and servers', 'Activity log'];

const grantGroups = [
    { label: 'Ends soon', rows: grants.filter((grant) => grant.status === 'ending') },
    { label: 'Active', rows: grants.filter((grant) => grant.status === 'active') },
    { label: 'Expired', rows: grants.filter((grant) => grant.status === 'expired'), collapsed: true },
];
const auditDays = [...new Set(audit.map((entry) => entry.day))].map((day) => ({ day, entries: audit.filter((entry) => entry.day === day) }));
</script>

<template>
    <div :class="[SCOPE, 'min-h-screen bg-background text-[14px] text-foreground']">
        <!-- Sign in: a start page. -->
        <template v-if="signIn">
            <header class="border-b border-border bg-card">
                <div class="mx-auto flex h-14 max-w-[960px] items-center gap-2.5 px-6">
                    <img src="/assets/cav-shield.png" alt="" class="size-7 object-contain" />
                    <span class="font-semibold">7th Cavalry</span>
                    <span class="text-muted-foreground">Leadership Portal</span>
                </div>
            </header>
            <main class="mx-auto grid max-w-[960px] gap-12 px-6 py-14 md:grid-cols-[1fr_240px]">
                <div class="max-w-[600px]">
                    <div v-if="screen === 'signin-error'" class="mb-8 rounded-md border-2 border-destructive p-4" role="alert" tabindex="-1">
                        <h2 class="text-[16px] font-semibold">There is a problem</h2>
                        <p class="mt-1">Sign-in did not finish: you cancelled on 7cav.us, or the forum did not answer.</p>
                        <a href="#" class="mt-1 inline-block font-semibold text-destructive underline underline-offset-2">Try signing in again</a>
                    </div>
                    <h1 class="text-[32px] leading-10 font-semibold tracking-[-0.01em]">Run your unit’s week</h1>
                    <p class="mt-4 text-[16px] leading-relaxed">
                        Take the roll call, send the end-of-week report up the chain, and see which troopers need you. Numbers you enter once reach every echelon above.
                    </p>
                    <FButton variant="primary" size="lg" href="#" class="mt-8 h-12 px-5 text-[16px]">
                        Continue with 7Cav
                        <PhArrowRight class="size-4" weight="bold" aria-hidden="true" />
                    </FButton>

                    <h2 class="mt-12 text-[20px] font-semibold">Before you start</h2>
                    <ul class="mt-3 list-disc space-y-1.5 pl-5 text-[16px] leading-relaxed">
                        <li>You need a 7cav.us forum account. You confirm there; the portal never sees your password.</li>
                        <li>You see the units your billet commands, from section leader up, or the ones an Admin granted you.</li>
                        <li>If the Cav roster is down you can still sign in; your rank and billet fill in next time.</li>
                    </ul>
                </div>
                <aside class="border-t-2 border-primary pt-4 md:mt-2">
                    <h2 class="font-semibold">Help</h2>
                    <ul class="mt-2 space-y-2">
                        <li><a href="#" class="underline underline-offset-2">Trouble signing in</a></li>
                        <li><a href="#" class="underline underline-offset-2">Ask S6 on Discord</a></li>
                        <li><a href="#" class="underline underline-offset-2">Joining the regiment</a></li>
                    </ul>
                </aside>
            </main>
        </template>

        <template v-else>
            <!-- The header: scope, tabs, search, account. -->
            <header class="border-b border-border bg-card">
                <div class="flex h-14 items-center gap-3 px-6">
                    <img src="/assets/cav-shield.png" alt="7Cav Leadership Portal" class="size-7 object-contain" />
                    <span class="text-border" aria-hidden="true">/</span>

                    <div class="relative">
                        <button
                            v-if="!viewing"
                            type="button"
                            class="flex h-8 items-center gap-2 rounded-md px-2 font-semibold hover:bg-muted"
                            :aria-expanded="screen === 'shell'"
                            aria-haspopup="listbox"
                        >
                            {{ me.scope }}
                            <PhCaretUpDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                        </button>
                        <!-- View-as lives in the scope switcher: the header says whose portal this is. -->
                        <span v-else class="flex h-8 items-center gap-2 rounded-md border border-[color-mix(in_oklab,var(--primary)_60%,var(--border))] bg-primary/12 pr-1 pl-2.5" role="status">
                            <PhEye class="size-4 text-gold-ink" aria-hidden="true" />
                            Viewing as <strong class="font-semibold">{{ viewedAs.rank }} {{ viewedAs.name }}</strong>
                            <span class="text-muted-foreground">· read-only</span>
                            <button type="button" class="grid size-6 place-items-center rounded hover:bg-primary/20" aria-label="Stop viewing"><PhX class="size-3.5" aria-hidden="true" /></button>
                        </span>

                        <!-- The scope switcher, open on the Home story. -->
                        <div v-if="screen === 'shell'" :class="[floating, 'absolute top-full left-0 z-10 mt-1.5 w-[280px] py-1']" role="listbox" aria-label="Units">
                            <p class="px-3 pt-1.5 pb-1 text-[12px] font-semibold text-muted-foreground">Your command</p>
                            <a
                                v-for="unit in myUnits"
                                :key="unit.id"
                                href="#"
                                role="option"
                                :aria-selected="unit.depth === 0"
                                class="flex h-8 items-center gap-2 pr-3 hover:bg-muted"
                                :style="{ paddingLeft: `${12 + unit.depth * 16}px` }"
                            >
                                <span class="flex-1" :class="unit.depth === 0 ? 'font-semibold' : ''">{{ unit.label }}</span>
                                <PhCheck v-if="unit.depth === 0" class="size-4 text-gold-ink" aria-hidden="true" />
                            </a>
                            <a href="#" class="mt-1 flex h-9 items-center gap-2 border-t border-border px-3 hover:bg-muted">
                                <PhUserCirclePlus class="size-4 text-muted-foreground" aria-hidden="true" />
                                View as another leader…
                            </a>
                        </div>
                    </div>

                    <label class="ml-auto flex h-8 w-[260px] items-center gap-2 rounded-md border border-input bg-background px-2.5 text-muted-foreground">
                        <PhMagnifyingGlass class="size-4" aria-hidden="true" />
                        <span class="sr-only">Find a trooper</span>
                        <input class="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground" placeholder="Find a trooper" />
                        <kbd :class="kbd">/</kbd>
                    </label>
                    <button type="button" class="grid size-8 place-items-center rounded-full bg-muted text-[12px] font-semibold" aria-label="Account: CPT R. Hale">{{ me.initials }}</button>
                </div>
                <nav class="flex gap-1 px-4" aria-label="Main">
                    <a
                        v-for="tab in tabs"
                        :key="tab"
                        href="#"
                        class="-mb-px flex h-10 items-center gap-2 border-b-2 px-2"
                        :class="tab === 'Home' && !admin ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'"
                        :aria-current="tab === 'Home' && !admin ? 'page' : undefined"
                    >
                        {{ tab }}
                    </a>
                </nav>
            </header>

            <!-- Home frame -->
            <main v-if="!admin" class="mx-auto max-w-[1200px] px-6 py-8">
                <h1 class="text-[24px] leading-8 font-semibold">Week 49</h1>
                <p class="mt-1 text-muted-foreground">Sat 5 to Fri 11 Dec · report due Fri 23:59Z</p>
                <div class="mt-6 grid h-80 place-items-center rounded-md border border-dashed border-border text-muted-foreground">Home content: designed in Epic 5 (dashboard)</div>
            </main>

            <!-- Admin: a settings area with its own side list. -->
            <div v-else class="mx-auto grid max-w-[1200px] grid-cols-[220px_1fr] gap-8 px-6 py-8">
                <nav aria-label="Admin">
                    <p class="mb-2 px-2 text-[12px] font-semibold text-muted-foreground">Admin</p>
                    <ul class="space-y-0.5">
                        <li v-for="item in adminNav" :key="item.label">
                            <a
                                href="#"
                                class="relative flex h-8 items-center gap-2.5 rounded-md px-2 hover:bg-muted"
                                :class="item.screen === screen ? 'bg-muted font-semibold before:absolute before:top-1.5 before:bottom-1.5 before:-left-2 before:w-1 before:rounded before:bg-primary' : ''"
                                :aria-current="item.screen === screen ? 'page' : undefined"
                            >
                                <component :is="item.icon" class="size-4 text-muted-foreground" aria-hidden="true" />
                                {{ item.label }}
                                <span v-if="item.count" class="ml-auto rounded-full bg-warning/15 px-1.5 text-[12px] text-warning tabular-nums">{{ item.count }}</span>
                            </a>
                        </li>
                    </ul>
                    <p class="mt-5 mb-2 px-2 text-[12px] font-semibold text-muted-foreground">Setup</p>
                    <ul class="space-y-0.5">
                        <li v-for="item in adminMore" :key="item"><a href="#" class="flex h-8 items-center rounded-md px-2 hover:bg-muted">{{ item }}</a></li>
                    </ul>
                </nav>

                <section class="min-w-0">
                    <!-- Org structure: tree on the left, the chosen unit on the right. -->
                    <template v-if="screen === 'org'">
                        <div class="mb-5 flex items-center justify-between gap-3 border-b border-border pb-4">
                            <h1 class="text-[24px] leading-8 font-semibold">Org structure</h1>
                            <FButton>Import from Cav roster</FButton>
                        </div>
                        <div class="grid grid-cols-[280px_1fr] gap-6">
                            <div :class="[panel, 'p-2']">
                                <input :class="[input, 'mb-2']" placeholder="Filter units" aria-label="Filter units" />
                                <ul>
                                    <li v-for="unit in orgTree" :key="unit.id">
                                        <a
                                            href="#"
                                            class="flex h-8 items-center gap-1.5 rounded-md pr-2 hover:bg-muted"
                                            :class="unit.selected ? 'bg-muted font-semibold' : ''"
                                            :style="{ paddingLeft: `${4 + unit.depth * 14}px` }"
                                            :aria-current="unit.selected ? 'true' : undefined"
                                        >
                                            <PhCaretDown v-if="unit.open" class="size-3 text-muted-foreground" aria-hidden="true" />
                                            <span v-else class="size-3" aria-hidden="true" />
                                            <span class="truncate">{{ unit.label }}</span>
                                            <span v-if="unit.vacant" class="ml-auto size-1.5 rounded-full bg-warning" aria-label="Leader vacant" />
                                        </a>
                                    </li>
                                </ul>
                            </div>
                            <div>
                                <FNotice tone="warning" :title="`${billetsPending} billets wait for your decision`" class="mb-5">
                                    <template #action><FButton size="sm">Review</FButton></template>
                                </FNotice>
                                <p class="text-muted-foreground">{{ selectedUnit.path }}</p>
                                <div class="mt-1 flex items-center justify-between gap-3">
                                    <h2 class="text-[20px] font-semibold">{{ selectedUnit.label }}</h2>
                                    <div class="flex gap-2"><FButton size="sm">Edit</FButton><FButton size="sm" variant="danger">Delete</FButton></div>
                                </div>
                                <dl class="mt-5 grid grid-cols-[160px_1fr] gap-x-4 border-t border-border">
                                    <template v-for="[term, value] in [
                                        ['Kind', selectedUnit.kind],
                                        ['Leader', `${selectedUnit.leader}, ${selectedUnit.leaderBillet}`],
                                        ['Game', selectedUnit.game],
                                        ['Section practice', selectedUnit.practice],
                                        ['Troopers', `${selectedUnit.troopers}`],
                                        ['Roll call template', selectedUnit.template],
                                        ['Units under it', selectedUnit.children.join(', ')],
                                    ]" :key="term">
                                        <dt class="border-b border-border py-2.5 text-muted-foreground">{{ term }}</dt>
                                        <dd class="border-b border-border py-2.5">{{ value }}</dd>
                                    </template>
                                </dl>
                                <h3 class="mt-8 mb-2 font-semibold">Staff grants at this unit</h3>
                                <p class="text-muted-foreground">SGT K. Moreau, acting platoon sergeant, ends Sat 12 Dec. <a href="#" class="text-foreground underline underline-offset-2">Manage</a></p>
                            </div>
                        </div>
                    </template>

                    <!-- Staff grants: grouped by what needs doing. -->
                    <template v-if="screen === 'grants'">
                        <div class="mb-5 flex items-center justify-between gap-3 border-b border-border pb-4">
                            <div>
                                <h1 class="text-[24px] leading-8 font-semibold">Staff grants</h1>
                                <p class="mt-1 text-muted-foreground">Access the Cav roster cannot imply.</p>
                            </div>
                            <FButton variant="primary">Add grant</FButton>
                        </div>
                        <section v-for="group in grantGroups" :key="group.label" class="mb-6">
                            <h2 class="mb-2 flex items-center gap-1.5 font-semibold">
                                {{ group.label }} <span class="font-normal text-muted-foreground tabular-nums">{{ group.rows.length }}</span>
                                <a v-if="group.collapsed" href="#" class="ml-2 text-[12px] font-normal text-muted-foreground underline underline-offset-2">Show</a>
                            </h2>
                            <ul v-if="!group.collapsed" :class="[panel, 'divide-y divide-border']">
                                <li v-for="grant in group.rows" :key="grant.id" class="flex flex-wrap items-center gap-x-6 gap-y-1 px-4 py-3">
                                    <div class="min-w-[220px] flex-1">
                                        <p><strong class="font-semibold">{{ grant.person }}</strong> at {{ grant.unit }}</p>
                                        <p class="text-[12px] text-muted-foreground">{{ grant.reason }}</p>
                                    </div>
                                    <p class="text-muted-foreground tabular-nums">{{ grant.ends.startsWith('No') ? grant.ends : `Ends ${grant.ends}` }}</p>
                                    <FBadge v-if="grant.status === 'ending'" tone="warn">{{ GRANT_STATUS.ending.label }}</FBadge>
                                    <div class="flex gap-2">
                                        <FButton size="sm">Renew</FButton>
                                        <FButton size="sm" variant="danger">Revoke</FButton>
                                    </div>
                                </li>
                            </ul>
                        </section>
                    </template>

                    <!-- Audit log: a feed by day, in sentences. -->
                    <template v-if="screen === 'audit'">
                        <div class="mb-5 border-b border-border pb-4">
                            <h1 class="text-[24px] leading-8 font-semibold">Audit log</h1>
                            <p class="mt-1 text-muted-foreground">Every change anyone made, in the order it happened.</p>
                        </div>
                        <div class="mb-6 flex flex-wrap gap-2">
                            <button v-for="chip in ['Anyone', 'Any action', 'Any unit', 'Last 7 days']" :key="chip" type="button" class="flex h-7 items-center gap-1.5 rounded-full border border-border bg-card px-3 hover:bg-muted">
                                {{ chip }} <PhCaretDown class="size-3 text-muted-foreground" aria-hidden="true" />
                            </button>
                        </div>
                        <section v-for="group in auditDays" :key="group.day" class="mb-6">
                            <h2 class="mb-2 text-[12px] font-semibold text-muted-foreground">{{ group.day }}</h2>
                            <ol class="relative ml-2 border-l border-border">
                                <li v-for="entry in group.entries" :key="entry.id" class="relative py-2 pl-6">
                                    <span class="absolute top-[15px] -left-[4.5px] size-2 rounded-full border border-card bg-muted-foreground/50" aria-hidden="true" />
                                    <p>
                                        <strong class="font-semibold">{{ entry.who }}</strong> {{ entry.sentence }}
                                        <a href="#" class="underline underline-offset-2">{{ entry.target }}</a>
                                    </p>
                                    <p class="text-[12px] text-muted-foreground tabular-nums">{{ entry.time }} · {{ entry.unit }} · <span class="font-mono">{{ entry.action }}</span></p>
                                </li>
                            </ol>
                        </section>
                    </template>
                </section>
            </div>
        </template>
    </div>
</template>

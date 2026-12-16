<script setup>
import { computed } from 'vue';
import { PhCaretDown, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { table, text } from '../foundation/foundation.js';
import { history } from './data.js';

// Administration › Console history: every Admin can read it, so oversight of the console never depends on the people
// who hold console access. Built like the Audit log: a slim filter bar, the sessions by day, one session's lines in a
// flyout. It reads the console.* entries of the audit log; the output of a command is never kept, so it is not here.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['list', 'session'].includes(value) },
});

const open = computed(() => props.screen === 'session');
const chip = 'inline-flex h-8 items-center gap-1.5 rounded-md border border-input bg-card px-2.5 text-compact hover:bg-muted';
const ENDED = {
    open: { word: 'Open now', tone: 'good' },
    'by-user': { word: 'Ended', tone: 'neutral' },
    idle: { word: 'Closed, idle', tone: 'neutral' },
    limit: { word: 'Closed, 4 h limit', tone: 'warn' },
};
</script>

<template>
    <AppShell active="console-history" developer :crumbs="['Administration', 'Console history']" title="Console history" description="Every console session: who opened it, why, and each line they entered." :aside-width="open ? 440 : 0">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <button type="button" :class="chip">Who: <span class="font-medium">{{ history.filters.who }}</span><PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" /></button>
            <button type="button" :class="chip">{{ history.filters.from }} – {{ history.filters.to }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" /></button>
            <span class="ml-auto text-compact text-muted-foreground">{{ history.total }} sessions</span>
        </div>

        <div :class="table.wrap">
            <table :class="table.table">
                <thead>
                    <tr :class="table.headRow">
                        <th :class="[table.th, 'w-[76px]']" scope="col">Opened</th>
                        <th :class="table.th" scope="col">Who and why</th>
                        <th v-if="!open" :class="[table.th, 'w-[120px]']" scope="col">Lasted</th>
                        <th v-if="!open" :class="[table.th, 'w-[72px] text-right']" scope="col">Lines</th>
                        <th :class="[table.th, 'w-[140px]']" scope="col">Status</th>
                    </tr>
                </thead>
                <tbody v-for="group in history.days" :key="group.day">
                    <tr><th scope="rowgroup" :colspan="open ? 3 : 5" class="border-b border-border bg-muted/40 px-4 py-1 text-left text-caption font-semibold">{{ group.day }}</th></tr>
                    <tr
                        v-for="item in group.sessions"
                        :key="item.id"
                        class="cursor-pointer border-b border-border last:border-b-0 hover:bg-muted/50"
                        :class="open && item.focus ? 'bg-primary/8 shadow-[inset_3px_0_0_var(--primary)]' : ''"
                    >
                        <td class="px-4 py-2.5 align-top font-mono text-caption text-muted-foreground">{{ item.at }}</td>
                        <td class="px-4 py-2.5">
                            <span class="font-medium">{{ item.who }}</span>
                            <span class="block text-compact text-muted-foreground">{{ item.reason }}</span>
                        </td>
                        <td v-if="!open" class="px-4 py-2.5 text-compact">{{ item.lasted }}</td>
                        <td v-if="!open" class="px-4 py-2.5 text-right tabular-nums">{{ item.lines }}</td>
                        <td class="px-4 py-2.5"><FBadge :tone="ENDED[item.ended].tone">{{ ENDED[item.ended].word }}</FBadge></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="mt-3 flex items-center justify-between text-compact text-muted-foreground"><span>Showing 1–5 of {{ history.total }}</span><span class="flex gap-2"><FButton size="sm" disabled>Newer</FButton><FButton size="sm">Older</FButton></span></div>

        <template v-if="open" #aside>
            <div class="flex h-full flex-col">
                <header class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <div>
                        <h2 :class="text.section">Session {{ history.open.id }}</h2>
                        <p class="text-muted-foreground">{{ history.open.who }}, {{ history.open.openedAt }}</p>
                    </div>
                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </header>
                <div class="flex-1 space-y-5 overflow-y-auto px-5 py-4">
                    <dl class="grid grid-cols-[88px_minmax(0,1fr)] gap-x-3 gap-y-2">
                        <dt class="text-muted-foreground">Reason</dt><dd>{{ history.open.reason }}</dd>
                        <dt class="text-muted-foreground">Sign-in</dt><dd>{{ history.open.signIn }}</dd>
                        <dt class="text-muted-foreground">From</dt><dd class="font-mono text-compact">{{ history.open.from }}</dd>
                        <dt class="text-muted-foreground">Status</dt><dd><FBadge tone="good">Open now</FBadge></dd>
                    </dl>
                    <section aria-labelledby="console-lines">
                        <h3 id="console-lines" class="mb-1.5 font-semibold">Lines entered</h3>
                        <ol class="divide-y divide-border rounded-md border border-border">
                            <li v-for="entry in history.open.lines" :key="entry.at" class="px-3 py-2">
                                <p class="flex gap-2 text-caption text-muted-foreground"><span class="font-mono">{{ entry.at }}Z</span><span>Tab {{ entry.tab }}</span></p>
                                <p class="font-mono text-compact break-all">{{ entry.line }}</p>
                            </li>
                        </ol>
                    </section>
                    <p class="text-caption text-muted-foreground">What the commands printed is not kept. Lines cannot be edited or deleted; each is an entry in the audit log.</p>
                </div>
            </div>
        </template>
    </AppShell>
</template>
